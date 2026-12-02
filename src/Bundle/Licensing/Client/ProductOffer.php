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

namespace SolidWorx\Platform\LicensingBundle\Client;

/**
 * One product on sale, from `GET /v1/apps/{app_id}/products`. Unsigned: it only drives what the page shows.
 */
final readonly class ProductOffer
{
    /**
     * @param int         $price        minor units, before tax, after the product's discount
     * @param int|null    $regularPrice minor units before the discount; null when not discounted
     * @param string|null $interval     day|week|month|year for a subscription, null for a one-time product
     */
    public function __construct(
        public string $product,
        public string $entitlement,
        public string $name,
        public int $price,
        public ?int $regularPrice,
        public string $currency,
        public ?string $interval,
        public int $intervalCount,
    ) {
    }
}
