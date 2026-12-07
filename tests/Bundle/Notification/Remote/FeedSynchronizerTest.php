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

namespace SolidWorx\Platform\Tests\Bundle\Notification\Remote;

use Carbon\CarbonImmutable;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Id\AssignedGenerator;
use Doctrine\ORM\Mapping\ClassMetadata;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use SolidWorx\Platform\NotificationBundle\Entity\Dismissal;
use SolidWorx\Platform\NotificationBundle\Entity\Notification;
use SolidWorx\Platform\NotificationBundle\Entity\SyncState;
use SolidWorx\Platform\NotificationBundle\Enum\Level;
use SolidWorx\Platform\NotificationBundle\Enum\Source;
use SolidWorx\Platform\NotificationBundle\Fact\FactCollector;
use SolidWorx\Platform\NotificationBundle\Remote\FeedClient;
use SolidWorx\Platform\NotificationBundle\Remote\FeedSynchronizer;
use SolidWorx\Platform\NotificationBundle\Remote\RemoteNotification;
use SolidWorx\Platform\NotificationBundle\Remote\RemoteNotificationFilterInterface;
use SolidWorx\Platform\PlatformBundle\Security\SignedPayloadVerifier;
use SolidWorx\Platform\Tests\Bundle\Licensing\TokenFactory;
use SolidWorx\Platform\Tests\Bundle\Notification\Fixtures\SyncTenant;
use SolidWorx\Platform\Tests\Bundle\Notification\NotificationOrmTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;
use function array_map;
use function json_decode;
use function sort;

#[CoversClass(FeedSynchronizer::class)]
final class FeedSynchronizerTest extends NotificationOrmTestCase
{
    private EntityManagerInterface $em;

    /**
     * @var list<array{since?: int, tenants?: list<array{tenant_id: string}>}>
     */
    private array $requests = [];

    #[Override]
    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
    }

    public function testFirstSyncSendsNoSinceThenTheLastIssueTime(): void
    {
        $this->synchronizer([$this->payload([])])->sync();
        $this->synchronizer([$this->payload([
            'iat' => 1765000100,
        ])])->sync();

        $this->assertArrayNotHasKey('since', $this->requests[0]);
        $this->assertSame(1765000000, $this->requests[1]['since'] ?? null);
    }

    public function testEveryTenantChunkSendsTheSameSince(): void
    {
        $this->em->persist(new SyncState(lastIssuedAt: 1764000000));
        for ($i = 0; $i < 501; ++$i) {
            $this->em->persist(new SyncTenant($this->ulid()));
        }

        $this->em->flush();

        $this->synchronizer([$this->payload([]), $this->payload([
            'iat' => 1765000001,
        ])], multiTenancy: true)->sync();

        $this->assertSame([1764000000, 1764000000], array_map(static fn (array $r): ?int => $r['since'] ?? null, $this->requests));
        $this->assertSame(1765000000, $this->em->find(SyncState::class, 'remote')?->getLastIssuedAt());
    }

    public function testCursorIsTheOldestChunkIssueTime(): void
    {
        // Chunk 1 is issued at 100 and chunk 2 at 101. Something created for a chunk-1 tenant at 100.5 is in
        // neither response, so the next run must ask from 100, not 101.
        for ($i = 0; $i < 501; ++$i) {
            $this->em->persist(new SyncTenant($this->ulid()));
        }

        $this->em->flush();

        $this->synchronizer([$this->payload([
            'iat' => 1765000100,
        ]), $this->payload([
            'iat' => 1765000101,
        ])], multiTenancy: true)->sync();

        $this->assertSame(1765000100, $this->em->find(SyncState::class, 'remote')?->getLastIssuedAt());

        $this->synchronizer([$this->payload([
            'iat' => 1765000200,
        ]), $this->payload([
            'iat' => 1765000200,
        ])], multiTenancy: true)->sync();

        $this->assertSame([1765000100, 1765000100], array_map(static fn (array $r): ?int => $r['since'] ?? null, \array_slice($this->requests, 2)));
    }

    public function testReleaseIdIsReservedInTheFeed(): void
    {
        $this->synchronizer([$this->payload([
            'latest_version' => '3.4.0',
        ])])->sync();

        $result = $this->synchronizer([$this->payload([
            'iat' => 1765000100,
            'notifications' => [
                $this->entry([
                    'id' => 'release:latest',
                    'title' => 'Hijacked',
                ]),
            ],
            'revoked' => ['release:latest'],
        ])])->sync();

        $this->assertSame(0, $result->upserted);
        $this->assertSame(0, $result->revoked);
        $this->assertSame(['Version 3.4.0 is available'], array_map(static fn (Notification $n): string => $n->getTitle(), $this->all()));
    }

    public function testTenantIdsExpandToOneRowPerTenantOfThisInstall(): void
    {
        $t1 = $this->ulid();
        $t2 = $this->ulid();
        $this->em->persist(new SyncTenant($t1));
        $this->em->persist(new SyncTenant($t2));
        $this->em->flush();

        $foreign = (string) $this->ulid();

        $result = $this->synchronizer([
            $this->payload([
                'notifications' => [
                    $this->entry([
                        'id' => 'x',
                        'tenant_ids' => [(string) $t1, $foreign, (string) $t2],
                    ]),
                    $this->entry([
                        'id' => 'only-foreign',
                        'tenant_ids' => [$foreign],
                    ]),
                    $this->entry([
                        'id' => 'wide',
                        'tenant_ids' => [],
                    ]),
                ],
            ])], multiTenancy: true)->sync();

        $this->assertSame(3, $result->upserted);
        $rows = array_map(static fn (Notification $n): string => $n->getRemoteId() . '@' . $n->getTenantId(), $this->all());
        $expected = ['wide@', 'x@' . $t1, 'x@' . $t2];
        sort($rows);
        sort($expected);
        $this->assertSame($expected, $rows);
    }

    public function testLatestVersionCreatesOneReleaseNotification(): void
    {
        $result = $this->synchronizer([$this->payload([
            'latest_version' => '3.4.0',
            'latest_version_url' => 'https://solidworx.co/releases/3.4.0',
        ])])->sync();

        $this->assertSame(1, $result->upserted);
        $all = $this->all();
        $this->assertCount(1, $all);
        $release = $all[0];
        $this->assertSame('release:latest', $release->getRemoteId());
        $this->assertSame(Source::Remote, $release->getSource());
        $this->assertSame(Level::Notice, $release->getLevel());
        $this->assertSame('release', $release->getKind());
        $this->assertNull($release->getTenantId());
        $this->assertSame('Version 3.4.0 is available', $release->getTitle());
        $this->assertSame('[Read the release notes](https://solidworx.co/releases/3.4.0)', $release->getBody());
    }

    public function testLatestVersionWithoutUrlHasNoLink(): void
    {
        $this->synchronizer([$this->payload([
            'latest_version' => '3.4.0',
        ])])->sync();

        $this->assertSame('', $this->all()[0]->getBody());
    }

    public function testNewerLatestVersionRefreshesTheSameRow(): void
    {
        CarbonImmutable::setTestNow('2026-12-01 10:00:00');
        $this->synchronizer([$this->payload([
            'latest_version' => '3.4.0',
        ])])->sync();
        $first = $this->all()[0];
        $this->em->persist(new Dismissal($first, $this->ulid()));
        $this->em->flush();

        $id = $first->getId();
        $this->em->clear();

        CarbonImmutable::setTestNow('2026-12-05 10:00:00');
        $this->synchronizer([$this->payload([
            'iat' => 1765000100,
            'latest_version' => '3.5.0',
            'latest_version_url' => 'https://solidworx.co/releases/3.5.0',
        ])])->sync();

        $all = $this->all();
        $this->assertCount(1, $all);
        $this->assertEquals($id, $all[0]->getId());
        $this->assertSame('Version 3.5.0 is available', $all[0]->getTitle());
        $this->assertSame('[Read the release notes](https://solidworx.co/releases/3.5.0)', $all[0]->getBody());
        $this->assertEquals(CarbonImmutable::parse('2026-12-05 10:00:00'), $all[0]->getCreatedAt());
        $this->assertEquals(CarbonImmutable::parse('2026-12-05 10:00:00'), $all[0]->getPublishedAt());
        $this->assertSame(0, $this->rowCount('platform_notification_dismissal'));
    }

    public function testSameLatestVersionKeepsDismissalsAndCreatedAt(): void
    {
        CarbonImmutable::setTestNow('2026-12-01 10:00:00');
        $this->synchronizer([$this->payload([
            'latest_version' => '3.4.0',
        ])])->sync();
        $this->em->persist(new Dismissal($this->all()[0], $this->ulid()));
        $this->em->flush();
        $this->em->clear();

        CarbonImmutable::setTestNow('2026-12-05 10:00:00');
        $result = $this->synchronizer([$this->payload([
            'iat' => 1765000100,
            'latest_version' => '3.4.0',
        ])])->sync();

        $this->assertSame(0, $result->upserted);
        $this->assertEquals(CarbonImmutable::parse('2026-12-01 10:00:00'), $this->all()[0]->getCreatedAt());
        $this->assertSame(1, $this->rowCount('platform_notification_dismissal'));
    }

    public function testChangedLinkForSameVersionKeepsDismissals(): void
    {
        $this->synchronizer([$this->payload([
            'latest_version' => '3.4.0',
        ])])->sync();
        $this->em->persist(new Dismissal($this->all()[0], $this->ulid()));
        $this->em->flush();
        $this->em->clear();

        $result = $this->synchronizer([$this->payload([
            'iat' => 1765000100,
            'latest_version' => '3.4.0',
            'latest_version_url' => 'https://solidworx.co/releases/3.4.0',
        ])])->sync();

        $this->assertSame(1, $result->upserted);
        $this->assertSame('[Read the release notes](https://solidworx.co/releases/3.4.0)', $this->all()[0]->getBody());
        $this->assertSame(1, $this->rowCount('platform_notification_dismissal'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notNewerVersions(): iterable
    {
        yield 'equal' => ['3.3.0'];
        yield 'older' => ['3.2.9'];
    }

    #[DataProvider('notNewerVersions')]
    public function testLatestVersionNotNewerThanInstalledDeletesTheRow(string $latest): void
    {
        $this->synchronizer([$this->payload([
            'latest_version' => '3.4.0',
        ])], appVersion: '3.3.0')->sync();
        $this->em->persist(new Dismissal($this->all()[0], $this->ulid()));
        $this->em->flush();
        $this->em->clear();

        $this->synchronizer([$this->payload([
            'iat' => 1765000100,
            'latest_version' => $latest,
        ])], appVersion: '3.3.0')->sync();

        $this->assertCount(0, $this->all());
        $this->assertSame(0, $this->rowCount('platform_notification_dismissal'));
    }

    public function testAbsentLatestVersionLeavesTheRow(): void
    {
        $this->synchronizer([$this->payload([
            'latest_version' => '3.4.0',
        ])])->sync();
        $this->synchronizer([$this->payload([
            'iat' => 1765000100,
        ])])->sync();

        $this->assertSame(['release:latest'], array_map(static fn (Notification $n): ?string => $n->getRemoteId(), $this->all()));
    }

    public function testFirstValidLatestVersionAcrossChunksWins(): void
    {
        for ($i = 0; $i < 501; ++$i) {
            $this->em->persist(new SyncTenant($this->ulid()));
        }

        $this->em->flush();

        $this->synchronizer([$this->payload([
            'latest_version' => 'not valid!',
        ]), $this->payload([
            'latest_version' => '3.4.0',
        ])], multiTenancy: true)->sync();

        $this->assertSame(['Version 3.4.0 is available'], array_map(static fn (Notification $n): string => $n->getTitle(), $this->all()));
    }

    public function testReleaseGoesThroughFiltersAsKindRelease(): void
    {
        $this->synchronizer([$this->payload([
            'latest_version' => '3.4.0',
        ])])->sync();
        $this->assertCount(1, $this->all());

        $filter = new class() implements RemoteNotificationFilterInterface {
            /**
             * @var list<RemoteNotification>
             */
            public array $seen = [];

            public function accepts(RemoteNotification $notification): bool
            {
                $this->seen[] = $notification;

                return $notification->kind !== 'release';
            }
        };

        $this->synchronizer([$this->payload([
            'iat' => 1765000100,
            'latest_version' => '3.5.0',
        ])], filters: [$filter])->sync();

        $this->assertCount(1, $filter->seen);
        $this->assertSame('release:latest', $filter->seen[0]->id);
        $this->assertSame('Version 3.5.0 is available', $filter->seen[0]->title);
        // A rejected release also removes the one already stored.
        $this->assertCount(0, $this->all());
    }

    protected function setUp(): void
    {
        $this->em = $this->createEntityManager([__DIR__ . '/../Fixtures']);
        $metadata = $this->em->getClassMetadata(SyncTenant::class);
        $metadata->setIdGeneratorType(ClassMetadata::GENERATOR_TYPE_NONE);
        $metadata->setIdGenerator(new AssignedGenerator());
        $this->em->getConnection()->executeStatement('PRAGMA foreign_keys = OFF');
    }

    public function testSkipsWhenAnotherSyncHoldsTheLock(): void
    {
        $store = new InMemoryStore();
        $held = new LockFactory($store)->createLock('platform_notification_sync');
        $this->assertTrue($held->acquire());

        $result = $this->synchronizer([$this->payload([])], lockFactory: new LockFactory($store))->sync();

        $this->assertNotNull($result->skipped);
        $this->assertSame([], $this->requests);

        $held->release();
        $this->assertNull($this->synchronizer([$this->payload([])], lockFactory: new LockFactory($store))->sync()->skipped);
    }

    public function testUpsertsNew(): void
    {
        $result = $this->synchronizer([
            $this->payload([
                'notifications' => [
                    $this->entry([
                        'id' => 'a',
                        'kind' => 'upgrade',
                    ])],
            ])])->sync();

        $this->assertSame(1, $result->upserted);
        $all = $this->all();
        $this->assertCount(1, $all);
        $this->assertSame('a', $all[0]->getRemoteId());
        $this->assertSame(Source::Remote, $all[0]->getSource());
        $this->assertSame('upgrade', $all[0]->getKind());
        $this->assertSame(1765000000, $this->em->find(SyncState::class, 'remote')?->getLastIssuedAt());
    }

    public function testUpdatesExisting(): void
    {
        $this->synchronizer([
            $this->payload([
                'notifications' => [
                    $this->entry([
                        'id' => 'a',
                    ])],
            ])])->sync();
        $this->synchronizer([
            $this->payload([
                'iat' => 1765000100,
                'notifications' => [
                    $this->entry([
                        'id' => 'a',
                        'title' => 'New',
                        'level' => 'urgent',
                    ])],
            ])])->sync();

        $all = $this->all();
        $this->assertCount(1, $all);
        $this->assertSame('New', $all[0]->getTitle());
        $this->assertSame(Level::Urgent, $all[0]->getLevel());
    }

    public function testRevokedDeletedWithDismissals(): void
    {
        $this->synchronizer([
            $this->payload([
                'notifications' => [
                    $this->entry([
                        'id' => 'a',
                    ]), $this->entry([
                        'id' => 'b',
                    ])],
            ])])->sync();
        $a = $this->all()[0];
        $this->em->persist(new Dismissal($a, $this->ulid()));
        $this->em->flush();
        $this->em->clear();

        $result = $this->synchronizer([
            $this->payload([
                'iat' => 1765000100,
                'revoked' => ['a'],
            ])])->sync();

        $this->assertSame(1, $result->revoked);
        $remaining = $this->all();
        $this->assertSame(['b'], array_map(static fn (Notification $n): ?string => $n->getRemoteId(), $remaining));
        $this->assertSame(0, $this->rowCount('platform_notification_dismissal'));
    }

    public function testRevokedIsNotRecreatedFromSameFeed(): void
    {
        $this->synchronizer([
            $this->payload([
                'notifications' => [
                    $this->entry([
                        'id' => 'a',
                    ])],
                'revoked' => ['a'],
            ])])->sync();

        $this->assertCount(0, $this->all());
    }

    public function testStaleIssuedAtIgnored(): void
    {
        $this->synchronizer([
            $this->payload([
                'iat' => 1765000100,
                'notifications' => [
                    $this->entry([
                        'id' => 'a',
                    ])],
            ])])->sync();

        foreach ([1765000100, 1765000000] as $iat) {
            $result = $this->synchronizer([
                $this->payload([
                    'iat' => $iat,
                    'notifications' => [
                        $this->entry([
                            'id' => 'b',
                        ])],
                    'revoked' => ['a'],
                ])])->sync();
            $this->assertNotNull($result->skipped);
        }

        $all = $this->all();
        $this->assertSame(['a'], array_map(static fn (Notification $n): ?string => $n->getRemoteId(), $all));
        $this->assertSame(1765000100, $this->em->find(SyncState::class, 'remote')?->getLastIssuedAt());
    }

    public function testForeignTenantDropped(): void
    {
        $mine = $this->ulid();
        $this->em->persist(new SyncTenant($mine));
        $this->em->flush();

        $foreign = $this->ulid();

        $this->synchronizer([
            $this->payload([
                'notifications' => [
                    $this->entry([
                        'id' => 'mine',
                        'tenant_ids' => [(string) $mine],
                    ]),
                    $this->entry([
                        'id' => 'foreign',
                        'tenant_ids' => [(string) $foreign],
                    ]),
                    $this->entry([
                        'id' => 'wide',
                    ]),
                ],
            ])], multiTenancy: true)->sync();

        $ids = array_map(static fn (Notification $n): ?string => $n->getRemoteId(), $this->all());
        $this->assertSame(['mine', 'wide'], $ids);
        $this->assertSame([(string) $mine], array_map(static fn (array $t): string => $t['tenant_id'], $this->requests[0]['tenants'] ?? []));
    }

    public function testTenantEntryDroppedWhenSingleTenant(): void
    {
        $this->synchronizer([
            $this->payload([
                'notifications' => [
                    $this->entry([
                        'id' => 'x',
                        'tenant_ids' => [(string) $this->ulid()],
                    ])],
            ])])->sync();

        $this->assertCount(0, $this->all());
        $this->assertArrayNotHasKey('tenants', $this->requests[0]);
    }

    public function testFilterRejects(): void
    {
        $filter = new class() implements RemoteNotificationFilterInterface {
            public function accepts(RemoteNotification $notification): bool
            {
                return $notification->kind !== 'upgrade';
            }
        };

        $result = $this->synchronizer([
            $this->payload([
                'notifications' => [
                    $this->entry([
                        'id' => 'a',
                        'kind' => 'upgrade',
                    ]), $this->entry([
                        'id' => 'b',
                    ])],
            ])], filters: [$filter])->sync();

        $this->assertSame(1, $result->upserted);
        $this->assertSame('b', $this->all()[0]->getRemoteId());
    }

    public function testDisabledDoesNothing(): void
    {
        $result = $this->synchronizer([], enabled: false)->sync();

        $this->assertNotNull($result->skipped);
        $this->assertSame([], $this->requests);
    }

    public function testBatchesOver500Tenants(): void
    {
        for ($i = 0; $i < 501; ++$i) {
            $this->em->persist(new SyncTenant($this->ulid()));
        }

        $this->em->flush();

        $this->synchronizer([
            $this->payload([
                'notifications' => [
                    $this->entry([
                        'id' => 'a',
                    ])],
            ]), $this->payload([
                'notifications' => [
                    $this->entry([
                        'id' => 'a',
                    ])],
            ])], multiTenancy: true)->sync();

        $this->assertCount(2, $this->requests);
        $this->assertCount(500, $this->requests[0]['tenants'] ?? []);
        $this->assertCount(1, $this->requests[1]['tenants'] ?? []);
        $this->assertCount(1, $this->all());
    }

    public function testFailedChunkChangesNothing(): void
    {
        for ($i = 0; $i < 501; ++$i) {
            $this->em->persist(new SyncTenant($this->ulid()));
        }

        $this->em->flush();

        $result = $this->synchronizer([$this->payload([
            'notifications' => [
                $this->entry([
                    'id' => 'a',
                ])],
        ]), 'not a signed token'], multiTenancy: true)->sync();

        $this->assertNotNull($result->skipped);
        $this->assertCount(0, $this->all());
        $this->assertNull($this->em->find(SyncState::class, 'remote'));
    }

    public function testDatabaseErrorInsideTransactionRollsBackAndRethrows(): void
    {
        $this->synchronizer([
            $this->payload([
                'notifications' => [
                    $this->entry([
                        'id' => 'a',
                    ])],
            ])])->sync();

        // The revoke step fails after the new notification was already flushed inside the transaction.
        $this->em->getConnection()->executeStatement('DROP TABLE platform_notification_dismissal');

        $this->expectException(DriverException::class);

        try {
            $this->synchronizer([
                $this->payload([
                    'iat' => 1765000100,
                    'notifications' => [
                        $this->entry([
                            'id' => 'new',
                        ])],
                    'revoked' => ['a'],
                ])])->sync();
        } finally {
            $connection = $this->em->getConnection();
            $this->assertSame(['a'], $connection->fetchFirstColumn('SELECT remote_id FROM platform_notification'));
            $this->assertEquals(1765000000, $connection->fetchOne('SELECT last_issued_at FROM platform_notification_sync_state'));
        }
    }

    public function testRevokeRemovesEveryTenantCopy(): void
    {
        $t1 = $this->ulid();
        $t2 = $this->ulid();
        $this->em->persist(new SyncTenant($t1));
        $this->em->persist(new SyncTenant($t2));
        $this->em->flush();

        $this->synchronizer([
            $this->payload([
                'notifications' => [
                    $this->entry([
                        'id' => 'x',
                        'tenant_ids' => [(string) $t1, (string) $t2],
                    ]),
                    $this->entry([
                        'id' => 'x',
                    ]),
                    $this->entry([
                        'id' => 'keep',
                    ]),
                ],
            ])], multiTenancy: true)->sync();
        $this->assertCount(4, $this->all());

        $result = $this->synchronizer([
            $this->payload([
                'iat' => 1765000100,
                'revoked' => ['x'],
            ])], multiTenancy: true)->sync();

        $this->assertSame(3, $result->revoked);
        $this->assertSame(['keep'], array_map(static fn (Notification $n): ?string => $n->getRemoteId(), $this->all()));
    }

    private function rowCount(string $table): int
    {
        $count = $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM ' . $table);
        $this->assertIsNumeric($count);

        return (int) $count;
    }

    /**
     * @return list<Notification>
     */
    private function all(): array
    {
        /** @var list<Notification> $all */
        $all = $this->em->createQuery('SELECT n FROM ' . Notification::class . ' n ORDER BY n.remoteId')->getResult();

        return $all;
    }

    /**
     * @param list<array<string, mixed>|string> $responses payloads to sign, or raw bodies; one per request
     * @param list<RemoteNotificationFilterInterface> $filters
     */
    private function synchronizer(array $responses, bool $multiTenancy = false, bool $enabled = true, array $filters = [], ?LockFactory $lockFactory = null, string $appVersion = '3.3.0'): FeedSynchronizer
    {
        $tokens = new TokenFactory();
        $calls = 0;
        $http = new MockHttpClient(function (string $method, string $url, array $options) use ($responses, $tokens, &$calls): MockResponse {
            $body = $options['body'];
            $this->assertIsString($body);
            /** @var array{since?: int, tenants?: list<array{tenant_id: string}>} $request */
            $request = json_decode($body, associative: true);
            $this->requests[] = $request;
            $response = $responses[$calls++];

            return new MockResponse(\is_string($response) ? $response : $tokens->sign($response, 'test'));
        });

        return new FeedSynchronizer(
            $this->em,
            new FactCollector([], []),
            new FeedClient($http, new SignedPayloadVerifier($tokens->publicKeys()), 'https://feed.test/', 'app', 'inst'),
            $filters,
            $enabled,
            $multiTenancy,
            SyncTenant::class,
            $appVersion,
            $lockFactory ?? new LockFactory(new InMemoryStore()),
        );
    }

    /**
     * @param array<string, mixed> $override
     *
     * @return array<string, mixed>
     */
    private function payload(array $override): array
    {
        return $override + [
            'app' => 'app',
            'ins' => 'inst',
            'iat' => 1765000000,
            'notifications' => [],
            'revoked' => [],
        ];
    }

    /**
     * @param array<string, mixed> $override
     *
     * @return array<string, mixed>
     */
    private function entry(array $override): array
    {
        return $override + [
            'id' => 'n1',
            'level' => 'notice',
            'audience' => 'all',
            'tenant_ids' => null,
            'kind' => null,
            'title' => 'Title',
            'body' => 'Body',
            'published_at' => 1764900000,
            'expires_at' => null,
        ];
    }
}
