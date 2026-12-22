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

namespace SolidWorx\Platform\Tests\Bundle\Notification\DependencyInjection;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\NotificationBundle\DependencyInjection\SolidWorxPlatformNotificationExtension;
use SolidWorx\Platform\NotificationBundle\Remote\FeedClient;
use SolidWorx\Platform\NotificationBundle\Remote\PublicKeys;
use SolidWorx\Platform\NotificationBundle\SolidWorxPlatformNotificationBundle;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;

#[CoversClass(SolidWorxPlatformNotificationExtension::class)]
final class SolidWorxPlatformNotificationExtensionTest extends TestCase
{
    public function testSetsParameters(): void
    {
        $container = new ContainerBuilder();
        new SolidWorxPlatformNotificationExtension([
            'allowed_link_hosts' => ['example.com'],
            'remote' => [
                'enabled' => true,
                'url' => 'https://n.example.com',
                'app_id' => 'app',
                'install_id' => 'inst',
                'app_version' => '2.0',
                'deployment' => 'bare',
                'public_keys' => [
                    'k1' => 'abc',
                ],
            ],
        ])->load([], $container);

        $p = 'solidworx_platform.notification.';
        $this->assertSame(['example.com'], $container->getParameter($p . 'allowed_link_hosts'));
        $this->assertTrue($container->getParameter($p . 'remote.enabled'));
        $this->assertSame('https://n.example.com', $container->getParameter($p . 'remote.url'));
        $this->assertSame('app', $container->getParameter($p . 'remote.app_id'));
        $this->assertSame('inst', $container->getParameter($p . 'remote.install_id'));
        $this->assertSame('2.0', $container->getParameter($p . 'remote.app_version'));
        $this->assertSame('bare', $container->getParameter($p . 'remote.deployment'));
        $this->assertSame([
            'k1' => 'abc',
        ], $container->getParameter($p . 'remote.public_keys'));
        $this->assertSame([
            'k1' => 'abc',
        ], $container->getDefinition($p . 'payload_verifier')->getArgument('$publicKeys'));

        $client = $container->getDefinition(FeedClient::class);
        $this->assertSame('https://n.example.com', $client->getArgument('$url'));
        $this->assertSame('app', $client->getArgument('$appId'));
        $this->assertSame('inst', $client->getArgument('$installId'));
    }

    public function testDefaultsWhenRemoteDisabled(): void
    {
        $container = new ContainerBuilder();
        new SolidWorxPlatformNotificationExtension([])->load([], $container);

        $this->assertFalse($container->getParameter('solidworx_platform.notification.remote.enabled'));
        $this->assertNull($container->getParameter('solidworx_platform.notification.remote.deployment'));
        $this->assertNull($container->getParameter('solidworx_platform.notification.remote.public_keys'));
        $this->assertSame(PublicKeys::LIVE, $container->getDefinition('solidworx_platform.notification.payload_verifier')->getArgument('$publicKeys'));

        // The client takes strings: a null here fails the app's lint:container.
        $client = $container->getDefinition(FeedClient::class);
        $this->assertTrue($client->isLazy());
        $this->assertSame('', $client->getArgument('$url'));
        $this->assertSame('', $client->getArgument('$appId'));
        $this->assertSame('', $client->getArgument('$installId'));
    }

    public function testPrependsDoctrineMapping(): void
    {
        $container = new ContainerBuilder();
        $container->registerExtension(new class() extends Extension {
            public function load(array $configs, ContainerBuilder $container): void
            {
            }

            public function getAlias(): string
            {
                return 'doctrine';
            }
        });

        new SolidWorxPlatformNotificationExtension([])->prepend($container);

        /** @var array{orm: array{mappings: array{notification: array{type: string, is_bundle: bool, prefix: string, alias: string, dir: string}}}} $doctrine */
        $doctrine = $container->getExtensionConfig('doctrine')[0];
        $mapping = $doctrine['orm']['mappings']['notification'];
        $this->assertSame('attribute', $mapping['type']);
        $this->assertFalse($mapping['is_bundle']);
        $this->assertSame(SolidWorxPlatformNotificationBundle::NAMESPACE . '\\Entity', $mapping['prefix']);
        $this->assertSame('Notification', $mapping['alias']);
        $this->assertDirectoryExists($mapping['dir']);
    }

    public function testSanitizerHostsDropWildcardPrefix(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('router.request_context.base_url', 'https://app.example.org/sub');

        new SolidWorxPlatformNotificationExtension([
            'allowed_link_hosts' => ['example.com', '*.example.com', '*.other.com'],
        ])->prepend($container);

        /** @var array{html_sanitizer: array{sanitizers: array<string, array{allowed_link_hosts: list<string>, allow_relative_links?: bool}>}} $framework */
        $framework = $container->getExtensionConfig('framework')[0];
        $sanitizers = $framework['html_sanitizer']['sanitizers'];
        $this->assertSame(['example.com', 'other.com'], $sanitizers['platform.notification']['allowed_link_hosts']);
        $this->assertSame(['example.com', 'other.com', 'app.example.org'], $sanitizers['platform.notification_app']['allowed_link_hosts']);
        $this->assertArrayNotHasKey('allow_relative_links', $sanitizers['platform.notification']);
        $this->assertTrue($sanitizers['platform.notification_app']['allow_relative_links'] ?? false);
    }
}
