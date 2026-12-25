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

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use LogicException;
use SolidWorx\Platform\PlatformBundle\Doctrine\Query\TrashQueryBuilder;
use SolidWorx\Platform\PlatformBundle\Exception\InvalidEntityException;
use SolidWorx\Platform\PlatformBundle\SoftDelete\SoftDeletableInterface;
use function is_a;
use function sprintf;

/**
 * @template T of object
 * @template-extends ServiceEntityRepository<T>
 */
abstract class EntityRepository extends ServiceEntityRepository
{
    /**
     * @param T $entity
     */
    public function save(object $entity, bool $flush = true): void
    {
        if (! is_a($entity, $expected = $this->getEntityName())) {
            throw new InvalidEntityException($expected, $entity::class);
        }

        $em = $this->getEntityManager();
        $em->persist($entity);
        if ($flush) {
            $em->flush();
        }
    }

    /**
     * Removes the entity. An entity that implements {@see SoftDeletableInterface} is soft-deleted:
     * it is hidden from queries and can be restored; removing one that is already soft-deleted deletes it for real. Use {@see self::forceRemove()} to delete it for real.
     * Any other entity is deleted, as always.
     *
     * @param T $entity
     */
    public function remove(object $entity, bool $flush = true): void
    {
        if (! is_a($entity, $expected = $this->getEntityName())) {
            throw new InvalidEntityException($expected, $entity::class);
        }

        $em = $this->getEntityManager();
        $em->remove($entity);
        if ($flush) {
            $em->flush();
        }
    }

    /**
     * Deletes the entity for real, also when it is soft-deletable. The row cannot be restored.
     *
     * @param T $entity
     */
    public function forceRemove(object $entity, bool $flush = true): void
    {
        if (! $entity instanceof SoftDeletableInterface) {
            $this->remove($entity, $flush);

            return;
        }

        // Gedmo deletes for real an entity that is already soft-deleted.
        if (! $entity->isDeleted()) {
            $entity->markDeleted(new DateTimeImmutable('now', new DateTimeZone('UTC')));
        }

        $this->remove($entity, $flush);
    }

    /**
     * Brings a soft-deleted entity back.
     *
     * @param T $entity
     */
    public function restore(object $entity, bool $flush = true): void
    {
        if (! is_a($entity, $expected = $this->getEntityName())) {
            throw new InvalidEntityException($expected, $entity::class);
        }

        if (! $entity instanceof SoftDeletableInterface) {
            throw $this->notSoftDeletable();
        }

        $entity->markRestored();
        $this->save($entity, $flush);
    }

    /**
     * A query builder over the entity that includes soft-deleted rows.
     *
     * Only the soft-delete filter is lifted. The tenant filter still applies, so rows of another
     * tenant stay out of reach.
     */
    public function withTrashed(string $alias = 'e'): TrashQueryBuilder
    {
        if (! is_a($this->getEntityName(), SoftDeletableInterface::class, allow_string: true)) {
            throw $this->notSoftDeletable();
        }

        $builder = new TrashQueryBuilder($this->getEntityManager());

        return $builder->select($alias)->from($this->getEntityName(), $alias);
    }

    /**
     * A query builder over the soft-deleted rows only. Like {@see self::withTrashed()}, the tenant
     * filter still applies.
     */
    public function onlyTrashed(string $alias = 'e'): TrashQueryBuilder
    {
        return $this->withTrashed($alias)->andWhere(sprintf('%s.deletedAt IS NOT NULL', $alias));
    }

    private function notSoftDeletable(): LogicException
    {
        return new LogicException(sprintf('%s is not soft-deletable. Implement %s (use %s) first.', $this->getEntityName(), SoftDeletableInterface::class, 'SoftDeletableTrait'));
    }
}
