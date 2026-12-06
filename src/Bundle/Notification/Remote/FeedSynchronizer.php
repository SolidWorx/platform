<?php

declare(strict_types=1);

/*
 * This file is part of SolidWorx Platform project.
 *
 * (c) Pierre du Plessis <open-source@solidworx.co>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace SolidWorx\Platform\NotificationBundle\Remote;

use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use SolidWorx\Platform\NotificationBundle\Entity\Dismissal;
use SolidWorx\Platform\NotificationBundle\Entity\Notification;
use SolidWorx\Platform\NotificationBundle\Entity\SyncState;
use SolidWorx\Platform\NotificationBundle\Enum\Source;
use SolidWorx\Platform\NotificationBundle\Fact\FactCollector;
use SolidWorx\Platform\PlatformBundle\Model\TenantInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Uid\Ulid;
use Throwable;
use function array_chunk;
use function array_map;
use function is_int;
use function max;
use function min;

/**
 * Pulls the signed feed and applies it atomically: every chunk is fetched first, and the result is only
 * written (in one transaction) when all of them succeeded and are newer than the last accepted response.
 */
final readonly class FeedSynchronizer
{
    private const int CHUNK_SIZE = 500;

    private const string STATE_ID = 'remote';

    /**
     * @param iterable<RemoteNotificationFilterInterface> $filters
     * @param class-string<TenantInterface>|null           $tenantClass
     */
    public function __construct(
        private EntityManagerInterface $entityManager,
        private FactCollector $facts,
        private FeedClient $feedClient,
        #[AutowireIterator(tag: 'solidworx_platform.notification.remote_filter')]
        private iterable $filters,
        #[Autowire(param: 'solidworx_platform.notification.remote.enabled')]
        private bool $enabled,
        #[Autowire(param: 'solidworx_platform.multi_tenancy.enabled')]
        private bool $multiTenancyEnabled,
        #[Autowire(param: 'solidworx_platform.multi_tenancy.models.tenant')]
        private ?string $tenantClass,
        private LockFactory $lockFactory,
        private LoggerInterface $logger = new NullLogger(),
    ) {
    }

    public function sync(): SyncResult
    {
        // Checked first: while disabled the feed client has null config and must never be touched.
        if (! $this->enabled) {
            return new SyncResult(skipped: 'Remote notifications are disabled.');
        }

        // Several workers (or cron plus the scheduler) must not sync at once: install-wide rows have a NULL tenant,
        // which a unique index would not catch, so two overlapping runs would insert duplicates.
        $lock = $this->lockFactory->createLock('platform_notification_sync');
        if (! $lock->acquire()) {
            return new SyncResult(skipped: 'Another notification sync is already running.');
        }

        try {
            return $this->doSync();
        } finally {
            $lock->release();
        }
    }

    private function doSync(): SyncResult
    {
        $installFacts = $this->facts->installFacts();
        $tenantIds = [];
        $responses = [];

        try {
            foreach ($this->tenantChunks() as $chunk) {
                foreach ($chunk as $tenant) {
                    $tenantIds[$tenant['tenant_id']] = true;
                }

                $responses[] = $this->feedClient->fetch($installFacts, $chunk);
            }
        } catch (FeedException $feedException) {
            $this->logger->warning('Remote notification sync failed; nothing was changed.', [
                'exception' => $feedException,
            ]);

            return new SyncResult(skipped: 'The notification feed could not be fetched.');
        }

        if ($responses === []) {
            return new SyncResult(skipped: 'The notification feed returned nothing.');
        }

        $oldest = min(array_map(static fn (FeedResponse $r): int => $r->issuedAt, $responses));
        $newest = max(array_map(static fn (FeedResponse $r): int => $r->issuedAt, $responses));

        $state = $this->entityManager->find(SyncState::class, self::STATE_ID);
        if ($state instanceof SyncState && $state->getLastIssuedAt() !== null && $oldest <= $state->getLastIssuedAt()) {
            $this->logger->warning('Remote notification feed is not newer than the last accepted one; ignoring.');

            return new SyncResult(skipped: 'The notification feed is stale.');
        }

        try {
            return $this->entityManager->wrapInTransaction(function () use ($responses, $tenantIds, $newest, $state): SyncResult {
                $result = $this->apply($responses, $tenantIds);

                if (! $state instanceof SyncState) {
                    $state = new SyncState();
                    $this->entityManager->persist($state);
                }

                $state->setLastIssuedAt($newest);

                return $result;
            });
        } catch (Throwable $throwable) {
            $this->logger->error('Remote notification sync failed to save; nothing was changed.', [
                'exception' => $throwable,
            ]);

            throw $throwable;
        }
    }

    /**
     * @param list<FeedResponse>   $responses
     * @param array<string, true>  $tenantIds
     */
    private function apply(array $responses, array $tenantIds): SyncResult
    {
        $revoked = [];
        foreach ($responses as $response) {
            foreach ($response->revoked as $id) {
                $revoked[$id] = true;
            }
        }

        $existing = $this->existing($responses);
        $upserted = 0;
        $seen = [];
        foreach ($responses as $response) {
            foreach ($response->notifications as $remote) {
                $tenantKey = $remote->tenantId instanceof Ulid ? (string) $remote->tenantId : null;
                $key = $remote->id . "\0" . $tenantKey;

                // Tenant-targeted entries only count for tenants of this install; revoked ones are never (re)created.
                if (isset($seen[$key]) || isset($revoked[$remote->id]) || ($tenantKey !== null && ! isset($tenantIds[$tenantKey])) || ! $this->accepted($remote)) {
                    continue;
                }

                $seen[$key] = true;
                $this->upsert($remote, $existing[$key] ?? null);
                ++$upserted;
            }
        }

        $this->entityManager->flush();

        $deleted = 0;
        if ($revoked !== []) {
            $ids = array_map(strval(...), array_keys($revoked));
            // Explicit, so removal does not depend on the database enforcing the foreign key cascade.
            $this->entityManager->createQuery('DELETE FROM ' . Dismissal::class . ' d WHERE d.notification IN (SELECT n.id FROM ' . Notification::class . ' n WHERE n.remoteId IN (:ids))')
                ->setParameter('ids', $ids)
                ->execute();
            $count = $this->entityManager->createQuery('DELETE FROM ' . Notification::class . ' n WHERE n.remoteId IN (:ids)')
                ->setParameter('ids', array_map(strval(...), array_keys($revoked)))
                ->execute();
            $deleted = is_int($count) ? $count : 0;
        }

        return new SyncResult($upserted, $deleted);
    }

    private function accepted(RemoteNotification $remote): bool
    {
        foreach ($this->filters as $filter) {
            if (! $filter->accepts($remote)) {
                return false;
            }
        }

        return true;
    }

    private function upsert(RemoteNotification $remote, ?Notification $existing): void
    {
        if ($existing instanceof Notification) {
            $existing->updateFromRemote($remote->level, $remote->audience, $remote->kind, $remote->title, $remote->body, $remote->publishedAt, $remote->expiresAt);

            return;
        }

        $this->entityManager->persist(new Notification(
            source: Source::Remote,
            level: $remote->level,
            audience: $remote->audience,
            title: $remote->title,
            body: $remote->body,
            publishedAt: $remote->publishedAt,
            remoteId: $remote->id,
            tenantId: $remote->tenantId,
            kind: $remote->kind,
            expiresAt: $remote->expiresAt,
        ));
    }

    /**
     * Existing rows for the remote ids in the feed, keyed like the feed entries.
     *
     * @param list<FeedResponse> $responses
     *
     * @return array<string, Notification>
     */
    private function existing(array $responses): array
    {
        $ids = [];
        foreach ($responses as $response) {
            foreach ($response->notifications as $remote) {
                $ids[$remote->id] = true;
            }
        }

        $existing = [];
        foreach (array_chunk(array_map(strval(...), array_keys($ids)), 500) as $chunk) {
            /** @var list<Notification> $rows */
            $rows = $this->entityManager->createQueryBuilder()
                ->select('n')
                ->from(Notification::class, 'n')
                ->where('n.remoteId IN (:ids)')
                ->setParameter('ids', $chunk)
                ->getQuery()
                ->getResult();

            foreach ($rows as $row) {
                $existing[$row->getRemoteId() . "\0" . $row->getTenantId()] = $row;
            }
        }

        return $existing;
    }

    /**
     * Single-tenant installs send one request without tenants.
     *
     * @return iterable<list<array{tenant_id: string, facts: array<string, string>}>>
     */
    private function tenantChunks(): iterable
    {
        if (! $this->multiTenancyEnabled || $this->tenantClass === null) {
            yield [];

            return;
        }

        $sent = false;
        for ($offset = 0; ; $offset += self::CHUNK_SIZE) {
            /** @var list<TenantInterface> $tenants */
            $tenants = $this->entityManager->createQueryBuilder()
                ->select('t')
                ->from($this->tenantClass, 't')
                ->orderBy('t.id')
                ->setFirstResult($offset)
                ->setMaxResults(self::CHUNK_SIZE)
                ->getQuery()
                ->getResult();

            if ($tenants === []) {
                break;
            }

            $sent = true;
            yield array_map(fn (TenantInterface $t): array => [
                'tenant_id' => (string) $t->getId(),
                'facts' => $this->facts->tenantFacts($t),
            ], $tenants);
        }

        if (! $sent) {
            yield [];
        }
    }
}
