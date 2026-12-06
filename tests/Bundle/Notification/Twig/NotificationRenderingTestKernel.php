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

namespace SolidWorx\Platform\Tests\Bundle\Notification\Twig;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Override;
use SolidWorx\Platform\NotificationBundle\DependencyInjection\SolidWorxPlatformNotificationExtension;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantContext;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\Bundle;
use Symfony\Component\HttpKernel\Kernel;
use Twig\Extra\TwigExtraBundle\TwigExtraBundle;
use function sys_get_temp_dir;

/**
 * Renders notification bodies through the real Twig environment, with the sanitizers the Notification
 * extension prepends. The full NotificationBundle requires PlatformBundle (Doctrine, security, ...), so only
 * its extension is registered here.
 */
final class NotificationRenderingTestKernel extends Kernel
{
    use MicroKernelTrait;

    public const string APP_HOST = 'app.example.test';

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
    }

    #[Override]
    public function getCacheDir(): string
    {
        return sys_get_temp_dir() . '/solidworx_notification_rendering_test/cache/' . $this->environment;
    }

    #[Override]
    public function getBuildDir(): string
    {
        return sys_get_temp_dir() . '/solidworx_notification_rendering_test/build/' . $this->environment;
    }

    #[Override]
    public function getLogDir(): string
    {
        return sys_get_temp_dir() . '/solidworx_notification_rendering_test/log';
    }

    protected function configureContainer(ContainerConfigurator $container, LoaderInterface $loader, ContainerBuilder $builder): void
    {
        $builder->registerExtension(new SolidWorxPlatformNotificationExtension([]));
        $container->extension('solid_worx_platform_notification', []);

        $container->parameters()
            ->set('router.request_context.host', self::APP_HOST)
            // Normally set by PlatformBundle, which this kernel does not register.
            ->set('solidworx_platform.multi_tenancy.enabled', value: false)
            ->set('solidworx_platform.multi_tenancy.models.tenant', value: null);

        $container->extension('framework', [
            'secret' => 'notification-rendering-test',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
        ]);

        // The bundle's services (sync, repository) need an entity manager to build the container.
        $container->extension('doctrine', [
            'dbal' => [
                'url' => 'sqlite:///:memory:',
            ],
            'orm' => [],
        ]);

        // The controllers and Twig runtime need these; PlatformBundle provides them in an app.
        $container->extension('security', [
            'firewalls' => [
                'main' => [
                    'security' => false,
                ],
            ],
        ]);
        $container->services()
            ->set(TenantContext::class)
            ->autowire();
    }
}
