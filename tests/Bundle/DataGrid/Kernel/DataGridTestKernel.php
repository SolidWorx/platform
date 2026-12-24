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

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Knp\Bundle\MenuBundle\KnpMenuBundle;
use Override;
use Pentiminax\UX\DataTables\PentiminaxDataTablesBundle;
use SolidWorx\Platform\DataGridBundle\SolidWorxPlatformDataGridBundle;
use SolidWorx\Platform\PlatformBundle\SolidWorxPlatformBundle;
use SolidWorx\Platform\Tests\Bundle\DataGrid\Fixtures\Grid\AdminClientDataGrid;
use SolidWorx\Platform\Tests\Bundle\DataGrid\Fixtures\Grid\ClientDataGrid;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\Bundle;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\UX\Icons\UXIconsBundle;
use Symfony\UX\StimulusBundle\StimulusBundle;
use Symfony\UX\TwigComponent\TwigComponentBundle;
use Twig\Extra\TwigExtraBundle\TwigExtraBundle;
use function md5;
use function serialize;
use function sys_get_temp_dir;

/**
 * A real kernel with the data grid bundle and ux-datatables, so rendering a grid and calling its
 * Ajax routes go through the services and routes an application gets.
 */
final class DataGridTestKernel extends Kernel
{
    use MicroKernelTrait;

    public const string TMP_DIR = '/solidworx_datagrid_kernel_test';

    /**
     * @param array<string, mixed> $datagrid The raw `datagrid:` section
     */
    public function __construct(
        private readonly array $datagrid = [],
    ) {
        parent::__construct('test', debug: false);
    }

    /**
     * @return iterable<Bundle>
     */
    #[Override]
    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new SecurityBundle();
        yield new TwigBundle();
        yield new TwigExtraBundle();
        yield new TwigComponentBundle();
        yield new StimulusBundle();
        yield new KnpMenuBundle();
        yield new UXIconsBundle();
        yield new DoctrineBundle();
        yield new PentiminaxDataTablesBundle();

        $platform = new SolidWorxPlatformBundle();
        $platform->setPlatformRawConfig([
            'security' => [
                'email_verification' => [
                    'enabled' => false,
                ],
                'two_factor' => [
                    'enabled' => false,
                ],
            ],
            'doctrine' => [
                'types' => [
                    // Replaces DBAL's global date types, which would leak into other tests.
                    'enable_utc_date' => false,
                ],
            ],
        ]);

        yield $platform;

        $dataGrid = new SolidWorxPlatformDataGridBundle();
        $dataGrid->setPlatformRawConfig($this->datagrid + [
            'enabled' => true,
        ]);

        yield $dataGrid;
    }

    #[Override]
    public function getCacheDir(): string
    {
        return sys_get_temp_dir() . self::TMP_DIR . '/' . md5(serialize($this->datagrid)) . '/cache';
    }

    #[Override]
    public function getBuildDir(): string
    {
        return $this->getCacheDir();
    }

    #[Override]
    public function getLogDir(): string
    {
        return sys_get_temp_dir() . self::TMP_DIR . '/log';
    }

    #[Override]
    public function getProjectDir(): string
    {
        return sys_get_temp_dir() . self::TMP_DIR . '/project';
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'datagrid-kernel-test',
            'test' => true,
            'http_method_override' => false,
            'session' => [
                'storage_factory_id' => 'session.storage.factory.mock_file',
            ],
        ]);

        $container->extension('security', [
            'providers' => [
                'users' => [
                    'memory' => [
                        'users' => [
                            'user' => [
                                'password' => 'secret',
                                'roles' => ['ROLE_USER'],
                            ],
                            'admin' => [
                                'password' => 'secret',
                                'roles' => ['ROLE_ADMIN'],
                            ],
                        ],
                    ],
                ],
            ],
            'firewalls' => [
                'main' => [
                    'lazy' => true,
                    'provider' => 'users',
                ],
            ],
        ]);

        $container->extension('doctrine', [
            'dbal' => [
                'url' => 'sqlite:///:memory:',
            ],
            'orm' => [
                'mappings' => [
                    'DataGridFixtures' => [
                        'type' => 'attribute',
                        'is_bundle' => false,
                        'dir' => __DIR__ . '/../Fixtures/Entity',
                        'prefix' => 'SolidWorx\Platform\Tests\Bundle\DataGrid\Fixtures\Entity',
                    ],
                ],
            ],
        ]);

        $container->extension('twig_component', [
            'defaults' => [],
            'anonymous_template_directory' => 'components',
        ]);

        // Set by the UiBundle, which this kernel leaves out.
        $parameters = $container->parameters();
        foreach (['login', 'tenant_invitation', 'tenant_members', 'tenant_no_access', 'tenant_onboarding', 'tenant_select'] as $template) {
            $parameters->set('solidworx_platform_ui.template.' . $template, $template . '.html.twig');
        }

        $services = $container->services();
        $services->defaults()->autowire()->autoconfigure();
        $services->set(ClientDataGrid::class);
        $services->set(AdminClientDataGrid::class);
        $services->set(RenderGridController::class)->public()->tag('controller.service_arguments');
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import('datatables.route_loader::loadRoutes', 'service');
        $routes->add('render_grid', '/grid/{name}')->controller(RenderGridController::class);
    }
}
