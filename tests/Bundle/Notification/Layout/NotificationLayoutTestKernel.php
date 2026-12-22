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

namespace SolidWorx\Platform\Tests\Bundle\Notification\Layout;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Knp\Bundle\MenuBundle\KnpMenuBundle;
use Override;
use SolidWorx\Platform\NotificationBundle\DependencyInjection\SolidWorxPlatformNotificationExtension;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantContext;
use SolidWorx\Platform\PlatformBundle\Twig\Extension\MenuExtension;
use SolidWorx\Platform\PlatformBundle\Twig\Runtime\MenuRuntime;
use SolidWorx\Platform\Tests\Bundle\Notification\Fixtures\NotificationUserProvider;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Translation\PlatformTranslator;
use SolidWorx\Platform\UiBundle\Layout\LayoutResolver;
use SolidWorx\Platform\UiBundle\Twig\Runtime\LayoutRuntime;
use SolidWorx\Platform\UiBundle\Twig\UiExtension;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\Bundle;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\UX\Icons\UXIconsBundle;
use Symfony\UX\StimulusBundle\StimulusBundle;
use Symfony\UX\TwigComponent\TwigComponentBundle;
use Symfony\WebpackEncoreBundle\WebpackEncoreBundle;
use Twig\Extra\TwigExtraBundle\TwigExtraBundle;
use function dirname;
use function md5;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function sys_get_temp_dir;

/**
 * The real Ui layouts with the Notification bundle enabled: the layout slots resolve to `@SolidWorxPlatformNotification/slots/*`.
 * Every HTTP request goes to {@see FailingResponseFactory}, so a test can prove that rendering a page never calls out.
 */
final class NotificationLayoutTestKernel extends Kernel
{
    use MicroKernelTrait;

    public const string NOW = '2026-06-01 12:00:00';

    /**
     * @return iterable<Bundle>
     */
    #[Override]
    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new SecurityBundle();
        yield new DoctrineBundle();
        yield new TwigBundle();
        yield new TwigExtraBundle();
        yield new TwigComponentBundle();
        yield new StimulusBundle();
        yield new UXIconsBundle();
        yield new WebpackEncoreBundle();
        yield new KnpMenuBundle();
    }

    #[Override]
    public function getCacheDir(): string
    {
        return $this->tempDir() . '/cache/' . $this->environment;
    }

    #[Override]
    public function getBuildDir(): string
    {
        return $this->tempDir() . '/build/' . $this->environment;
    }

    #[Override]
    public function getLogDir(): string
    {
        return $this->tempDir() . '/log';
    }

    /**
     * Per checkout: worktrees share the system temp dir, and a container cached by another checkout looks fresh
     * (its resources are that checkout's files), so it would keep serving that checkout's templates.
     */
    private function tempDir(): string
    {
        return sys_get_temp_dir() . '/solidworx_notification_layout_test/' . md5(__DIR__);
    }

    protected function configureContainer(ContainerConfigurator $container, LoaderInterface $loader, ContainerBuilder $builder): void
    {
        $projectDir = dirname(__DIR__, 4);
        $uiFixtures = $projectDir . '/tests/Bundle/Ui/Layout/fixtures';

        $builder->registerExtension(new SolidWorxPlatformNotificationExtension([
            'remote' => [
                'install_id' => 'install-123',
            ],
        ]));
        $container->extension('solid_worx_platform_notification', []);

        // The "single_tenant" environment mirrors the platform with multi-tenancy off: no TenantContext service.
        $multiTenancy = $this->environment !== 'single_tenant';

        $container->parameters()
            ->set('solidworx_platform.multi_tenancy.enabled', value: $multiTenancy)
            ->set('solidworx_platform.multi_tenancy.models.tenant', value: null);

        $container->extension('framework', [
            'secret' => 'notification-layout-test',
            'test' => true,
            'http_method_override' => false,
            'translator' => [
                'paths' => PlatformTranslator::directories(),
            ],
            'handle_all_throwables' => true,
            'csrf_protection' => true,
            'http_client' => [
                'mock_response_factory' => FailingResponseFactory::class,
            ],
            'assets' => [],
            'router' => [
                'utf8' => true,
            ],
            'session' => [
                'storage_factory_id' => 'session.storage.factory.mock_file',
            ],
        ]);

        $container->extension('security', [
            'providers' => [
                'test' => [
                    'id' => NotificationUserProvider::class,
                ],
            ],
            'firewalls' => [
                'main' => [
                    'lazy' => true,
                    'provider' => 'test',
                    'logout' => [
                        'path' => '/logout',
                    ],
                ],
            ],
        ]);

        $container->extension('twig', [
            'paths' => [
                $projectDir . '/src/Bundle/Ui/templates' => 'Ui',
                $projectDir . '/src/Bundle/Platform/Resources/views' => 'SolidWorxPlatform',
                $projectDir . '/src/Bundle/Notification/Resources/views' => 'SolidWorxPlatformNotification',
                __DIR__ . '/templates' => 'LayoutTest',
            ],
        ]);

        $container->extension('twig_component', [
            'defaults' => [],
            'anonymous_template_directory' => 'components',
        ]);

        $container->extension('ux_icons', [
            'icon_dir' => $uiFixtures . '/icons',
            'ignore_not_found' => true,
            'iconify' => [
                'on_demand' => false,
            ],
        ]);

        $container->extension('webpack_encore', [
            'output_path' => $uiFixtures . '/build',
            'strict_mode' => false,
        ]);

        $container->extension('knp_menu', [
            'default_renderer' => 'twig',
            'twig' => [
                'template' => '@SolidWorxPlatform/Menu/menu.html.twig',
            ],
        ]);

        $container->extension('doctrine', [
            'dbal' => [
                'url' => 'sqlite:///:memory:',
            ],
            'orm' => [
                'naming_strategy' => 'doctrine.orm.naming_strategy.underscore_number_aware',
            ],
        ]);

        $services = $container->services()
            ->defaults()
            ->autowire()
            ->autoconfigure();

        $services->set(FailingResponseFactory::class)->public();
        $services->set(NotificationUserProvider::class);
        if ($multiTenancy) {
            $services->set(TenantContext::class);
        }
        $services->set('clock', MockClock::class)
            ->args([self::NOW]);

        $services->set(MenuRuntime::class)
            ->args([service('knp_menu.menu_provider')])
            ->tag('twig.runtime');
        $services->set(MenuExtension::class)
            ->tag('twig.extension');
        $services->set(LayoutResolver::class)
            ->args([[]]);
        $services->set(LayoutRuntime::class)
            ->args([service(LayoutResolver::class)])
            ->tag('twig.runtime');
        $services->set(UiExtension::class)
            ->args([
                '@Ui/Layout/base.html.twig',
                [
                    'app' => '@Ui/Layout/app.html.twig',
                    'condensed' => '@Ui/Layout/condensed.html.twig',
                    'clean' => '@Ui/Layout/clean.html.twig',
                ],
                'Acme Platform',
            ])
            ->tag('twig.extension');
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import(dirname(__DIR__, 4) . '/src/Bundle/Notification/Resources/config/routing.php');
    }
}
