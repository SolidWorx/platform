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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\Money;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use SolidWorx\Platform\PlatformBundle\Money\Money;

/**
 * Entity with two embedded Money values, used to check the mapping against a real database.
 */
#[ORM\Entity]
#[ORM\Table(name: 'priced_item')]
class PricedItem
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    public ?int $id = null;

    public function __construct(
        #[ORM\Embedded(class: Money::class, columnPrefix: 'price_')]
        public Money $price,
        #[ORM\Embedded(class: Money::class, columnPrefix: 'deposit_')]
        public Money $deposit,
    ) {
    }
}
