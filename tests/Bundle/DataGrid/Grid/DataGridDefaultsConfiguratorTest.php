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

namespace SolidWorx\Platform\Tests\Bundle\DataGrid\Grid;

use Pentiminax\UX\DataTables\Enum\Feature;
use Pentiminax\UX\DataTables\Model\DataTable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\DataGridBundle\Grid\DataGridDefaultsConfigurator;
use function array_keys;

#[CoversClass(className: DataGridDefaultsConfigurator::class)]
final class DataGridDefaultsConfiguratorTest extends TestCase
{
    public function testEveryTableGetsTheDefaultPermission(): void
    {
        $table = $this->configure(new DataGridDefaultsConfigurator('ROLE_STAFF', responsive: false, columnControl: false, exportEnabled: false, exportFormats: []));

        $this->assertSame('ROLE_STAFF', $table->getPermission());
    }

    public function testATableOverridesTheDefaultPermissionByCallingPermissionItself(): void
    {
        $table = $this->configure(new DataGridDefaultsConfigurator('IS_AUTHENTICATED_FULLY', responsive: false, columnControl: false, exportEnabled: false, exportFormats: []));

        // What the table's own configureDataTable() does after the configurator ran.
        $table->permission('ROLE_ADMIN');

        $this->assertSame('ROLE_ADMIN', $table->getPermission());
    }

    public function testResponsiveAndColumnControlAreAddedWhenEnabled(): void
    {
        $table = $this->configure(new DataGridDefaultsConfigurator('IS_AUTHENTICATED_FULLY', responsive: true, columnControl: true, exportEnabled: false, exportFormats: []));

        $this->assertSame(['responsive', 'columnControl'], array_keys($table->getExtensions()));
    }

    public function testNoExtensionIsAddedWhenEverythingIsOff(): void
    {
        $table = $this->configure(new DataGridDefaultsConfigurator('IS_AUTHENTICATED_FULLY', responsive: false, columnControl: false, exportEnabled: false, exportFormats: ['csv']));

        $this->assertSame([], $table->getExtensions());
        $this->assertNull($table->getOption('layout'));
    }

    public function testExportButtonsArePlacedInTheLayout(): void
    {
        $table = $this->configure(new DataGridDefaultsConfigurator('IS_AUTHENTICATED_FULLY', responsive: false, columnControl: false, exportEnabled: true, exportFormats: ['xlsx', 'csv']));

        $layout = $table->getOption('layout');
        $this->assertIsArray($layout);
        $this->assertIsArray($layout['topStart'] ?? null);
        $this->assertContains(Feature::BUTTONS, $layout['topStart']);
    }

    public function testAnEmptyFormatListAddsNoButtons(): void
    {
        $table = $this->configure(new DataGridDefaultsConfigurator('IS_AUTHENTICATED_FULLY', responsive: false, columnControl: false, exportEnabled: true, exportFormats: []));

        $this->assertNull($table->getOption('layout'));
    }

    private function configure(DataGridDefaultsConfigurator $configurator): DataTable
    {
        $table = new DataTable('grid');
        $configurator->configure($table);

        return $table;
    }
}
