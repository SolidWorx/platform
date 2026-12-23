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

namespace SolidWorx\Platform\PlatformBundle\Repository;

use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use SolidWorx\Platform\PlatformBundle\Entity\Invitation;
use SolidWorx\Platform\PlatformBundle\Model\TenantInterface;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;
use function mb_strtolower;

/**
 * @extends EntityRepository<Invitation>
 */
class InvitationRepository extends EntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Invitation::class);
    }

    public function findOneByTokenHash(string $hash): ?Invitation
    {
        return $this->findOneBy([
            'tokenHash' => $hash,
        ]);
    }

    /**
     * An invitation by id, only when it belongs to the tenant.
     */
    public function findInTenant(Ulid $id, TenantInterface | Ulid $tenant): ?Invitation
    {
        $tenantId = $tenant instanceof TenantInterface ? $tenant->getId() : $tenant;

        $result = $this->createQueryBuilder('i')
            ->where('i.id = :id')
            ->andWhere('IDENTITY(i.tenant) = :tenantId')
            ->setParameter('id', $id, UlidType::NAME)
            ->setParameter('tenantId', $tenantId, UlidType::NAME)
            ->getQuery()
            ->getOneOrNullResult();

        return $result instanceof Invitation ? $result : null;
    }

    /**
     * The invitations still open for the tenant, newest first.
     *
     * @return list<Invitation>
     */
    public function findPending(TenantInterface | Ulid $tenant, ?DateTimeImmutable $now = null): array
    {
        /** @var list<Invitation> $invitations */
        $invitations = $this->pendingQuery($tenant, $now)
            ->orderBy('i.createdAt', 'DESC')
            ->addOrderBy('i.id', 'DESC')
            ->getQuery()
            ->getResult();

        return $invitations;
    }

    public function countPending(TenantInterface | Ulid $tenant, ?DateTimeImmutable $now = null): int
    {
        return (int) $this->pendingQuery($tenant, $now)
            ->select('COUNT(i.id)')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * The open invitation for an address in the tenant, if there is one.
     */
    public function findPendingForEmail(TenantInterface | Ulid $tenant, string $email, ?DateTimeImmutable $now = null): ?Invitation
    {
        $result = $this->pendingQuery($tenant, $now)
            ->andWhere('i.email = :email')
            ->setParameter('email', mb_strtolower($email))
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $result instanceof Invitation ? $result : null;
    }

    private function pendingQuery(TenantInterface | Ulid $tenant, ?DateTimeImmutable $now): QueryBuilder
    {
        $tenantId = $tenant instanceof TenantInterface ? $tenant->getId() : $tenant;

        return $this->createQueryBuilder('i')
            ->where('IDENTITY(i.tenant) = :tenantId')
            ->andWhere('i.acceptedAt IS NULL')
            ->andWhere('i.revokedAt IS NULL')
            ->andWhere('i.expiresAt > :now')
            ->setParameter('tenantId', $tenantId, UlidType::NAME)
            ->setParameter('now', $now ?? CarbonImmutable::now(), Types::DATETIME_IMMUTABLE);
    }
}
