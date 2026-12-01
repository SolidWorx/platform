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

namespace SolidWorx\Platform\LicensingBundle;

final readonly class ProductRegistry
{
    /**
     * @param list<Product> $products
     */
    public function __construct(
        private array $products,
    ) {
    }

    /**
     * @return list<Product>
     */
    public function all(): array
    {
        return $this->products;
    }

    public function get(string $entitlement): ?Product
    {
        return array_find($this->products, static fn (Product $p): bool => $p->entitlement === $entitlement);
    }

    public function forFeature(string $feature): ?Product
    {
        return array_find($this->products, static fn (Product $p): bool => $p->feature === $feature);
    }
}
