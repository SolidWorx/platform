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
use Doctrine\ORM\Events;
use Doctrine\Persistence\Mapping\ClassMetadata;
use Doctrine\Persistence\ObjectManager;
use Gedmo\SoftDeleteable\SoftDeleteableListener;
use Override;
use SolidWorx\Platform\PlatformBundle\SoftDelete\SoftDeletableInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * Gedmo's soft delete listener, taught to treat every {@see SoftDeletableInterface} entity as
 * soft-deleteable, so apps use the interface and trait and need no `#[Gedmo\SoftDeleteable]` attribute.
 *
 * An entity that carries the attribute itself keeps its own settings. Gedmo turns `remove()` into an
 * update of `deleted_at`, and deletes for real an entity that is already soft-deleted.
 */
#[AsDoctrineListener(event: Events::loadClassMetadata, priority: 20)] // @phpstan-ignore class.extendsFinalByPhpDoc
#[AsDoctrineListener(event: Events::onFlush, priority: 20)]
#[AsDoctrineListener(event: Events::postFlush, priority: 20)]
final class SoftDeletableMetadataListener extends SoftDeleteableListener
{
    public function __construct(ClockInterface $clock)
    {
        parent::__construct();

        $this->setClock($clock);
    }

    /**
     * @param ClassMetadata<object> $metadata
     */
    #[Override]
    public function loadMetadataForObjectClass(ObjectManager $objectManager, $metadata): void
    {
        parent::loadMetadataForObjectClass($objectManager, $metadata);

        $class = $metadata->getName();

        if (isset(self::$configurations[$this->name][$class])
            || ! $metadata->getReflectionClass()->implementsInterface(SoftDeletableInterface::class)
            || ! $metadata->hasField('deletedAt')
        ) {
            return;
        }

        self::$configurations[$this->name][$class] = [
            'softDeleteable' => true,
            'fieldName' => 'deletedAt',
            'timeAware' => false,
            'hardDelete' => true,
        ];
    }
}
