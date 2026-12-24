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

namespace SolidWorx\Platform\DataGridBundle\Grid;

use Override;
use Pentiminax\UX\DataTables\Contracts\DataTableDefaultsConfiguratorInterface;
use Pentiminax\UX\DataTables\Model\DataTable;
use Pentiminax\UX\DataTables\Model\Extensions\Button;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use function array_map;

/**
 * Stamps the platform defaults onto every table, before the table's own
 * configureDataTable() runs, so a grid overrides any of them by calling the
 * same method itself.
 *
 * The page length, length menu, table class and style framework are prepended
 * to the `data_tables` configuration instead; see the bundle extension.
 */
final readonly class DataGridDefaultsConfigurator implements DataTableDefaultsConfiguratorInterface
{
    /**
     * @param list<'csv'|'xlsx'> $exportFormats
     */
    public function __construct(
        #[Autowire(param: 'solidworx_platform_datagrid.security.default_permission')]
        private string $defaultPermission,
        #[Autowire(param: 'solidworx_platform_datagrid.responsive')]
        private bool $responsive,
        #[Autowire(param: 'solidworx_platform_datagrid.column_control')]
        private bool $columnControl,
        #[Autowire(param: 'solidworx_platform_datagrid.export.enabled')]
        private bool $exportEnabled,
        #[Autowire(param: 'solidworx_platform_datagrid.export.formats')]
        private array $exportFormats,
    ) {
    }

    #[Override]
    public function configure(DataTable $table): void
    {
        // Upstream checks a table's permission when it renders the table and
        // when any Ajax route resolves its token, so this one call guards both.
        $table->permission($this->defaultPermission);

        if ($this->responsive) {
            $table->responsive();
        }

        if ($this->columnControl) {
            $table->columnControl();
        }

        if ($this->exportEnabled && $this->exportFormats !== []) {
            // Server-side: the export streams every filtered row from PHP,
            // not only the page the browser currently holds.
            $table->buttons(array_map(
                static fn (string $format): Button => match ($format) {
                    'csv' => Button::csv(serverSide: true),
                    'xlsx' => Button::excel(serverSide: true),
                },
                $this->exportFormats,
            ));
        }
    }
}
