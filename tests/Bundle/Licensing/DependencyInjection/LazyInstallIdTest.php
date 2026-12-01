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

namespace SolidWorx\Platform\Tests\Bundle\Licensing\DependencyInjection;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;
use SolidWorx\Platform\LicensingBundle\DependencyInjection\SolidWorxPlatformLicensingExtension;
use SolidWorx\Platform\LicensingBundle\Feature\LicensedFeatureGate;
use SolidWorx\Platform\PlatformBundle\Feature\FeatureGate;
use SolidWorx\Platform\PlatformBundle\Feature\NoopFeatureGate;
use Symfony\Bundle\FrameworkBundle\Secrets\DotenvVault;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Dumper\PhpDumper;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;
use Symfony\Component\Routing\RequestContext;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The install id is an %env()% the app may not be able to supply yet (e.g. before install).
 * Resolving it must not happen while FeatureGate is built, or every gated page would 500.
 */
#[CoversClass(SolidWorxPlatformLicensingExtension::class)]
final class LazyInstallIdTest extends TestCase
{
    public function testFeatureGateDoesNotThrowWhenInstallIdCannotBeResolved(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('solidworx_platform.app.name', 'Test');

        $container->register(FeatureGate::class, NoopFeatureGate::class)->setPublic(true);
        $container->register('secrets.vault', DotenvVault::class)->setArguments([sys_get_temp_dir() . '/solidworx-licensing-missing.env']);
        $container->register('cache.app', ArrayAdapter::class);
        $container->setAlias(CacheInterface::class, 'cache.app');
        $container->register(ClockInterface::class, MockClock::class);
        $container->register(LockFactory::class, LockFactory::class)->setArguments([new Definition(InMemoryStore::class)]);
        $container->register('router.request_context', RequestContext::class);
        $container->register(HttpClientInterface::class, MockHttpClient::class);

        new SolidWorxPlatformLicensingExtension([
            'app_id' => 'x',
            'install_id' => '%env(SOLIDWORX_LICENSING_TEST_MISSING_INSTALL_ID)%',
            'vault_directory' => sys_get_temp_dir(),
            'products' => [
                'remove_branding' => [
                    'feature' => 'custom_branding',
                    'billing' => 'subscription',
                ],
            ],
        ])->load([], $container);

        $container->compile();

        // Only a dumped container resolves %env()% at runtime, as a real app does.
        $class = 'LazyInstallIdTestContainer' . bin2hex(random_bytes(4));
        $code = new PhpDumper($container)->dump([
            'class' => $class,
        ]);
        self::assertIsString($code);
        eval('?>' . $code);

        /** @var Container $dumped */
        $dumped = new $class();
        $gate = $dumped->get(FeatureGate::class);
        self::assertInstanceOf(LicensedFeatureGate::class, $gate);
        self::assertFalse($gate->isEnabled('custom_branding'));
    }
}
