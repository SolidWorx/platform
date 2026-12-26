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
use Pentiminax\UX\DataTables\Model\AbstractDataTable;
use Pentiminax\UX\DataTables\Test\DataTableRequestBuilder;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\Tests\Bundle\DataGrid\Fixtures\Entity\GridUser;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;
use function assert;
use function is_string;
use function sys_get_temp_dir;

/**
 * Boots {@see DataGridTestKernel} with an in-memory database holding two users, `user` and
 * `admin`, and gives the tests a browser that keeps the kernel between requests.
 */
abstract class DataGridKernelTestCase extends TestCase
{
    protected DataGridTestKernel $kernel;

    protected KernelBrowser $client;

    protected EntityManagerInterface $entityManager;

    #[Override]
    public static function setUpBeforeClass(): void
    {
        // Compile once per class; every test boots the cached container.
        new Filesystem()->remove(sys_get_temp_dir() . DataGridTestKernel::TMP_DIR);
    }

    #[Override]
    protected function setUp(): void
    {
        $this->kernel = new DataGridTestKernel($this->datagridConfig());
        $this->kernel->boot();

        $client = $this->kernel->getContainer()->get('test.client');
        $this->assertInstanceOf(KernelBrowser::class, $client);
        // One kernel for the whole test, so the in-memory database survives between requests.
        $client->disableReboot();
        $this->client = $client;

        $entityManager = $this->kernel->getContainer()->get('doctrine.orm.entity_manager');
        $this->assertInstanceOf(EntityManagerInterface::class, $entityManager);
        new SchemaTool($entityManager)->createSchema($entityManager->getMetadataFactory()->getAllMetadata());
        $this->entityManager = $entityManager;

        $entityManager->persist(new GridUser('user', ['ROLE_USER']));
        $entityManager->persist(new GridUser('admin', ['ROLE_ADMIN']));
        $entityManager->flush();
        $entityManager->clear();
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->kernel->shutdown();
    }

    /**
     * The raw `datagrid:` section the kernel is built with.
     *
     * @return array<string, mixed>
     */
    protected function datagridConfig(): array
    {
        return [];
    }

    /**
     * The user as the provider loads it: the firewall refreshes the user on every request and logs
     * out one that differs from what the provider returns.
     */
    protected function logIn(string $username): void
    {
        $provider = $this->testContainer()->get('security.user.provider.concrete.users');
        $this->assertInstanceOf(UserProviderInterface::class, $provider);

        $this->client->loginUser($provider->loadUserByIdentifier($username));
    }

    /**
     * @param class-string<AbstractDataTable> $grid
     */
    protected function dataRequest(string $grid): DataTableRequestBuilder
    {
        $registry = $this->testContainer()->get('datatables.ajax.registry');
        $this->assertInstanceOf(AjaxDataTableRegistry::class, $registry);

        $router = $this->testContainer()->get('router');
        $this->assertInstanceOf(UrlGeneratorInterface::class, $router);

        return new DataTableRequestBuilder($this->client, $registry, $router, $grid);
    }

    /**
     * @param class-string<AbstractDataTable> $grid
     */
    protected function tokenFor(string $grid): string
    {
        $registry = $this->testContainer()->get('datatables.ajax.registry');
        $this->assertInstanceOf(AjaxDataTableRegistry::class, $registry);

        $token = $registry->getToken($grid);
        assert(is_string($token));

        return $token;
    }

    protected function testContainer(): ContainerInterface
    {
        $container = $this->kernel->getContainer()->get('test.service_container');
        $this->assertInstanceOf(ContainerInterface::class, $container);

        return $container;
    }
}
