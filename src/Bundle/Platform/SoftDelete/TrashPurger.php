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

namespace SolidWorx\Platform\PlatformBundle\SoftDelete;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use SolidWorx\Platform\PlatformBundle\Model\TenantInterface;
use SolidWorx\Platform\PlatformBundle\Repository\TenantRepository;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantAwareInterface;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantManager;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Uid\Ulid;
use function array_map;
use function count;
use function is_a;
use function sprintf;

/**
 * Deletes for good the items that have been in the trash longer than their type's retention.
 *
 * Items of a tenant-aware type are purged one tenant at a time inside
 * {@see TenantManager::runAs()}, so the tenant filter and the write guard are on while it works.
 * Anything else is purged with no tenant in scope.
 */
final readonly class TrashPurger
{
    private const int BATCH_SIZE = 100;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private SoftDeleteRegistry $registry,
        private TrashManager $trash,
        private ClockInterface $clock,
        private ?TenantManager $tenantManager = null,
        private ?TenantRepository $tenants = null,
    ) {
    }

    /**
     * Purges the expired items of every type, or of the one type given.
     *
     * With `$dryRun` nothing is deleted: the result is what would be.
     *
     * @return array<string, int> the number of items purged, by type key
     */
    public function purge(bool $dryRun = false, ?string $typeKey = null): array
    {
        $counts = [];

        foreach ($this->registry->all() as $key => $type) {
            if ($typeKey !== null && $typeKey !== $key) {
                continue;
            }

            $cutoff = $this->clock->now()
                ->setTimezone(new DateTimeZone('UTC'))
                ->sub(new DateInterval(sprintf('P%dD', $this->registry->retentionDays($type))));

            $counts[$key] = $this->purgeType($type, $cutoff, $dryRun);
        }

        return $counts;
    }

    private function purgeType(SoftDeletableType $type, DateTimeImmutable $cutoff, bool $dryRun): int
    {
        if (! is_a($type->class, TenantAwareInterface::class, allow_string: true) || ! $this->tenantManager instanceof TenantManager || ! $this->tenants instanceof TenantRepository) {
            return $this->purgeInScope($type, $cutoff, $dryRun);
        }

        $tenantManager = $this->tenantManager;
        $tenantIds = $tenantManager->runWithoutFilter(fn (): array => array_map(
            static fn (TenantInterface $tenant): Ulid => $tenant->getId(),
            $this->tenants->findAll(),
        ));

        $total = 0;

        foreach ($tenantIds as $tenantId) {
            $total += $tenantManager->runAs($tenantId, fn (): int => $this->purgeInScope($type, $cutoff, $dryRun));
        }

        return $total;
    }

    private function purgeInScope(SoftDeletableType $type, DateTimeImmutable $cutoff, bool $dryRun): int
    {
        $expired = $this->trash->builder($type)->andWhere('e.deletedAt < :cutoff')->setParameter('cutoff', $cutoff, 'datetime_immutable');

        if ($dryRun) {
            return (int) (clone $expired)->select('COUNT(e)')->getQuery()->getSingleScalarResult();
        }

        $total = 0;

        do {
            /** @var list<SoftDeletableInterface> $items */
            $items = (clone $expired)->orderBy('e.deletedAt', 'ASC')->setMaxResults(self::BATCH_SIZE)->getQuery()->getResult();
            $total += $this->trash->purgeAll($items);
            $this->entityManager->clear();
        } while (count($items) === self::BATCH_SIZE);

        return $total;
    }
}
