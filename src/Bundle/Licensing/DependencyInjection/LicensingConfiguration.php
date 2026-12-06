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
use SolidWorx\Platform\PlatformBundle\Config\PlatformConfigurationInterface;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;

final class LicensingConfiguration implements PlatformConfigurationInterface
{
    public const string SECTION_KEY = 'licensing';

    /**
     * Deliberately not a config key: the service is fixed. Tests override the service argument instead.
     */
    public const string SERVICE_URL = 'https://licensing.solidworx.co';

    #[Override]
    public function getConfigSectionKey(): string
    {
        return self::SECTION_KEY;
    }

    #[Override]
    public function getTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder(self::SECTION_KEY);

        // @formatter:off
        $treeBuilder->getRootNode()
            ->info('In-app licensing configuration')
            ->children()
                ->scalarNode('app_id')->isRequired()->cannotBeEmpty()->info('The application identifier registered with the licensing service')->end()
                ->scalarNode('install_id')->isRequired()->cannotBeEmpty()->info('Unique identifier of this installation (may be an %env()% value)')->end()
                ->scalarNode('vault_directory')->isRequired()->cannotBeEmpty()->info('Directory where license tokens are stored (used for opcache invalidation)')->end()
                ->arrayNode('products')
                    ->info('Purchasable add-ons, keyed by entitlement. Products and prices come from the licensing service.')
                    ->useAttributeAsKey('entitlement')
                    ->defaultValue([])
                    ->arrayPrototype()
                        ->validate()
                            ->ifTrue(static fn (array $p): bool => $p['scope'] === 'install' && ($p['feature'] ?? null) === null)
                            ->thenInvalid('feature is required when scope is install')
                        ->end()
                        ->children()
                            ->scalarNode('feature')->defaultNull()->info('The feature unlocked by this entitlement (required when scope is install)')->end()
                            ->enumNode('scope')->values(['install', 'subject'])->defaultValue('install')->info('What the entitlement is bound to: the install, or a subject such as a company or workspace')->end()
                            ->scalarNode('label')->defaultValue('')->end()
                            ->scalarNode('description')->defaultValue('')->end()
                        ->end()
                    ->end()
                ->end()
            ->end();
        // @formatter:on

        return $treeBuilder;
    }
}
