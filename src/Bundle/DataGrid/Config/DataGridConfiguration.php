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

namespace SolidWorx\Platform\DataGridBundle\Config;

use Override;
use SolidWorx\Platform\PlatformBundle\Config\PlatformConfigurationInterface;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use function in_array;
use function is_array;
use function sprintf;
use function var_export;

/**
 * @phpstan-type DataGridConfig array{
 *     enabled: bool,
 *     page_length: int,
 *     length_menu: list<int>,
 *     responsive: bool,
 *     column_control: bool,
 *     table_class: string,
 *     security: array{default_permission: string},
 *     export: array{enabled: bool, formats: list<'csv'|'xlsx'>},
 *     bulk: array{max_selection: int},
 *     column_chooser: bool,
 *     keyboard: bool,
 *     card_layout: bool,
 *     density: 'comfortable'|'compact',
 *     preferences: array{enabled: bool},
 * }
 */
final class DataGridConfiguration implements PlatformConfigurationInterface
{
    #[Override]
    public function getConfigSectionKey(): string
    {
        return 'datagrid';
    }

    #[Override]
    public function getTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder('datagrid');

        // @formatter:off
        $treeBuilder->getRootNode()
            ->info('Data grid configuration')
            ->addDefaultsIfNotSet()
            ->validate()
                ->ifTrue(static fn (array $config): bool => is_array($config['length_menu']) && ! in_array($config['page_length'], $config['length_menu'], strict: true))
                ->then(static function (array $config): never {
                    throw new InvalidConfigurationException(sprintf(
                        'The "datagrid.page_length" value %s is not one of the "datagrid.length_menu" values. Add it to the menu or choose one of its entries.',
                        var_export($config['page_length'], return: true),
                    ));
                })
            ->end()
            ->children()
                ->booleanNode('enabled')
                    ->info('Register the data grid bundle and pentiminax/ux-datatables; off by default')
                    ->defaultFalse()
                ->end()
                ->integerNode('page_length')
                    ->info('Rows shown per page')
                    ->min(1)
                    ->defaultValue(25)
                ->end()
                ->arrayNode('length_menu')
                    ->info('Page size options offered to the user')
                    ->integerPrototype()->min(1)->end()
                    ->defaultValue([10, 25, 50, 100])
                ->end()
                ->booleanNode('responsive')
                    ->info('Collapse overflowing columns into an expandable child row')
                    ->defaultTrue()
                ->end()
                ->booleanNode('column_control')
                    ->info('Show per-column ordering and search controls in the header')
                    ->defaultTrue()
                ->end()
                ->booleanNode('column_chooser')
                    ->info('Add a button that shows and hides columns')
                    ->defaultTrue()
                ->end()
                ->booleanNode('keyboard')
                    ->info('Move between cells with the arrow keys, and select rows with the space bar')
                    ->defaultTrue()
                ->end()
                ->booleanNode('card_layout')
                    ->info('Below 576px, show each row as a card of label and value pairs instead of collapsing its columns')
                    ->defaultTrue()
                ->end()
                ->enumNode('density')
                    ->info('Row density a grid starts with; a user can switch it when preferences are enabled')
                    ->values(['comfortable', 'compact'])
                    ->defaultValue('comfortable')
                ->end()
                ->arrayNode('preferences')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('enabled')
                            ->info('Save each user\'s column visibility and row density per grid, in the user\'s preferences; adds POST /datagrid/preferences/{grid}')
                            ->defaultFalse()
                        ->end()
                    ->end()
                ->end()
                ->scalarNode('table_class')
                    ->info('CSS classes applied to the rendered table element')
                    ->cannotBeEmpty()
                    ->defaultValue('table table-vcenter card-table')
                ->end()
                ->arrayNode('security')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('default_permission')
                            ->info('Attribute a user needs to render a grid and reach its Ajax routes, unless the grid sets its own permission()')
                            ->cannotBeEmpty()
                            ->defaultValue('IS_AUTHENTICATED_FULLY')
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('export')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('enabled')
                            ->info('Add server-side export buttons to every grid')
                            ->defaultTrue()
                        ->end()
                        ->arrayNode('formats')
                            ->info('Export formats offered')
                            ->enumPrototype()->values(['csv', 'xlsx'])->end()
                            ->defaultValue(['csv', 'xlsx'])
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('bulk')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->integerNode('max_selection')
                            ->info('Most rows one bulk action may change; a larger selection is refused. A grid overrides it with #[GridOptions(maxSelection: ...)]')
                            ->min(1)
                            ->defaultValue(5000)
                        ->end()
                    ->end()
                ->end()
            ->end();
        // @formatter:on

        return $treeBuilder;
    }
}
