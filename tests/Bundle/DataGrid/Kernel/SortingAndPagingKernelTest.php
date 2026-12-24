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

namespace SolidWorx\Platform\Tests\Bundle\DataGrid\Kernel;

use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use SolidWorx\Platform\Tests\Bundle\DataGrid\Fixtures\Grid\ClientDataGrid;
use SolidWorx\Platform\Tests\Bundle\DataGrid\Fixtures\Grid\SortableClientDataGrid;
use function array_column;
use function array_map;
use function substr_count;

/**
 * Sorting is limited to the columns a grid allows, on the server, and offset pagination pages
 * through the rows.
 */
#[CoversNothing]
#[RequiresPhpExtension('pdo_sqlite')]
final class SortingAndPagingKernelTest extends DataGridKernelTestCase
{
    private const array COMPANIES = ['Delta', 'Alpha', 'Echo', 'Charlie', 'Bravo'];

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        foreach (self::COMPANIES as $index => $company) {
            $this->entityManager->getConnection()->insert('Client', [
                'id' => $index + 1,
                'companyName' => $company,
                'notes' => '',
                'active' => 1,
                // The reverse of the insertion order, so sorting by it is visible.
                'seatCount' => 5 - $index,
                'monthlyFee' => '10.00',
                'createdAt' => '2026-01-01 00:00:00',
                'internalToken' => 'hidden',
            ]);
        }

        $this->logIn('user');
    }

    public function testAnAllowedColumnSorts(): void
    {
        $rows = $this->dataRequest(SortableClientDataGrid::class)
            ->orderBy('companyName')
            ->fetch()
            ->rows();

        $this->assertSame(['Alpha', 'Bravo', 'Charlie', 'Delta', 'Echo'], array_column($rows, 'companyName'));
    }

    public function testEveryColumnSortsWhenTheGridDoesNotLimitSorting(): void
    {
        $rows = $this->dataRequest(ClientDataGrid::class)
            ->orderBy('seatCount')
            ->fetch()
            ->rows();

        $this->assertSame(['Bravo', 'Charlie', 'Echo', 'Alpha', 'Delta'], array_column($rows, 'companyName'));
    }

    public function testARequestOrderingByAColumnThatIsNotSortableIsIgnored(): void
    {
        $request = $this->dataRequest(SortableClientDataGrid::class);

        $unordered = array_column($request->fetch()->rows(), 'companyName');

        // A crafted request: every column claims to be orderable, and it orders by seatCount.
        $columns = array_map(static fn (string $name): array => [
            'data' => $name,
            'name' => $name,
            'searchable' => 'true',
            'orderable' => 'true',
        ], ['id', 'companyName', 'notes', 'active', 'seatCount', 'monthlyFee', 'createdAt']);

        $rows = $request
            ->columns($columns)
            ->orderBy('seatCount')
            ->fetch()
            ->rows();

        $this->assertSame(self::COMPANIES, $unordered);
        $this->assertSame($unordered, array_column($rows, 'companyName'));
    }

    public function testTheColumnsThatAreNotSortableAreRenderedAsSuch(): void
    {
        $this->client->request('GET', '/grid/sortable_client');

        $content = (string) $this->client->getResponse()->getContent();

        $this->assertStringContainsString('&quot;name&quot;:&quot;companyName&quot;', $content);
        $this->assertSame(1, substr_count($content, '&quot;orderable&quot;:true'), 'Only companyName is orderable.');
    }

    public function testOffsetPaginationReturnsTheRequestedPage(): void
    {
        $response = $this->dataRequest(ClientDataGrid::class)
            ->orderBy('companyName')
            ->start(2)
            ->length(2)
            ->fetch();

        $response->assertRecordsTotal(5)->assertRecordsFiltered(5);
        $this->assertSame(['Charlie', 'Delta'], array_column($response->rows(), 'companyName'));

        $last = $this->dataRequest(ClientDataGrid::class)
            ->orderBy('companyName')
            ->start(4)
            ->length(2)
            ->fetch();

        $this->assertSame(['Echo'], array_column($last->rows(), 'companyName'));
    }
}
