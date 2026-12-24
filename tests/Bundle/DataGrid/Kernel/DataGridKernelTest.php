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

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Pentiminax\UX\DataTables\Ajax\AjaxDataTableRegistry;
use Pentiminax\UX\DataTables\Twig\DataTablesExtension;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\Tests\Bundle\DataGrid\Fixtures\Grid\AdminClientDataGrid;
use SolidWorx\Platform\Tests\Bundle\DataGrid\Fixtures\Grid\ClientDataGrid;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\User\UserProviderInterface;
use function assert;
use function html_entity_decode;
use function http_build_query;
use function is_string;
use function json_decode;
use function sys_get_temp_dir;

/**
 * Renders grids and calls their Ajax data route through a real kernel, so the platform defaults,
 * the Doctrine column fallback and the default permission are checked where upstream applies them.
 */
#[CoversNothing]
#[RequiresPhpExtension(extension: 'pdo_sqlite')]
final class DataGridKernelTest extends TestCase
{
    private DataGridTestKernel $kernel;

    private KernelBrowser $client;

    #[Override]
    public static function setUpBeforeClass(): void
    {
        // Compile once; every test boots the cached container.
        new Filesystem()->remove(sys_get_temp_dir() . DataGridTestKernel::TMP_DIR);
    }

    #[Override]
    protected function setUp(): void
    {
        $this->kernel = new DataGridTestKernel();
        $this->kernel->boot();

        $client = $this->kernel->getContainer()->get('test.client');
        $this->assertInstanceOf(KernelBrowser::class, $client);
        // One kernel for the whole test, so the in-memory database survives between requests.
        $client->disableReboot();
        $this->client = $client;

        $entityManager = $this->kernel->getContainer()->get('doctrine.orm.entity_manager');
        $this->assertInstanceOf(EntityManagerInterface::class, $entityManager);
        new SchemaTool($entityManager)->createSchema($entityManager->getMetadataFactory()->getAllMetadata());

        $entityManager->getConnection()->insert('Client', [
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

    #[Override]
    protected function tearDown(): void
    {
        $this->kernel->shutdown();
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
     * The user as the provider loads it: the firewall refreshes the user on every request and logs
     * out one that differs from what the provider returns.
     */
    private function logIn(string $username): void
    {
        $provider = $this->testContainer()->get('security.user.provider.concrete.users');
        $this->assertInstanceOf(UserProviderInterface::class, $provider);

        $this->client->loginUser($provider->loadUserByIdentifier($username));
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
     * @param class-string $grid
     */
    private function requestData(string $grid): void
    {
        $registry = $this->testContainer()->get('datatables.ajax.registry');
        $this->assertInstanceOf(AjaxDataTableRegistry::class, $registry);

        $token = $registry->getToken($grid);
        assert(is_string($token));

        $this->client->request('GET', '/datatables/ajax/data?' . http_build_query([
            'table' => $token,
            'draw' => 1,
            'start' => 0,
            'length' => 10,
        ]));
    }

    private function testContainer(): ContainerInterface
    {
        $container = $this->kernel->getContainer()->get('test.service_container');
        $this->assertInstanceOf(ContainerInterface::class, $container);

        return $container;
    }
}
