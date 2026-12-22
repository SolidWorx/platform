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

namespace SolidWorx\Platform\NotificationBundle\DependencyInjection;

use const PHP_URL_HOST;
use Override;
use SolidWorx\Platform\NotificationBundle\Remote\FeedClient;
use SolidWorx\Platform\NotificationBundle\Remote\PublicKeys;
use SolidWorx\Platform\NotificationBundle\SolidWorxPlatformNotificationBundle;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;
use Webmozart\Assert\Assert;
use function array_filter;
use function array_keys;
use function array_map;
use function array_unique;
use function array_values;
use function is_string;
use function parse_url;
use function str_starts_with;
use function substr;

final class SolidWorxPlatformNotificationExtension extends Extension implements PrependExtensionInterface
{
    /**
     * @param array<string, mixed> $rawSection The raw (unvalidated) `platform.notification:` config section.
     */
    public function __construct(
        private readonly array $rawSection,
    ) {
        Assert::allString(array_keys($rawSection));
    }

    #[Override]
    public function load(array $configs, ContainerBuilder $container): void
    {
        /** @var array{allowed_link_hosts: list<string>, remote: array{enabled: bool, url: ?string, app_id: ?string, install_id: ?string, app_version: ?string, deployment: ?string, public_keys: ?array<string, string>}} $config */
        $config = new Processor()->process(new NotificationConfiguration()->getTreeBuilder()->buildTree(), [$this->rawSection]);

        $loader = new PhpFileLoader($container, new FileLocator(__DIR__ . '/../Resources/config'));
        $loader->import('services.php');

        $prefix = 'solidworx_platform.notification.';
        $container->setParameter($prefix . 'allowed_link_hosts', $config['allowed_link_hosts']);

        foreach ($config['remote'] as $key => $value) {
            $container->setParameter($prefix . 'remote.' . $key, $value);
        }

        $container->getDefinition($prefix . 'payload_verifier')->setArgument('$publicKeys', $config['remote']['public_keys'] ?? PublicKeys::LIVE);

        // Null while remote is disabled, but the client takes strings and lint:container checks them. It is never
        // called in that case.
        $container->getDefinition(FeedClient::class)
            ->setArgument('$url', $config['remote']['url'] ?? '')
            ->setArgument('$appId', $config['remote']['app_id'] ?? '')
            ->setArgument('$installId', $config['remote']['install_id'] ?? '');
    }

    #[Override]
    public function prepend(ContainerBuilder $container): void
    {
        $container->prependExtensionConfig('doctrine', [
            'orm' => [
                'mappings' => [
                    'notification' => [
                        'is_bundle' => false,
                        'type' => 'attribute',
                        'dir' => __DIR__ . '/../Entity',
                        'prefix' => SolidWorxPlatformNotificationBundle::NAMESPACE . '\\Entity',
                        'alias' => 'Notification',
                    ],
                ],
            ],
        ]);

        $this->prependSanitizers($container);
    }

    /**
     * `platform.notification` renders remote bodies; `platform.notification_app` also lets app notifications link to
     * the app's own host.
     */
    private function prependSanitizers(ContainerBuilder $container): void
    {
        /** @var array{allowed_link_hosts: list<string>} $config */
        $config = new Processor()->process(new NotificationConfiguration()->getTreeBuilder()->buildTree(), [$this->rawSection]);

        // The sanitizer matches a host and all its subdomains ("solidworx.co" allows "blog.solidworx.co", not
        // "evilsolidworx.co"), and has no wildcard syntax, so "*.solidworx.co" becomes "solidworx.co".
        $hosts = array_values(array_unique(array_map(
            static fn (string $host): string => str_starts_with($host, '*.') ? substr($host, 2) : $host,
            $config['allowed_link_hosts'],
        )));

        $sanitizer = [
            'allow_elements' => [
                'p' => [],
                'br' => [],
                'strong' => [],
                'em' => [],
                'ul' => [],
                'ol' => [],
                'li' => [],
                'code' => [],
                'a' => ['href'],
            ],
            // Unsupported markdown output loses its tags but keeps its text; anything else (script, style, img, ...)
            // is dropped with its contents.
            'block_elements' => ['pre', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'div', 'table', 'thead', 'tbody', 'tr', 'th', 'td', 'hr', 'span'],
            'allowed_link_schemes' => ['https'],
            'allowed_link_hosts' => $hosts,
            'force_attributes' => [
                'a' => [
                    'rel' => 'noopener noreferrer',
                    'target' => '_blank',
                ],
            ],
        ];

        $container->prependExtensionConfig('framework', [
            'html_sanitizer' => [
                'sanitizers' => [
                    'platform.notification' => $sanitizer,
                    'platform.notification_app' => [
                        'allowed_link_hosts' => [...$hosts, ...$this->appHosts($container)],
                        // App bodies may link inside the app with "/invoices/123"; remote bodies stay absolute https.
                        'allow_relative_links' => true,
                    ] + $sanitizer,
                ],
            ],
        ]);
    }

    /**
     * The app's own host, read from the routing parameters the application defines (before the router sets its
     * "localhost" default). None defined: app notifications get the same hosts as remote ones.
     *
     * @return list<string>
     */
    private function appHosts(ContainerBuilder $container): array
    {
        $hosts = [];

        if ($container->hasParameter('router.request_context.host')) {
            $hosts[] = $container->getParameter('router.request_context.host');
        }

        if ($container->hasParameter('router.request_context.base_url')) {
            $baseUrl = $container->getParameter('router.request_context.base_url');
            $hosts[] = is_string($baseUrl) ? parse_url($baseUrl, PHP_URL_HOST) : null;
        }

        return array_values(array_filter($hosts, static fn (mixed $host): bool => is_string($host) && $host !== ''));
    }
}
