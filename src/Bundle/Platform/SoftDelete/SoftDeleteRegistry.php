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
use InvalidArgumentException;
use ReflectionClass;
use SolidWorx\Platform\PlatformBundle\Attributes\Trashable;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use function is_a;
use function sprintf;

/**
 * The soft-deletable types the trash knows: the mapped entities that carry {@see Trashable}.
 *
 * The types are read from Doctrine's mapped classes on first use and kept, because only the trash
 * and the purge command ask for them.
 */
final class SoftDeleteRegistry
{
    /**
     * @var array<string, SoftDeletableType>|null
     */
    private ?array $types = null;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        #[Autowire(param: 'solidworx_platform.soft_delete.retention_days')]
        private readonly int $defaultRetentionDays,
    ) {
    }

    /**
     * @return array<string, SoftDeletableType> by key
     */
    public function all(): array
    {
        if ($this->types !== null) {
            return $this->types;
        }

        $types = [];

        foreach ($this->entityManager->getMetadataFactory()->getAllMetadata() as $metadata) {
            $class = $metadata->getName();
            $attributes = (new ReflectionClass($class))->getAttributes(Trashable::class);

            if ($attributes === []) {
                continue;
            }

            if (! is_a($class, SoftDeletableInterface::class, allow_string: true)) {
                throw new InvalidArgumentException(sprintf('"%s" cannot be listed in the trash: it does not implement %s.', $class, SoftDeletableInterface::class));
            }

            $trashable = $attributes[0]->newInstance();
            $type = new SoftDeletableType(
                $class,
                $trashable->label,
                $trashable->icon,
                $trashable->displayProperty,
                $trashable->restoreAttribute,
                $trashable->purgeAttribute,
                $trashable->retentionDays,
            );
            $types[$type->key()] = $type;
        }

        return $this->types = $types;
    }

    public function get(string $key): ?SoftDeletableType
    {
        return $this->all()[$key] ?? null;
    }

    /**
     * The days an item of the type stays in the trash before it is purged.
     */
    public function retentionDays(SoftDeletableType $type): int
    {
        return $type->retentionDays ?? $this->defaultRetentionDays;
    }
}
