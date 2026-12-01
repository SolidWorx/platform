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
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\LicensingBundle\DependencyInjection\SolidWorxPlatformLicensingExtension;
use SolidWorx\Platform\LicensingBundle\ProductRegistry;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Dumper\PhpDumper;
use function array_keys;

#[CoversClass(SolidWorxPlatformLicensingExtension::class)]
final class SolidWorxPlatformLicensingExtensionTest extends TestCase
{
    public function testConfiguredProductsSurviveContainerDump(): void
    {
        $container = new ContainerBuilder();
        new SolidWorxPlatformLicensingExtension([
            'app_id' => 'x',
            'install_id' => 'i',
            'vault_directory' => '/v',
            'products' => [
                'pro' => [
                    'feature' => 'f',
                    'billing' => 'one_time',
                    'label' => 'L',
                ],
            ],
        ])->load([], $container);

        // Only the registry matters here; the rest needs services from other bundles.
        foreach (array_keys($container->getDefinitions()) as $id) {
            if ($id !== ProductRegistry::class && $id !== 'service_container') {
                $container->removeDefinition($id);
            }
        }

        $container->getDefinition(ProductRegistry::class)->setPublic(true);
        $container->compile();

        // A compiled container is dumped to PHP, which fails on object arguments.
        $dump = new PhpDumper($container)->dump();

        self::assertIsString($dump);
        self::assertStringContainsString("new \\SolidWorx\\Platform\\LicensingBundle\\Product('pro', 'f', 'install', 'one_time', NULL, 'L', '', '')", $dump);
    }
}
