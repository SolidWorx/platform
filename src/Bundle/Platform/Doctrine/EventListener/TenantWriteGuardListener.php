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

namespace SolidWorx\Platform\PlatformBundle\Doctrine\EventListener;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Events;
use Doctrine\ORM\UnitOfWork;
use Doctrine\Persistence\Event\LifecycleEventArgs;
use Gedmo\SoftDeleteable\SoftDeleteableListener;
use SolidWorx\Platform\PlatformBundle\Doctrine\Filter\TenantFilter;
use SolidWorx\Platform\PlatformBundle\Exception\CrossTenantOperationException;
use SolidWorx\Platform\PlatformBundle\Exception\TenantAccessDeniedException;
use SolidWorx\Platform\PlatformBundle\Model\UserInterface;
use SolidWorx\Platform\PlatformBundle\Repository\UserTenantRepository;
use SolidWorx\Platform\PlatformBundle\SoftDelete\SoftDeletableInterface;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantAwareInterface;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantContext;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Uid\Ulid;
use function array_filter;
use function array_merge;
use function array_walk;
use function is_array;
use function spl_object_id;
use function sprintf;

/**
 * Rejects writes that would cross a tenant boundary.
 *
 * For every inserted or updated {@see TenantAwareInterface} entity, the entity's tenant must match
 * the tenant currently in scope. When no tenant is in scope (a deliberate cross-tenant batch
 * operation) the guard stands down.
 *
 * `platform.multi_tenancy.write_guard.check_user_access` also verifies that the authenticated user is a
 * member of the tenant written to. The other checks there are off unless turned on:
 *
 * - `check_deletes` refuses to delete an entity of another tenant;
 * - `check_relations` refuses to save a relation to an entity of another tenant, on the owning side, for
 *   every relation of every saved entity;
 * - `require_tenant` refuses to save a tenant-aware entity that has no tenant, also with none in scope.
 *
 * It sees what goes through the unit of work. A DQL or SQL statement that writes does not.
 */
#[AsDoctrineListener(event: Events::onFlush)]
#[AsDoctrineListener(event: SoftDeleteableListener::PRE_SOFT_DELETE)]
final readonly class TenantWriteGuardListener
{
    public function __construct(
        private TenantContext $tenantContext,
        private EntityManagerInterface $entityManager,
        private Security $security,
        private UserTenantRepository $userTenantRepository,
        #[Autowire(param: 'solidworx_platform.multi_tenancy.write_guard.check_user_access')]
        private bool $checkUserAccess,
        #[Autowire(param: 'solidworx_platform.multi_tenancy.write_guard.check_deletes')]
        private bool $checkDeletes = false,
        #[Autowire(param: 'solidworx_platform.multi_tenancy.write_guard.check_relations')]
        private bool $checkRelations = false,
        #[Autowire(param: 'solidworx_platform.multi_tenancy.write_guard.require_tenant')]
        private bool $requireTenant = false,
    ) {
    }

    public function onFlush(): void
    {
        $tenantId = $this->tenantContext->getTenantId();
        $unitOfWork = $this->entityManager->getUnitOfWork();
        $saved = array_merge(
            $unitOfWork->getScheduledEntityInsertions(),
            $unitOfWork->getScheduledEntityUpdates(),
        );

        if (! $tenantId instanceof Ulid) {
            $this->assertTenantIsSet($saved);

            return;
        }

        $written = $this->checkDeletes ? array_merge($saved, $unitOfWork->getScheduledEntityDeletions()) : $saved;

        if ($this->checkRelations) {
            $written = array_merge($written, $this->changedCollectionOwners($unitOfWork));
        }

        $this->assertBelongTo($tenantId, $written, CrossTenantOperationException::forEntity(...));

        if ($this->checkRelations) {
            $this->assertBelongTo($tenantId, $this->newlyRelated($unitOfWork, $saved), CrossTenantOperationException::forRelatedEntity(...));
        }

        if ($written !== []) {
            $this->assertUserAccess($tenantId);
        }
    }

    /**
     * A soft delete has to be checked here: by the time of {@see self::onFlush()} it is neither a scheduled
     * deletion nor a scheduled update any more.
     *
     * @param LifecycleEventArgs<EntityManagerInterface> $args
     */
    public function preSoftDelete(LifecycleEventArgs $args): void
    {
        $tenantId = $this->tenantContext->getTenantId();

        if (! $this->checkDeletes || ! $tenantId instanceof Ulid) {
            return;
        }

        $this->assertBelongTo($tenantId, [$args->getObject()], CrossTenantOperationException::forEntity(...));
        $this->assertUserAccess($tenantId);
    }

    /**
     * @param array<object> $entities
     */
    private function assertTenantIsSet(array $entities): void
    {
        if (! $this->requireTenant) {
            return;
        }

        foreach ($entities as $entity) {
            if ($entity instanceof TenantAwareInterface && ! $entity->getTenantId() instanceof Ulid) {
                throw CrossTenantOperationException::forEntityWithoutTenant($entity::class);
            }
        }
    }

    /**
     * An entity that is not loaded yet is looked up rather than loaded, in one query for all entities of
     * its class, so a form with many relations does not cost a query for each.
     *
     * @param array<object> $entities
     * @param callable(class-string): CrossTenantOperationException $refusal
     */
    private function assertBelongTo(Ulid $tenantId, array $entities, callable $refusal): void
    {
        $unitOfWork = $this->entityManager->getUnitOfWork();
        $notLoaded = [];

        foreach ($entities as $entity) {
            if (! $entity instanceof TenantAwareInterface) {
                continue;
            }

            $metadata = $this->entityManager->getClassMetadata($entity::class);

            if ($unitOfWork->isUninitializedObject($entity) && $metadata->hasAssociation('tenant')) {
                $notLoaded[$metadata->getName()][spl_object_id($entity)] = $entity;

                continue;
            }

            $entityTenantId = $entity->getTenantId();

            if (! $entityTenantId instanceof Ulid || ! $entityTenantId->equals($tenantId)) {
                throw $refusal($entity::class);
            }
        }

        foreach ($notLoaded as $class => $references) {
            if ($this->hasForeign($tenantId, $class, $references)) {
                throw $refusal($class);
            }
        }
    }

    /**
     * @param class-string $class
     * @param array<object> $references
     */
    private function hasForeign(Ulid $tenantId, string $class, array $references): bool
    {
        $metadata = $this->entityManager->getClassMetadata($class);
        $query = $this->entityManager->createQueryBuilder()
            ->select('COUNT(e)')
            ->from($class, 'e')
            ->where('e.tenant IS NULL OR e.tenant <> :tenant')
            ->setParameter('tenant', $tenantId, UlidType::NAME);

        $isReferenced = $query->expr()->orX();
        $parameter = 0;

        foreach ($references as $reference) {
            $isThisOne = $query->expr()->andX();

            foreach ($this->entityManager->getUnitOfWork()->getEntityIdentifier($reference) as $field => $value) {
                $isThisOne->add(sprintf('e.%s = :id%d', $field, $parameter));
                $query->setParameter('id' . $parameter++, $value, $metadata->getTypeOfField($field));
            }

            $isReferenced->add($isThisOne);
        }

        $query->andWhere($isReferenced);

        // The rows looked for are the ones these filters hide.
        $filters = $this->entityManager->getFilters();
        $suspended = array_filter([TenantFilter::NAME, SoftDeletableInterface::FILTER], $filters->isEnabled(...));
        array_walk($suspended, static fn (string $filter): object => $filters->suspend($filter));

        try {
            return (int) $query->getQuery()->getSingleScalarResult() > 0;
        } finally {
            array_walk($suspended, static fn (string $filter): object => $filters->restore($filter));
        }
    }

    /**
     * What the saved entities now point to and did not before. Relations left as they were are not looked at.
     *
     * @param array<object> $saved
     *
     * @return list<TenantAwareInterface>
     */
    private function newlyRelated(UnitOfWork $unitOfWork, array $saved): array
    {
        $related = [];

        foreach ($saved as $entity) {
            foreach ($unitOfWork->getEntityChangeSet($entity) as $change) {
                $new = is_array($change) ? $change[1] : null;

                if ($new instanceof TenantAwareInterface) {
                    $related[] = $new;
                }
            }
        }

        foreach ($unitOfWork->getScheduledCollectionUpdates() as $collection) {
            foreach ($collection->getInsertDiff() as $new) {
                if ($new instanceof TenantAwareInterface) {
                    $related[] = $new;
                }
            }
        }

        return $related;
    }

    /**
     * Changing only a to-many relation of an entity does not schedule the entity itself.
     *
     * @return list<object>
     */
    private function changedCollectionOwners(UnitOfWork $unitOfWork): array
    {
        $owners = [];

        foreach ([...$unitOfWork->getScheduledCollectionUpdates(), ...$unitOfWork->getScheduledCollectionDeletions()] as $collection) {
            $owner = $collection->getOwner();

            if ($owner !== null) {
                $owners[] = $owner;
            }
        }

        return $owners;
    }

    private function assertUserAccess(Ulid $tenantId): void
    {
        if (! $this->checkUserAccess) {
            return;
        }

        $user = $this->security->getUser();

        if (! $user instanceof UserInterface) {
            return;
        }

        if (! $this->userTenantRepository->hasAccess($user, $tenantId)) {
            throw new TenantAccessDeniedException(sprintf(
                'The current user is not a member of tenant "%s" and cannot write to it.',
                $tenantId->toBase58(),
            ));
        }
    }
}
