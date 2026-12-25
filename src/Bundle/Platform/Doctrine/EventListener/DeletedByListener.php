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
use Doctrine\Persistence\ObjectManager;
use Gedmo\Blameable\BlameableListener;
use Gedmo\SoftDeleteable\Event\PostSoftDeleteEventArgs;
use Gedmo\SoftDeleteable\SoftDeleteableListener;
use SolidWorx\Platform\PlatformBundle\SoftDelete\SecurityActorProvider;

/**
 * Gedmo's blameable listener, which fills `deleted_by` (and any other `#[Gedmo\Blameable]` field an
 * app maps) with the signed-in user.
 */
#[AsDoctrineListener(event: Events::loadClassMetadata, priority: 15)] // @phpstan-ignore class.extendsFinalByPhpDoc
#[AsDoctrineListener(event: Events::onFlush, priority: 15)]
#[AsDoctrineListener(event: Events::prePersist, priority: 15)]
#[AsDoctrineListener(event: SoftDeleteableListener::POST_SOFT_DELETE, priority: 15)]
final class DeletedByListener extends BlameableListener
{
    public function __construct(SecurityActorProvider $actorProvider)
    {
        parent::__construct();

        $this->setActorProvider($actorProvider);
    }

    /**
     * Fills the fields that follow `deleted_at` when Gedmo soft-deletes an entity.
     *
     * Gedmo's soft delete records `deleted_at` as an extra update of its own, which the unit of work does
     * not list among the scheduled updates the blameable listener reads. So the listener is asked for the
     * fields here, and what it fills is added to that same extra update.
     *
     * @param PostSoftDeleteEventArgs<ObjectManager> $args
     */
    public function postSoftDelete(PostSoftDeleteEventArgs $args): void
    {
        $entity = $args->getObject();
        $entityManager = $args->getObjectManager();

        if (! $entityManager instanceof EntityManagerInterface) {
            return;
        }

        $metadata = $entityManager->getClassMetadata($entity::class);
        $adapter = $this->getEventAdapter(new OnFlushEventArgs($entityManager));
        $changes = [];

        $config = $this->getConfiguration($entityManager, $metadata->getName());

        foreach (is_array($config['change'] ?? null) ? $config['change'] : [] as $options) {
            if (! is_array($options) || ($options['trackedField'] ?? null) !== 'deletedAt' || ! is_string($options['field'] ?? null)) {
                continue;
            }

            $field = $options['field'];
            $before = $metadata->getFieldValue($entity, $field);
            $this->updateField($entity, $adapter, $metadata, $field);
            $after = $metadata->getFieldValue($entity, $field);

            if ($before !== $after) {
                $changes[$field] = [$before, $after];
            }
        }

        $unitOfWork = $entityManager->getUnitOfWork();

        if ($changes !== []) {
            $unitOfWork->scheduleExtraUpdate($entity, $changes);
        }

        // The extra update leaves the unit of work believing the entity still has its old values, so a restore
        // in the same session would see no change. Bring what it remembers up to date.
        $unitOfWork->recomputeSingleEntityChangeSet($metadata, $entity);
    }
}
