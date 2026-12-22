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

namespace SolidWorx\Platform\Tests\Bundle\Notification\Controller;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Override;
use SolidWorx\Platform\NotificationBundle\DependencyInjection\SolidWorxPlatformNotificationExtension;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantContext;
use SolidWorx\Platform\Tests\Bundle\Notification\Fixtures\NotificationUserProvider;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Translation\PlatformTranslator;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Bundle\Bundle;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Uid\Ulid;
use Symfony\UX\TwigComponent\TwigComponentBundle;
use Twig\Extra\TwigExtraBundle\TwigExtraBundle;
use Webmozart\Assert\Assert;
use function dirname;
use function is_string;
use function sys_get_temp_dir;

/**
 * Serves the notification routes over HTTP: real routing, firewall, CSRF, Doctrine (in-memory SQLite) and Twig.
 *
 * Test-only plumbing: the `X-Test-Tenant` header sets the tenant for the request, and `/_test/csrf` hands out a
 * `notification_dismiss` token from the client's session. The app layout is a stub (`ui_layout_app`).
 */
final class NotificationControllerTestKernel extends Kernel
{
    use MicroKernelTrait;

    public const string NOW = '2026-06-01 12:00:00';

    public const string INSTALL_ID = 'install-123';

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
    }

    #[Override]
    public function getCacheDir(): string
    {
        return sys_get_temp_dir() . '/solidworx_notification_controller_test/cache/' . $this->environment;
    }

    #[Override]
    public function getBuildDir(): string
    {
        return sys_get_temp_dir() . '/solidworx_notification_controller_test/build/' . $this->environment;
    }

    #[Override]
    public function getLogDir(): string
    {
        return sys_get_temp_dir() . '/solidworx_notification_controller_test/log';
    }

    #[AsEventListener(event: KernelEvents::REQUEST)]
    public function setTenant(RequestEvent $event): void
    {
        $tenant = $event->getRequest()->headers->get('X-Test-Tenant');

        if (is_string($tenant)) {
            $tenantContext = $this->testContainer()->get(TenantContext::class);
            Assert::isInstanceOf($tenantContext, TenantContext::class);
            $tenantContext->setTenant(Ulid::fromString($tenant));
        }
    }

    public function csrfToken(): Response
    {
        $tokenManager = $this->testContainer()->get('security.csrf.token_manager');
        Assert::isInstanceOf($tokenManager, CsrfTokenManagerInterface::class);

        return new Response($tokenManager->getToken('notification_dismiss')->getValue());
    }

    protected function configureContainer(ContainerConfigurator $container, LoaderInterface $loader, ContainerBuilder $builder): void
    {
        $projectDir = dirname(__DIR__, 4);

        $builder->registerExtension(new SolidWorxPlatformNotificationExtension([
            'remote' => [
                'install_id' => self::INSTALL_ID,
            ],
        ]));
        $container->extension('solid_worx_platform_notification', []);

        $container->parameters()
            // Normally set by PlatformBundle, which this kernel does not register.
            ->set('solidworx_platform.multi_tenancy.enabled', value: true)
            ->set('solidworx_platform.multi_tenancy.models.tenant', value: null);

        $container->extension('framework', [
            'secret' => 'notification-controller-test',
            'test' => true,
            'http_method_override' => false,
            'translator' => [
                'paths' => PlatformTranslator::directories(),
            ],
            'handle_all_throwables' => true,
            'csrf_protection' => true,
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
                ],
            ],
        ]);

        $container->extension('twig', [
            'paths' => [
                __DIR__ . '/templates' => null,
                $projectDir . '/src/Bundle/Notification/Resources/views' => 'SolidWorxPlatformNotification',
                $projectDir . '/src/Bundle/Ui/templates' => 'Ui',
            ],
            'globals' => [
                'ui_layout_app' => 'layout.html.twig',
            ],
        ]);

        $container->extension('twig_component', [
            'defaults' => [],
            'anonymous_template_directory' => 'components',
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
            ->autowire();

        $services->set(NotificationUserProvider::class);
        $services->set(TenantContext::class);
        $services->set('clock', MockClock::class)
            ->args([self::NOW]);
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import(dirname(__DIR__, 4) . '/src/Bundle/Notification/Resources/config/routing.php');
        $routes->add('test_csrf', '/_test/csrf')
            ->controller('kernel::csrfToken');
    }

    private function testContainer(): ContainerInterface
    {
        $container = $this->getContainer()->get('test.service_container');
        Assert::isInstanceOf($container, ContainerInterface::class);

        return $container;
    }
}
