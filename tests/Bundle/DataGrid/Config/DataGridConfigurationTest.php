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

namespace SolidWorx\Platform\Tests\Bundle\DataGrid\Config;

use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\DataGridBundle\Config\DataGridConfiguration;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;

/**
 * @phpstan-import-type DataGridConfig from DataGridConfiguration
 */
#[CoversClass(DataGridConfiguration::class)]
final class DataGridConfigurationTest extends TestCase
{
    private DataGridConfiguration $configuration;

    private Processor $processor;

    #[Override]
    protected function setUp(): void
    {
        $this->configuration = new DataGridConfiguration();
        $this->processor = new Processor();
    }

    public function testGetConfigSectionKeyReturnsDatagrid(): void
    {
        $this->assertSame('datagrid', $this->configuration->getConfigSectionKey());
    }

    public function testTreeBuilderRootNodeIsNamedDatagrid(): void
    {
        $this->assertSame('datagrid', $this->configuration->getTreeBuilder()->buildTree()->getName());
    }

    public function testDefaults(): void
    {
        $config = $this->process([]);

        $this->assertFalse($config['enabled']);
        $this->assertSame(25, $config['page_length']);
        $this->assertSame([10, 25, 50, 100], $config['length_menu']);
        $this->assertTrue($config['responsive']);
        $this->assertTrue($config['column_control']);
        $this->assertSame('table table-vcenter card-table', $config['table_class']);
        $this->assertSame('IS_AUTHENTICATED_FULLY', $config['security']['default_permission']);
        $this->assertTrue($config['export']['enabled']);
        $this->assertSame(['csv', 'xlsx'], $config['export']['formats']);
        $this->assertSame(5000, $config['bulk']['max_selection']);
        $this->assertTrue($config['column_chooser']);
        $this->assertTrue($config['keyboard']);
        $this->assertTrue($config['card_layout']);
        $this->assertSame('comfortable', $config['density']);
        $this->assertFalse($config['preferences']['enabled']);
    }

    public function testAnUnknownDensityIsRejected(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->process([
            'density' => 'spacious',
        ]);
    }

    public function testTheBulkSelectionCapMustBePositive(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->process([
            'bulk' => [
                'max_selection' => 0,
            ],
        ]);
    }

    public function testValuesCanBeOverridden(): void
    {
        $config = $this->process([
            'enabled' => true,
            'page_length' => 50,
            'length_menu' => [50, 100],
            'table_class' => 'table',
            'security' => [
                'default_permission' => 'ROLE_ADMIN',
            ],
            'export' => [
                'formats' => ['csv'],
            ],
        ]);

        $this->assertTrue($config['enabled']);
        $this->assertSame(50, $config['page_length']);
        $this->assertSame([50, 100], $config['length_menu']);
        $this->assertSame('table', $config['table_class']);
        $this->assertSame('ROLE_ADMIN', $config['security']['default_permission']);
        $this->assertSame(['csv'], $config['export']['formats']);
    }

    public function testPageLengthMustBePositive(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->process([
            'page_length' => 0,
        ]);
    }

    public function testPageLengthMustBeOneOfTheLengthMenuValues(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('The "datagrid.page_length" value 30 is not one of the "datagrid.length_menu" values.');

        $this->process([
            'page_length' => 30,
        ]);
    }

    public function testDefaultPermissionCannotBeEmpty(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->process([
            'security' => [
                'default_permission' => '',
            ],
        ]);
    }

    public function testUnknownExportFormatIsRejected(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->process([
            'export' => [
                'formats' => ['pdf'],
            ],
        ]);
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return DataGridConfig
     */
    private function process(array $values): array
    {
        /** @var DataGridConfig */
        return $this->processor->process($this->configuration->getTreeBuilder()->buildTree(), [$values]);
    }
}
