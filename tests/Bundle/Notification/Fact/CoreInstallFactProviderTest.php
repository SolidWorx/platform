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

namespace SolidWorx\Platform\Tests\Bundle\Notification\Fact;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\NotificationBundle\Fact\CoreInstallFactProvider;

#[CoversClass(CoreInstallFactProvider::class)]
final class CoreInstallFactProviderTest extends TestCase
{
    public function testConfiguredValues(): void
    {
        $facts = new CoreInstallFactProvider('1.4.0', 'docker', '/nonexistent')->provide();
        $this->assertSame('1.4.0', $facts['app_version']);
        $this->assertSame('docker', $facts['deployment']);
        $this->assertSame(\PHP_MAJOR_VERSION . '.' . \PHP_MINOR_VERSION, $facts['php_version']);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9._-]{1,32}$/', $facts['platform_version']);
    }

    public function testNullAppVersionIsOmitted(): void
    {
        $this->assertArrayNotHasKey('app_version', new CoreInstallFactProvider(appVersion: null, deployment: 'bare', dockerMarker: '/nonexistent')->provide());
    }

    public function testDeploymentAutoDetect(): void
    {
        $marker = tempnam(sys_get_temp_dir(), 'dockerenv');
        $this->assertNotFalse($marker);
        try {
            $this->assertSame('docker', new CoreInstallFactProvider(appVersion: null, deployment: null, dockerMarker: $marker)->provide()['deployment']);
        } finally {
            unlink($marker);
        }
        $this->assertSame('bare', new CoreInstallFactProvider(appVersion: null, deployment: null, dockerMarker: $marker)->provide()['deployment']);
        // An unset %env()% default is an empty string.
        $this->assertSame('bare', new CoreInstallFactProvider(appVersion: null, deployment: '', dockerMarker: $marker)->provide()['deployment']);
    }

    public function testDeploymentIsTheAppsOwnValue(): void
    {
        $this->assertSame('proxmox-community', new CoreInstallFactProvider(appVersion: null, deployment: 'proxmox-community', dockerMarker: '/nonexistent')->provide()['deployment']);
    }
}
