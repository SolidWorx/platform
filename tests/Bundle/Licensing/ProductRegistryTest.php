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

namespace SolidWorx\Platform\Tests\Bundle\Licensing;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\LicensingBundle\Product;
use SolidWorx\Platform\LicensingBundle\ProductRegistry;

#[CoversClass(ProductRegistry::class)]
#[CoversClass(Product::class)]
final class ProductRegistryTest extends TestCase
{
    public function testForFeatureFindsMappedProduct(): void
    {
        $product = new Product('pro', 'feat', 'install', 'Pro', 'desc');
        $registry = new ProductRegistry([$product]);

        self::assertSame($product, $registry->forFeature('feat'));
        self::assertSame($product, $registry->get('pro'));
        self::assertSame([$product], $registry->all());
    }

    public function testUnknownReturnsNull(): void
    {
        $registry = new ProductRegistry([]);

        self::assertNull($registry->get('nope'));
        self::assertNull($registry->forFeature('nope'));
    }

    public function testForFeatureSkipsSubjectProducts(): void
    {
        $subject = new Product('template_modern', null, 'subject', 'Modern', 'desc');
        $install = new Product('pro', 'feat', 'install', 'Pro', 'desc');
        $registry = new ProductRegistry([$subject, $install]);

        self::assertTrue($subject->isSubjectScoped());
        self::assertFalse($install->isSubjectScoped());
        self::assertSame($install, $registry->forFeature('feat'));
        self::assertSame($subject, $registry->get('template_modern'));
    }
}
