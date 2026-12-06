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

namespace SolidWorx\Platform\Tests\Bundle\Licensing\DependencyInjection;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\LicensingBundle\DependencyInjection\LicensingConfiguration;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;

#[CoversClass(LicensingConfiguration::class)]
final class LicensingConfigurationTest extends TestCase
{
    private const array MINIMAL = [
        'app_id' => 'x',
        'install_id' => 'i',
        'vault_directory' => '/v',
        'products' => [],
    ];

    public function testMinimalConfigLoads(): void
    {
        $config = $this->process(self::MINIMAL);

        self::assertSame('x', $config['app_id']);
        self::assertSame([], $config['products']);
    }

    public function testProductDefaults(): void
    {
        $config = $this->process([
            ...self::MINIMAL,
            'products' => [
                'pro' => [
                    'feature' => 'f',
                ],
            ],
        ]);

        self::assertSame('install', $config['products']['pro']['scope']);
        self::assertSame('', $config['products']['pro']['label']);
    }

    public function testUnknownProductScopeIsInvalid(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->process([
            ...self::MINIMAL,
            'products' => [
                'pro' => [
                    'feature' => 'f',
                    'scope' => 'company',
                ],
            ],
        ]);
    }

    public function testSubjectScopeDoesNotNeedFeature(): void
    {
        $config = $this->process([
            ...self::MINIMAL,
            'products' => [
                'template_modern' => [
                    'scope' => 'subject',
                ],
            ],
        ]);

        self::assertSame('subject', $config['products']['template_modern']['scope']);
        self::assertNull($config['products']['template_modern']['feature']);
    }

    public function testInstallScopeRequiresFeature(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageMatches('/feature is required when scope is install/');

        $this->process([
            ...self::MINIMAL,
            'products' => [
                'pro' => [
                    'scope' => 'install',
                ],
            ],
        ]);
    }

    /**
     * Prices and product ids come from the licensing service (SPEC.md: never hard-code a price).
     */
    #[DataProvider('provideServiceOwnedProductKey')]
    public function testProductPriceAndIdAreNotConfigurable(string $key): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->process([
            ...self::MINIMAL,
            'products' => [
                'pro' => [
                    'feature' => 'f',
                    $key => 'x',
                ],
            ],
        ]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideServiceOwnedProductKey(): iterable
    {
        yield 'price' => ['price'];
        yield 'product' => ['product'];
    }

    #[DataProvider('provideNotConfigurable')]
    public function testServiceUrlAndPublicKeysAreNotConfigurable(string $key, mixed $value): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->process([
            ...self::MINIMAL,
            $key => $value,
        ]);
    }

    /**
     * @return iterable<string, array{string, mixed}>
     */
    public static function provideNotConfigurable(): iterable
    {
        yield 'service_url' => ['service_url', 'https://x'];
        yield 'public_keys' => ['public_keys', []];
    }

    /**
     * @param array<string, mixed> $raw
     *
     * @return array{app_id: string, products: array<string, array{scope: string, label: string, feature: ?string}>}
     */
    private function process(array $raw): array
    {
        /** @var array{app_id: string, products: array<string, array{scope: string, label: string, feature: ?string}>} */
        return new Processor()->process(new LicensingConfiguration()->getTreeBuilder()->buildTree(), [$raw]);
    }
}
