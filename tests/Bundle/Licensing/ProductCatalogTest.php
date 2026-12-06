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
use SolidWorx\Platform\LicensingBundle\Client\LicensingClient;
use SolidWorx\Platform\LicensingBundle\ProductCatalog;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use function json_encode;

#[CoversClass(ProductCatalog::class)]
final class ProductCatalogTest extends TestCase
{
    public function testOfferForReturnsTheFirstMatchingOffer(): void
    {
        $catalog = $this->catalog(new MockResponse(json_encode([
            'products' => [
                [
                    'product' => 'p1',
                    'entitlement' => 'other',
                    'name' => 'Other',
                    'price' => 100,
                    'currency' => 'USD',
                ],
                [
                    'product' => 'p2',
                    'entitlement' => 'tpl',
                    'name' => 'First',
                    'price' => 200,
                    'currency' => 'USD',
                ],
                [
                    'product' => 'p3',
                    'entitlement' => 'tpl',
                    'name' => 'Second',
                    'price' => 300,
                    'currency' => 'USD',
                ],
            ],
        ], JSON_THROW_ON_ERROR)));

        self::assertSame('p2', $catalog->offerFor('tpl')?->product);
        self::assertNull($catalog->offerFor('missing'));
    }

    public function testOfferForIsNullWhenTheServiceIsUnreachable(): void
    {
        self::assertNull($this->catalog(new MockResponse(info: [
            'error' => 'down',
        ]))->offerFor('tpl'));
    }

    private function catalog(MockResponse $response): ProductCatalog
    {
        return new ProductCatalog(
            new LicensingClient(new MockHttpClient($response), 'https://licensing.test', 'app', 'inst'),
            new ArrayAdapter(),
        );
    }
}
