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
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Doctrine\ORM\UnitOfWork;
use Doctrine\Persistence\ObjectManager;
use Gedmo\SoftDeleteable\Event\PostSoftDeleteEventArgs;
use Gedmo\SoftDeleteable\SoftDeleteableListener;
use SolidWorx\Platform\PlatformBundle\Model\UserInterface;
use SolidWorx\Platform\PlatformBundle\SoftDelete\Event\EntityPurgedEvent;
use SolidWorx\Platform\PlatformBundle\SoftDelete\Event\EntityRestoredEvent;
use SolidWorx\Platform\PlatformBundle\SoftDelete\Event\EntitySoftDeletedEvent;
use SolidWorx\Platform\PlatformBundle\SoftDelete\SoftDeletableInterface;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantAwareInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use function array_key_exists;
use function is_array;

/**
 * Announces what soft delete did: the entity was deleted, restored or purged.
 *
 * Gedmo does the work: it turns a removal into an update of `deleted_at` and deletes for real an entity
 * that is already soft-deleted, and its blameable listener records who did it. This listener runs after
 * both, and tells the app.
 *
 * - {@see SoftDeleteableListener::POST_SOFT_DELETE} announces a deletion, and so does a `deleted_at` that
 *   was set on a managed entity.
 * - A removal Gedmo let through is a purge.
 * - A `deleted_at` that was cleared is a restore. `deleted_by` is cleared with it.
 *
 * The events are dispatched once the flush has succeeded, never for a flush that was rolled back.
 * Related entities removed through `cascade: ['remove']` are deleted for real as before, so leave
 * that cascade off on a relation to a soft-deletable entity.
 */
#[AsDoctrineListener(event: Events::preFlush)]
#[AsDoctrineListener(event: SoftDeleteableListener::POST_SOFT_DELETE)]
#[AsDoctrineListener(event: Events::onFlush, priority: 10)]
#[AsDoctrineListener(event: Events::postFlush)]
final class SoftDeleteListener
{
    /**
     * @var list<EntitySoftDeletedEvent|EntityRestoredEvent|EntityPurgedEvent>
     */
    private array $pending = [];

    public function __construct(
        private readonly Security $security,
        private readonly EventDispatcherInterface $eventDispatcher,
    ) {
    }

    public function preFlush(): void
    {
        // Whatever a flush that failed left behind was never announced and never will be.
        $this->pending = [];
    }

    /**
     * @param PostSoftDeleteEventArgs<ObjectManager> $args
     */
    public function postSoftDelete(PostSoftDeleteEventArgs $args): void
    {
        $entity = $args->getObject();

        if ($entity instanceof SoftDeletableInterface) {
            $this->pending[] = new EntitySoftDeletedEvent($entity, $this->actor());
        }
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        $entityManager = $args->getObjectManager();
        $unitOfWork = $entityManager->getUnitOfWork();
        $actor = $this->actor();

        foreach ($unitOfWork->getScheduledEntityDeletions() as $entity) {
            if ($entity instanceof SoftDeletableInterface) {
                $this->pending[] = $this->purged($entityManager, $unitOfWork, $entity, $actor);
            }
        }

        foreach ($unitOfWork->getScheduledEntityUpdates() as $entity) {
            if (! $entity instanceof SoftDeletableInterface) {
                continue;
            }

            $changes = $unitOfWork->getEntityChangeSet($entity);

            if (! array_key_exists('deletedAt', $changes) || ! is_array($changes['deletedAt'])) {
                continue;
            }

            [$before, $after] = $changes['deletedAt'];

            if ($before === null && $after !== null && ! $this->hasPending($entity)) {
                $this->pending[] = new EntitySoftDeletedEvent($entity, $actor);
            } elseif ($before !== null && $after === null) {
                $this->forgetWhoDeleted($entityManager, $entity);
                $this->pending[] = new EntityRestoredEvent($entity, $actor);
            }
        }
    }

    public function postFlush(): void
    {
        $events = $this->pending;
        $this->pending = [];
        foreach ($events as $event) {
            $this->eventDispatcher->dispatch($event);
        }
    }

    private function hasPending(SoftDeletableInterface $entity): bool
    {
        foreach ($this->pending as $event) {
            if ($event instanceof EntitySoftDeletedEvent && $event->getEntity() === $entity) {
                return true;
            }
        }

        return false;
    }

    /**
     * The blameable listener fills `deleted_by` on any change of `deleted_at`, restoring included. When the
     * entity had no `deleted_by` to clear, that leaves the user who restored it behind.
     */
    private function forgetWhoDeleted(EntityManagerInterface $entityManager, SoftDeletableInterface $entity): void
    {
        if (! $entity->getDeletedBy() instanceof UserInterface) {
            return;
        }

        $entity->markRestored();
        $entityManager->getUnitOfWork()->recomputeSingleEntityChangeSet($entityManager->getClassMetadata($entity::class), $entity);
    }

    private function purged(EntityManagerInterface $entityManager, UnitOfWork $unitOfWork, SoftDeletableInterface $entity, ?UserInterface $actor): EntityPurgedEvent
    {
        return new EntityPurgedEvent(
            $entityManager->getClassMetadata($entity::class)->getName(),
            $unitOfWork->getEntityIdentifier($entity),
            $entity instanceof TenantAwareInterface ? $entity->getTenantId() : null,
            $actor,
        );
    }

    private function actor(): ?UserInterface
    {
        $user = $this->security->getUser();

        return $user instanceof UserInterface ? $user : null;
    }
}
