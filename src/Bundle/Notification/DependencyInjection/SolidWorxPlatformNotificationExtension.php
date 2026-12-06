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

use Override;
use SolidWorx\Platform\NotificationBundle\Remote\PublicKeys;
use SolidWorx\Platform\NotificationBundle\SolidWorxPlatformNotificationBundle;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;
use Webmozart\Assert\Assert;
use function array_keys;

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
    }
}
