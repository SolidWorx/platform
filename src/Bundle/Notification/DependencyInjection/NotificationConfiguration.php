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

namespace SolidWorx\Platform\NotificationBundle\DependencyInjection;

use Override;
use SolidWorx\Platform\PlatformBundle\Config\PlatformConfigurationInterface;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use function array_key_exists;

final class NotificationConfiguration implements PlatformConfigurationInterface
{
    public const string SECTION_KEY = 'notification';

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
            ->info('In-app notification configuration')
            ->addDefaultsIfNotSet()
            ->children()
                ->arrayNode('allowed_link_hosts')
                    ->info('Hosts a notification body may link to; a leading "*." matches any subdomain')
                    ->scalarPrototype()->cannotBeEmpty()->end()
                    ->defaultValue(['solidworx.co', '*.solidworx.co'])
                ->end()
                ->arrayNode('remote')
                    ->info('Signed remote notification feed')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('enabled')->defaultFalse()->end()
                        ->scalarNode('url')->defaultNull()->info('Feed endpoint, required when enabled')->end()
                        ->scalarNode('app_id')->defaultNull()->info('Required when enabled')->end()
                        ->scalarNode('install_id')->defaultNull()->info('Required when enabled (may be an %env()% value)')->end()
                        ->scalarNode('app_version')->defaultNull()->info('Required when enabled')->end()
                        ->scalarNode('deployment')->defaultNull()->info('How the app was installed, e.g. a marketplace name. May be an %env()% value, read at runtime. Empty or null detects docker or bare')->end()
                        ->arrayNode('public_keys')
                            ->info('kid => base64 public key. Null uses the built-in live keys.')
                            ->defaultNull()
                            ->useAttributeAsKey('kid')
                            ->scalarPrototype()->end()
                        ->end()
                    ->end()
                    ->validate()
                        ->ifTrue(static function (array $remote): bool {
                            if ($remote['enabled'] !== true) {
                                return false;
                            }
                            return array_any(['url', 'app_id', 'install_id', 'app_version'], fn (string $key): bool => ! array_key_exists($key, $remote) || $remote[$key] === null || $remote[$key] === '');
                        })
                        ->thenInvalid('notification.remote requires url, app_id, install_id and app_version when enabled.')
                    ->end()
                ->end()
            ->end();
        // @formatter:on

        return $treeBuilder;
    }
}
