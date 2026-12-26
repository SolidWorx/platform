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
use Pentiminax\UX\DataTables\Model\AbstractDataTable;
use Pentiminax\UX\DataTables\Twig\DataTablesExtension;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use SolidWorx\Platform\Tests\Bundle\DataGrid\Fixtures\Grid\AdminClientDataGrid;
use SolidWorx\Platform\Tests\Bundle\DataGrid\Fixtures\Grid\ClientDataGrid;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Response;
use function html_entity_decode;
use function http_build_query;
use function json_decode;

/**
 * Renders grids and calls their Ajax data route through a real kernel, so the platform defaults,
 * the Doctrine column fallback and the default permission are checked where upstream applies them.
 */
#[CoversNothing]
#[RequiresPhpExtension('pdo_sqlite')]
final class DataGridKernelTest extends DataGridKernelTestCase
{
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->entityManager->getConnection()->insert('Client', [
            'id' => 1,
            'companyName' => 'Acme',
            'notes' => '',
            'active' => 1,
            'seatCount' => 3,
            'monthlyFee' => '10.00',
            'createdAt' => '2026-01-01 00:00:00',
            'internalToken' => 'hidden',
        ]);
    }

    public function testAGridRendersWithThePlatformDefaults(): void
    {
        $this->logIn('user');

        $view = $this->renderGrid('client');

        $this->assertSame('bs5', $view['styleFramework'] ?? null);
        $this->assertTrue($view['serverSide'] ?? null);
        $this->assertSame(25, $view['pageLength'] ?? null);
        $this->assertSame([10, 25, 50, 100], $view['lengthMenu'] ?? null);
        $this->assertIsArray($view['responsive'] ?? null);
        $this->assertIsArray($view['columnControl'] ?? null);
        $this->assertIsString($view['exportUrl'] ?? null, 'The server-side export buttons are on by default.');

        $columns = $view['columns'] ?? null;
        $this->assertIsArray($columns);
        $this->assertContains('companyName', array_column($columns, 'data'));
    }

    public function testTheTableCarriesTheConfiguredClass(): void
    {
        $this->logIn('user');
        $this->client->request('GET', '/grid/client');

        $table = new Crawler((string) $this->client->getResponse()->getContent())->filter('table');

        $this->assertSame('table table-vcenter card-table', $table->attr('class'));
        $this->assertSame('ClientDataGrid', $table->attr('id'));
    }

    public function testASignedOutVisitorCannotRenderAGrid(): void
    {
        $this->client->catchExceptions(catchExceptions: false);

        $this->expectExceptionMessageIsOrContains('Access to this DataTable is denied.');

        $this->client->request('GET', '/grid/client');
    }

    public function testTheDataRouteServesRowsToASignedInUser(): void
    {
        $this->logIn('user');

        $this->requestData(ClientDataGrid::class);

        $this->assertSame(Response::HTTP_OK, $this->client->getResponse()->getStatusCode(), (string) $this->client->getResponse()->getContent());

        $payload = json_decode((string) $this->client->getResponse()->getContent(), associative: true);
        $this->assertIsArray($payload);
        $this->assertSame(1, $payload['recordsTotal'] ?? null);

        $rows = $payload['data'] ?? null;
        $this->assertIsArray($rows);
        $this->assertIsArray($rows[0] ?? null);
        $this->assertSame('Acme', $rows[0]['companyName'] ?? null);
    }

    public function testTheDataRouteRefusesASignedOutVisitor(): void
    {
        $this->requestData(ClientDataGrid::class);

        $this->assertGreaterThanOrEqual(Response::HTTP_BAD_REQUEST, $this->client->getResponse()->getStatusCode());
        $this->assertStringNotContainsString('Acme', (string) $this->client->getResponse()->getContent());
    }

    public function testAGridsOwnPermissionReplacesTheDefault(): void
    {
        $this->logIn('user');
        $this->requestData(AdminClientDataGrid::class);

        $this->assertSame(Response::HTTP_FORBIDDEN, $this->client->getResponse()->getStatusCode(), (string) $this->client->getResponse()->getContent());

        $this->logIn('admin');
        $this->requestData(AdminClientDataGrid::class);

        $this->assertSame(Response::HTTP_OK, $this->client->getResponse()->getStatusCode(), (string) $this->client->getResponse()->getContent());
    }

    /**
     * @return array<string, mixed>
     */
    private function renderGrid(string $name): array
    {
        $this->client->request('GET', '/grid/' . $name);

        $this->assertSame(Response::HTTP_OK, $this->client->getResponse()->getStatusCode(), (string) $this->client->getResponse()->getContent());

        $html = (string) $this->client->getResponse()->getContent();
        $attribute = new Crawler($html)->filter('table')->attr(DataTablesExtension::VIEW_ATTRIBUTE);
        $this->assertIsString($attribute);

        $view = json_decode(html_entity_decode($attribute), associative: true);
        $this->assertIsArray($view);

        /** @var array<string, mixed> $view */
        return $view;
    }

    /**
     * @param class-string<AbstractDataTable> $grid
     */
    private function requestData(string $grid): void
    {
        $this->client->request('GET', '/datatables/ajax/data?' . http_build_query([
            'table' => $this->tokenFor($grid),
            'draw' => 1,
            'start' => 0,
            'length' => 10,
        ]));
    }
}
