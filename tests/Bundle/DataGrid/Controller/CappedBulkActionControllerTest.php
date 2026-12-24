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

namespace SolidWorx\Platform\Tests\Bundle\DataGrid\Controller;

use const JSON_THROW_ON_ERROR;
use Override;
use Pentiminax\UX\DataTables\Ajax\AjaxDataTableRegistry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use SolidWorx\Platform\DataGridBundle\Controller\CappedBulkActionController;
use SolidWorx\Platform\Tests\Bundle\DataGrid\Fixtures\Grid\ArchivableClientDataGrid;
use SolidWorx\Platform\Tests\Bundle\DataGrid\Kernel\DataGridKernelTestCase;
use Symfony\Component\HttpFoundation\Response;
use function is_string;
use function json_decode;
use function json_encode;

/**
 * A bulk action over more rows than `#[GridOptions(maxSelection: 3)]` allows is refused, whether
 * the rows were picked one by one or as "every matching row".
 */
#[CoversClass(CappedBulkActionController::class)]
#[RequiresPhpExtension('pdo_sqlite')]
final class CappedBulkActionControllerTest extends DataGridKernelTestCase
{
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['North 1', 'North 2', 'South 1', 'South 2', 'South 3'] as $index => $company) {
            $this->entityManager->getConnection()->insert('Client', [
                'id' => $index + 1,
                'companyName' => $company,
                'notes' => '',
                'active' => 1,
                'seatCount' => 1,
                'monthlyFee' => '10.00',
                'createdAt' => '2026-01-01 00:00:00',
                'internalToken' => 'hidden',
            ]);
        }

        $this->logIn('user');
    }

    public function testASelectionWithinTheCapRuns(): void
    {
        $payload = $this->bulk([
            'ids' => [1, 2, 3],
        ], Response::HTTP_OK);

        $this->assertTrue($payload['success'] ?? null);
        $this->assertSame(3, $payload['processed'] ?? null);
    }

    public function testASelectionOverTheCapIsRefused(): void
    {
        $payload = $this->bulk([
            'ids' => [1, 2, 3, 4],
        ], Response::HTTP_UNPROCESSABLE_ENTITY);

        $this->assertFalse($payload['success'] ?? null);
        $this->assertSame('4 rows are selected, but a bulk action can change at most 3 at a time. Narrow the selection and try again.', $payload['message'] ?? null);
    }

    public function testRepeatedIdsCountOnce(): void
    {
        $payload = $this->bulk([
            'ids' => [1, 1, 2, 2, 3, 3],
        ], Response::HTTP_OK);

        $this->assertSame(3, $payload['processed'] ?? null);
    }

    public function testSelectingEveryMatchingRowOverTheCapIsRefused(): void
    {
        $payload = $this->bulk([
            'allMatching' => true,
            'query' => $this->displayed(''),
        ], Response::HTTP_UNPROCESSABLE_ENTITY);

        $this->assertIsString($payload['message'] ?? null);
        $this->assertStringStartsWith('5 rows are selected', $payload['message']);
    }

    public function testSelectingEveryMatchingRowWithinTheCapRuns(): void
    {
        $payload = $this->bulk([
            'allMatching' => true,
            'query' => $this->displayed('North'),
        ], Response::HTTP_OK);

        $this->assertSame(2, $payload['processed'] ?? null);
    }

    /**
     * The DataTables request the browser was displaying, searching for $search.
     *
     * @return array<string, mixed>
     */
    private function displayed(string $search): array
    {
        return [
            'draw' => 3,
            'start' => 0,
            'length' => 10,
            'search' => [
                'value' => $search,
                'regex' => 'false',
            ],
            'columns' => [
                [
                    'data' => 'companyName',
                    'name' => 'companyName',
                    'searchable' => 'true',
                    'orderable' => 'true',
                ],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $selection
     *
     * @return array<string, mixed>
     */
    private function bulk(array $selection, int $status): array
    {
        $this->client->request('GET', '/_test/csrf/ux_datatables_mutation');
        $csrf = (string) $this->client->getResponse()->getContent();

        $registry = $this->testContainer()->get('datatables.ajax.registry');
        $this->assertInstanceOf(AjaxDataTableRegistry::class, $registry);
        $token = $registry->getActionToken(ArchivableClientDataGrid::class);
        $this->assertTrue(is_string($token));

        $this->client->request('POST', '/datatables/ajax/bulk', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_CSRF_TOKEN' => $csrf,
        ], content: json_encode([
            'dataTable' => $token,
            'action' => 'archive',
            ...$selection,
        ], JSON_THROW_ON_ERROR));

        $response = $this->client->getResponse();
        $this->assertSame($status, $response->getStatusCode(), (string) $response->getContent());

        $payload = json_decode((string) $response->getContent(), associative: true, flags: JSON_THROW_ON_ERROR);
        $this->assertIsArray($payload);

        /** @var array<string, mixed> $payload */
        return $payload;
    }
}
