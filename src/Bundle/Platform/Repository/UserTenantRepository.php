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

use Doctrine\DBAL\LockMode;
use Doctrine\ORM\AbstractQuery;
use Doctrine\Persistence\ManagerRegistry;
use SolidWorx\Platform\PlatformBundle\Entity\UserTenant;
use SolidWorx\Platform\PlatformBundle\Model\TenantInterface;
use SolidWorx\Platform\PlatformBundle\Model\UserInterface;
use SolidWorx\Platform\PlatformBundle\Model\UserTenantInterface;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantChoice;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Uid\Ulid;
use function array_map;
use function is_string;

/**
 * @extends EntityRepository<UserTenantInterface>
 */
class UserTenantRepository extends EntityRepository
{
    /**
     * @param class-string<UserTenantInterface> $className
     */
    public function __construct(
        ManagerRegistry $registry,
        #[Autowire(param: 'solidworx_platform.multi_tenancy.models.user_tenant')]
        string $className = UserTenant::class,
    ) {
        parent::__construct($registry, $className);
    }

    public function hasAccess(UserInterface $user, TenantInterface | Ulid $tenant): bool
    {
        $tenantId = $tenant instanceof TenantInterface ? $tenant->getId() : $tenant;

        $count = $this->createQueryBuilder('ut')
            ->select('COUNT(ut.id)')
            ->where('IDENTITY(ut.user) = :userId')
            ->andWhere('IDENTITY(ut.tenant) = :tenantId')
            ->andWhere('ut.deactivatedAt IS NULL')
            ->setParameter('userId', $user->getId(), UlidType::NAME)
            ->setParameter('tenantId', $tenantId, UlidType::NAME)
            ->getQuery()
            ->getSingleScalarResult();

        return (int) $count > 0;
    }

    /**
     * The user's role in the tenant, or null when they are not a member or were deactivated.
     */
    public function findRole(UserInterface $user, TenantInterface | Ulid $tenant): ?string
    {
        $tenantId = $tenant instanceof TenantInterface ? $tenant->getId() : $tenant;

        $role = $this->createQueryBuilder('ut')
            ->select('ut.role')
            ->where('IDENTITY(ut.user) = :userId')
            ->andWhere('IDENTITY(ut.tenant) = :tenantId')
            ->andWhere('ut.deactivatedAt IS NULL')
            ->setParameter('userId', $user->getId(), UlidType::NAME)
            ->setParameter('tenantId', $tenantId, UlidType::NAME)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult(AbstractQuery::HYDRATE_SINGLE_SCALAR);

        return is_string($role) ? $role : null;
    }

    /**
     * The membership of a user in a tenant, active or not.
     */
    public function findMembership(UserInterface $user, TenantInterface | Ulid $tenant): ?UserTenantInterface
    {
        $tenantId = $tenant instanceof TenantInterface ? $tenant->getId() : $tenant;

        $result = $this->createQueryBuilder('ut')
            ->where('IDENTITY(ut.user) = :userId')
            ->andWhere('IDENTITY(ut.tenant) = :tenantId')
            ->setParameter('userId', $user->getId(), UlidType::NAME)
            ->setParameter('tenantId', $tenantId, UlidType::NAME)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $result instanceof UserTenantInterface ? $result : null;
    }

    /**
     * A membership by id, only when it belongs to the given tenant. Always look members up with this
     * rather than by bare id, so one tenant can never act on another's members.
     */
    public function findInTenant(Ulid $id, TenantInterface | Ulid $tenant): ?UserTenantInterface
    {
        $tenantId = $tenant instanceof TenantInterface ? $tenant->getId() : $tenant;

        $result = $this->createQueryBuilder('ut')
            ->where('ut.id = :id')
            ->andWhere('IDENTITY(ut.tenant) = :tenantId')
            ->setParameter('id', $id, UlidType::NAME)
            ->setParameter('tenantId', $tenantId, UlidType::NAME)
            ->getQuery()
            ->getOneOrNullResult();

        return $result instanceof UserTenantInterface ? $result : null;
    }

    /**
     * Every membership of the tenant, active or not, oldest first, with the users loaded.
     *
     * @return list<UserTenantInterface>
     */
    public function findByTenant(TenantInterface | Ulid $tenant): array
    {
        $tenantId = $tenant instanceof TenantInterface ? $tenant->getId() : $tenant;

        /** @var list<UserTenantInterface> $memberships */
        $memberships = $this->createQueryBuilder('ut')
            ->addSelect('u')
            ->innerJoin('ut.user', 'u')
            ->where('IDENTITY(ut.tenant) = :tenantId')
            ->setParameter('tenantId', $tenantId, UlidType::NAME)
            ->orderBy('ut.createdAt', 'ASC')
            ->addOrderBy('ut.id', 'ASC')
            ->getQuery()
            ->getResult();

        return $memberships;
    }

    /**
     * How many members of the tenant are active, optionally only those holding one role.
     */
    public function countActive(TenantInterface | Ulid $tenant, ?string $role = null): int
    {
        $tenantId = $tenant instanceof TenantInterface ? $tenant->getId() : $tenant;

        $query = $this->createQueryBuilder('ut')
            ->select('COUNT(ut.id)')
            ->where('IDENTITY(ut.tenant) = :tenantId')
            ->andWhere('ut.deactivatedAt IS NULL')
            ->setParameter('tenantId', $tenantId, UlidType::NAME);

        if ($role !== null) {
            $query->andWhere('ut.role = :role')->setParameter('role', $role);
        }

        return (int) $query->getQuery()->getSingleScalarResult();
    }

    /**
     * @return list<TenantChoice>
     */
    public function findTenantsForUser(UserInterface $user): array
    {
        /** @var list<array{id: Ulid, name: string}> $rows */
        $rows = $this->createQueryBuilder('ut')
            ->select('t.id', 't.name')
            ->innerJoin('ut.tenant', 't')
            ->where('IDENTITY(ut.user) = :userId')
            ->andWhere('ut.deactivatedAt IS NULL')
            ->setParameter('userId', $user->getId(), UlidType::NAME)
            ->orderBy('t.name', 'ASC')
            ->getQuery()
            ->getResult();

        return array_map(
            static fn (array $row): TenantChoice => new TenantChoice($row['id'], $row['name']),
            $rows,
        );
    }

    public function countTenantsForUser(UserInterface $user): int
    {
        return (int) $this->createQueryBuilder('ut')
            ->select('COUNT(ut.id)')
            ->where('IDENTITY(ut.user) = :userId')
            ->andWhere('ut.deactivatedAt IS NULL')
            ->setParameter('userId', $user->getId(), UlidType::NAME)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Runs `$callback` in a transaction that holds a lock on the tenant, so that two requests cannot
     * both count the members, find one seat free, and both take it.
     *
     * Anything that counts seats before it adds a member or an invitation does both in here. The lock
     * comes first: on MySQL a query before it would fix what the transaction sees, and the count would
     * miss what the request holding the lock just added.
     *
     * Not `wrapInTransaction()`, which closes the entity manager when a rule refuses the change.
     *
     * @template T
     *
     * @param callable(): T $callback
     *
     * @return T
     */
    public function withLockOn(TenantInterface $tenant, callable $callback): mixed
    {
        $entityManager = $this->getEntityManager();

        return $entityManager->getConnection()->transactional(static function () use ($entityManager, $tenant, $callback): mixed {
            $entityManager->lock($tenant, LockMode::PESSIMISTIC_WRITE);

            return $callback();
        });
    }
}
