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

namespace SolidWorx\Platform\Tests\Bundle\DataGrid\Config\Builder;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\DataGridBundle\Config\Builder\DataGridConfigBuilder;
use SolidWorx\Platform\DataGridBundle\Config\DataGridConfiguration;
use Symfony\Component\Config\Definition\Processor;

#[CoversClass(DataGridConfigBuilder::class)]
final class DataGridConfigBuilderTest extends TestCase
{
    public function testEmptyBuilderProducesAnEmptyArray(): void
    {
        $this->assertSame([], DataGridConfigBuilder::create()->build());
    }

    public function testBuiltValuesAreSet(): void
    {
        $config = DataGridConfigBuilder::create()
            ->enabled()
            ->pageLength(50)
            ->lengthMenu([25, 50])
            ->tableClass('table')
            ->defaultPermission('ROLE_ADMIN')
            ->exportFormats(['csv'])
            ->maxBulkSelection(1000)
            ->preferences()
            ->density('compact')
            ->build();

        $this->assertSame([
            'enabled' => true,
            'page_length' => 50,
            'length_menu' => [25, 50],
            'table_class' => 'table',
            'security' => [
                'default_permission' => 'ROLE_ADMIN',
            ],
            'export' => [
                'formats' => ['csv'],
            ],
            'preferences' => [
                'enabled' => true,
            ],
            'density' => 'compact',
            'bulk' => [
                'max_selection' => 1000,
            ],
        ], $config);
    }

    public function testEnabledCanTurnTheBundleBackOff(): void
    {
        $this->assertSame([
            'enabled' => false,
        ], DataGridConfigBuilder::create()->enabled(enabled: false)->build());
    }

    public function testOutputIsAcceptedByTheConfigurationTree(): void
    {
        $built = DataGridConfigBuilder::create()->pageLength(10)->defaultPermission('ROLE_ADMIN')->build();

        $processed = new Processor()->process(
            new DataGridConfiguration()->getTreeBuilder()->buildTree(),
            [$built],
        );

        $this->assertSame(10, $processed['page_length']);
        $this->assertIsArray($processed['security']);
        $this->assertSame('ROLE_ADMIN', $processed['security']['default_permission']);
    }
}
