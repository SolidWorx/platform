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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\Autocomplete;

use Doctrine\ORM\EntityManagerInterface;
use function array_filter;
use function array_map;
use function array_values;

/**
 * Stands in for an application's "recent" and "favourite" provider: the tests set the ids.
 */
final class ItemSections
{
    /**
     * @var list<int>
     */
    public array $recent = [];

    /**
     * @var list<int>
     */
    public array $favourites = [];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @return list<Item>
     */
    public function recent(): array
    {
        return $this->load($this->recent);
    }

    /**
     * @return list<Item>
     */
    public function favourites(): array
    {
        return $this->load($this->favourites);
    }

    /**
     * @param list<int> $ids
     *
     * @return list<Item>
     */
    private function load(array $ids): array
    {
        return array_values(array_filter(array_map(fn (int $id): ?Item => $this->entityManager->find(Item::class, $id), $ids)));
    }
}
