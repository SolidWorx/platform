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

namespace SolidWorx\Platform\LicensingBundle\DependencyInjection;

use Override;
use SolidWorx\Platform\LicensingBundle\Product;
use SolidWorx\Platform\LicensingBundle\ProductRegistry;
use SolidWorx\Platform\PlatformBundle\DependencyInjection\SolidWorxPlatformExtension;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;
use Webmozart\Assert\Assert;
use function array_keys;

final class SolidWorxPlatformLicensingExtension extends Extension implements PrependExtensionInterface
{
    /**
     * @param array<string, mixed> $rawSection The raw (unvalidated) `platform.licensing:` config section.
     */
    public function __construct(
        private readonly array $rawSection,
    ) {
        Assert::allString(array_keys($rawSection));
    }

    #[Override]
    public function load(array $configs, ContainerBuilder $container): void
    {
        /** @var array{app_id: string, install_id: string, vault_directory: string, products: array<string, array{feature: ?string, scope: string, label: string, description: string}>} $config */
        $config = new Processor()->process(new LicensingConfiguration()->getTreeBuilder()->buildTree(), [$this->rawSection]);

        $loader = new PhpFileLoader($container, new FileLocator(__DIR__ . '/../Resources/config'));
        $loader->import('services.php');

        foreach (['app_id', 'install_id', 'vault_directory'] as $key) {
            $container->setParameter('solidworx_platform.licensing.' . $key, $config[$key]);
        }

        $products = [];
        foreach ($config['products'] as $entitlement => $p) {
            // A Definition, not an object: a compiled container cannot dump object arguments.
            $products[] = new Definition(Product::class, [$entitlement, $p['feature'], $p['scope'], $p['label'], $p['description']]);
        }

        $container->getDefinition(ProductRegistry::class)->setArgument('$products', $products);
    }

    #[Override]
    public function prepend(ContainerBuilder $container): void
    {
        // The buy and manage buttons are forms that redirect to the provider, which the browser checks
        // against CSP form-action. The redirect guard itself is passed per response (AddonsController).
        SolidWorxPlatformExtension::allowFormPosts($container, ['lemonsqueezy.com']);
    }
}
