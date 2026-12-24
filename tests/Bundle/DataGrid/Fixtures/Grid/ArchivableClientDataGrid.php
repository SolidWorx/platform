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

namespace SolidWorx\Platform\Tests\Bundle\DataGrid\Fixtures\Grid;

use Override;
use Pentiminax\UX\DataTables\Attribute\AsDataTable;
use Pentiminax\UX\DataTables\Model\BulkAction;
use Pentiminax\UX\DataTables\Model\BulkActions;
use Pentiminax\UX\DataTables\Mutation\BulkRecords;
use SolidWorx\Platform\DataGridBundle\Attribute\GridOptions;
use SolidWorx\Platform\DataGridBundle\Grid\AbstractDataGrid;
use SolidWorx\Platform\Tests\Bundle\DataGrid\Fixtures\Entity\Client;

/**
 * A bulk action that changes nothing, over at most three rows at a time.
 */
#[AsDataTable(dataClass: Client::class)]
#[GridOptions(maxSelection: 3)]
final class ArchivableClientDataGrid extends AbstractDataGrid
{
    #[Override]
    public function configureBulkActions(BulkActions $actions): BulkActions
    {
        return $actions->add(BulkAction::new('archive', 'Archive')->handler(static function (BulkRecords $records): void {
            foreach ($records as $record) {
                // Walking the records is what counts them as processed.
                unset($record);
            }
        }));
    }
}
