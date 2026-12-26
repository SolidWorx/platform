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

use const JSON_THROW_ON_ERROR;
use Pentiminax\UX\DataTables\Enum\Feature;
use Pentiminax\UX\DataTables\Model\DataTable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\DataGridBundle\Grid\DataGridDefaultsConfigurator;
use function array_is_list;
use function array_keys;
use function is_array;
use function json_decode;
use function json_encode;

#[CoversClass(DataGridDefaultsConfigurator::class)]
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

    public function testTheColumnChooserComesBeforeTheExportButtons(): void
    {
        $table = $this->configure(new DataGridDefaultsConfigurator('IS_AUTHENTICATED_FULLY', responsive: false, columnControl: false, exportEnabled: true, exportFormats: ['csv'], columnChooser: true));

        $buttons = $this->buttons($table);

        $this->assertSame('colvis', $buttons[0] ?? null);
        $this->assertCount(2, $buttons);
    }

    public function testTheColumnChooserNeedsNoExport(): void
    {
        $table = $this->configure(new DataGridDefaultsConfigurator('IS_AUTHENTICATED_FULLY', responsive: false, columnControl: false, exportEnabled: false, exportFormats: [], columnChooser: true));

        $this->assertSame(['colvis'], $this->buttons($table));
    }

    public function testKeyboardNavigationAddsKeyTable(): void
    {
        $table = $this->configure(new DataGridDefaultsConfigurator('IS_AUTHENTICATED_FULLY', responsive: false, columnControl: false, exportEnabled: false, exportFormats: [], keyboard: true));

        $this->assertSame(['keys'], array_keys($table->getExtensions()));
    }

    /**
     * @return list<mixed>
     */
    private function buttons(DataTable $table): array
    {
        $layout = json_decode(json_encode($table->getOptions()['layout'] ?? null, JSON_THROW_ON_ERROR), associative: true, flags: JSON_THROW_ON_ERROR);
        $this->assertIsArray($layout);
        $this->assertIsArray($layout['topStart'] ?? null);

        foreach ($layout['topStart'] as $feature) {
            if (is_array($feature) && is_array($feature['buttons'] ?? null) && array_is_list($feature['buttons'])) {
                return $feature['buttons'];
            }
        }

        self::fail('The layout places no buttons.');
    }

    private function configure(DataGridDefaultsConfigurator $configurator): DataTable
    {
        $table = new DataTable('grid');
        $configurator->configure($table);

        return $table;
    }
}
