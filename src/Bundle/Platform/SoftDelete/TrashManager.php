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

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use InvalidArgumentException;
use SolidWorx\Platform\PlatformBundle\Doctrine\Query\TrashQueryBuilder;
use Symfony\Component\Uid\Ulid;
use Symfony\Component\Uid\Uuid;
use function count;
use function sprintf;

/**
 * Lists, restores and purges the soft-deleted items of a registered type.
 *
 * Every lookup goes through Doctrine with the tenant filter on, so an item of another tenant is
 * never listed and never found by its id. It does not ask the voter: callers (the trash
 * controller, the component) do that, because the question is who is acting, and the purge command
 * acts as no one.
 */
final readonly class TrashManager
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * The newest items in the trash first.
     *
     * @return list<SoftDeletableInterface>
     */
    public function items(SoftDeletableType $type, int $limit = 100): array
    {
        /** @var list<SoftDeletableInterface> $items */
        $items = $this->builder($type)
            ->orderBy('e.deletedAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return $items;
    }

    public function count(SoftDeletableType $type): int
    {
        return (int) $this->builder($type)->select('COUNT(e)')->getQuery()->getSingleScalarResult();
    }

    public function find(SoftDeletableType $type, string $id): ?SoftDeletableInterface
    {
        $metadata = $this->entityManager->getClassMetadata($type->class);
        $field = $metadata->getSingleIdentifierFieldName();

        try {
            $value = $this->identifier($metadata, $field, $id);
        } catch (InvalidArgumentException) {
            return null;
        }

        $item = $this->builder($type)
            ->andWhere(sprintf('e.%s = :id', $field))
            ->setParameter('id', $value, $metadata->getTypeOfField($field))
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $item instanceof SoftDeletableInterface ? $item : null;
    }

    public function restore(SoftDeletableInterface $item): void
    {
        $item->markRestored();
        $this->entityManager->flush();
    }

    public function purge(SoftDeletableInterface $item): void
    {
        // Removing an entity that is already in the trash deletes it for real.
        $this->entityManager->remove($item);
        $this->entityManager->flush();
    }

    /**
     * @param list<SoftDeletableInterface> $items
     */
    public function purgeAll(array $items): int
    {
        foreach ($items as $item) {
            $this->entityManager->remove($item);
        }

        $this->entityManager->flush();

        return count($items);
    }

    public function builder(SoftDeletableType $type): TrashQueryBuilder
    {
        $builder = new TrashQueryBuilder($this->entityManager);

        return $builder->select('e')->from($type->class, 'e')->where('e.deletedAt IS NOT NULL');
    }

    /**
     * @param ClassMetadata<object> $metadata
     */
    private function identifier(ClassMetadata $metadata, string $field, string $id): mixed
    {
        return match ($metadata->getTypeOfField($field)) {
            'ulid' => Ulid::fromString($id),
            'uuid' => Uuid::fromString($id),
            default => $id,
        };
    }
}
