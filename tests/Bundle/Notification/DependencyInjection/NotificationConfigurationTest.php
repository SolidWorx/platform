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
use SolidWorx\Platform\NotificationBundle\DependencyInjection\NotificationConfiguration;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;

#[CoversClass(NotificationConfiguration::class)]
final class NotificationConfigurationTest extends TestCase
{
    private const array REMOTE = [
        'enabled' => true,
        'url' => 'https://notifications.example.com',
        'app_id' => 'app',
        'install_id' => 'inst',
        'app_version' => '1.0.0',
    ];

    public function testDefaults(): void
    {
        $config = $this->process([]);

        self::assertFalse($config['remote']['enabled']);
        self::assertSame(['solidworx.co', '*.solidworx.co'], $config['allowed_link_hosts']);
        self::assertNull($config['remote']['deployment']);
        self::assertNull($config['remote']['public_keys']);
    }

    public function testEnabledRemoteLoads(): void
    {
        $config = $this->process([
            'remote' => self::REMOTE + [
                'deployment' => 'docker',
            ],
        ]);

        self::assertSame('docker', $config['remote']['deployment']);
    }

    public function testEnabledWithoutUrlIsInvalid(): void
    {
        $remote = self::REMOTE;
        unset($remote['url']);

        $this->expectException(InvalidConfigurationException::class);

        $this->process([
            'remote' => $remote,
        ]);
    }

    public function testDeploymentAcceptsTheAppsOwnValue(): void
    {
        $config = $this->process([
            'remote' => self::REMOTE + [
                'deployment' => 'digitalocean-marketplace',
            ],
        ]);

        self::assertSame('digitalocean-marketplace', $config['remote']['deployment']);
    }

    /**
     * @param array<string, mixed> $raw
     *
     * @return array{allowed_link_hosts: list<string>, remote: array{enabled: bool, deployment: ?string, public_keys: ?array<string, string>}}
     */
    private function process(array $raw): array
    {
        /** @var array{allowed_link_hosts: list<string>, remote: array{enabled: bool, deployment: ?string, public_keys: ?array<string, string>}} */
        return new Processor()->process(new NotificationConfiguration()->getTreeBuilder()->buildTree(), [$raw]);
    }
}
