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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Tenant\RoutePrefix;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Knp\Bundle\MenuBundle\KnpMenuBundle;
use Override;
use SolidWorx\Platform\PlatformBundle\SolidWorxPlatformBundle;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Tenant\RoutePrefix\Fixtures\ItemCounter;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Tenant\RoutePrefix\Fixtures\WorkspaceController;
use SolidWorx\Platform\UiBundle\SolidWorxPlatformUiBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\Bundle;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\UX\Autocomplete\AutocompleteBundle;
use Symfony\UX\Icons\UXIconsBundle;
use Symfony\UX\LiveComponent\LiveComponentBundle;
use Symfony\UX\StimulusBundle\StimulusBundle;
use Symfony\UX\TwigComponent\TwigComponentBundle;
use Symfony\WebpackEncoreBundle\WebpackEncoreBundle;
use Twig\Extra\TwigExtraBundle\TwigExtraBundle;
use function dirname;
use function md5;
use function sys_get_temp_dir;

/**
 * A small real application with the tenant in the URL: the whole platform and its UI, a database, a
 * page with a form and a live component, and real requests.
 */
final class RoutePrefixTestKernel extends Kernel
{
    use MicroKernelTrait;

    public function __construct()
    {
        // Debug, so a change to the configuration or the platform rebuilds the container.
        parent::__construct('test', debug: true);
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
        yield new LiveComponentBundle();
        yield new StimulusBundle();
        yield new UXIconsBundle();
        yield new AutocompleteBundle();
        yield new WebpackEncoreBundle();
        yield new KnpMenuBundle();
        yield new DoctrineBundle();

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
            'multi_tenancy' => [
                'enabled' => true,
                'default_route' => 'workspace_show',
                'route_prefix' => '/workspaces/{tenant}',
                'resolvers' => [
                    'domain' => false,
                    'session' => false,
                    'route' => true,
                ],
            ],
        ]);

        yield $platform;
        yield new SolidWorxPlatformUiBundle();
    }

    #[Override]
    public function getCacheDir(): string
    {
        return $this->workDir() . '/cache';
    }

    #[Override]
    public function getBuildDir(): string
    {
        return $this->getCacheDir();
    }

    #[Override]
    public function getLogDir(): string
    {
        return $this->workDir() . '/log';
    }

    /**
     * A debug kernel writes `config/reference.php` into its project.
     */
    #[Override]
    public function getProjectDir(): string
    {
        return $this->workDir() . '/project';
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $fixtures = dirname(__DIR__, 2) . '/Profile/fixtures';

        $container->extension('framework', [
            'secret' => 'route-prefix-test',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'csrf_protection' => true,
            'form' => true,
            'validation' => [
                'email_validation_mode' => 'html5',
            ],
            'mailer' => [
                'dsn' => 'null://null',
                'headers' => [
                    'from' => 'platform@example.com',
                ],
            ],
            'router' => [
                'utf8' => true,
            ],
            'session' => [
                'storage_factory_id' => 'session.storage.factory.mock_file',
            ],
        ]);

        $container->extension('security', [
            'firewalls' => [
                'main' => [
                    'lazy' => true,
                    'provider' => 'platform_user',
                    'logout' => [
                        'path' => '/logout',
                    ],
                ],
            ],
            'access_control' => [
                [
                    'path' => '^/reports/open$',
                    'roles' => ['PUBLIC_ACCESS'],
                ],
                [
                    'path' => '^/reports',
                    'roles' => ['ROLE_ADMIN'],
                ],
                [
                    'path' => '^/workspaces/[^/]+/reports/closed$',
                    'roles' => ['ROLE_NOBODY'],
                ],
            ],
        ]);

        $container->extension('doctrine', [
            'dbal' => [
                'url' => 'sqlite:///' . $this->workDir() . '/data.db',
            ],
            'orm' => [
                'mappings' => [
                    'Fixtures' => [
                        'type' => 'attribute',
                        'is_bundle' => false,
                        'dir' => dirname(__DIR__, 2) . '/Fixtures/Entity',
                        'prefix' => 'SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\Entity',
                    ],
                ],
            ],
        ]);

        $container->extension('twig', [
            'paths' => [
                __DIR__ . '/Fixtures/templates' => 'RoutePrefix',
            ],
        ]);

        $container->extension('twig_component', [
            'defaults' => [],
            'anonymous_template_directory' => 'components',
        ]);

        $container->extension('ux_icons', [
            'icon_dir' => $fixtures,
            'ignore_not_found' => true,
            'iconify' => [
                'on_demand' => false,
            ],
        ]);

        $container->extension('webpack_encore', [
            'output_path' => $fixtures . '/build',
            'strict_mode' => false,
        ]);

        $services = $container->services()
            ->defaults()
            ->autoconfigure()
            ->autowire();

        $services->set(ItemCounter::class);
        $services->set(WorkspaceController::class);
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import(WorkspaceController::class, 'attribute');
        $routes->import('@LiveComponentBundle/config/routes.php')->prefix('/_components');
        $routes->import('@AutocompleteBundle/config/routes.php')->prefix('/autocomplete');
        $routes->import('@SolidWorxPlatformBundle/Resources/config/routing.php');
        $routes->add('_login_main', '/login');
    }

    private function workDir(): string
    {
        // The checkout is in the key: a container compiled in one worktree loads classes from it.
        return sys_get_temp_dir() . '/solidworx_route_prefix_test/' . md5(__DIR__);
    }
}
