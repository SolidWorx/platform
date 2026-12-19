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

namespace SolidWorx\Platform\NotificationBundle\Fact;

use Composer\InstalledVersions;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class CoreInstallFactProvider implements InstallFactProviderInterface
{
    public function __construct(
        #[Autowire(param: 'solidworx_platform.notification.remote.app_version')]
        private ?string $appVersion,
        #[Autowire(param: 'solidworx_platform.notification.remote.deployment')]
        private ?string $deployment,
        private string $dockerMarker = '/.dockerenv',
    ) {
    }

    public function provide(): array
    {
        $facts = [
            'platform_version' => substr((string) preg_replace('/[^A-Za-z0-9._-]/', '_', InstalledVersions::getPrettyVersion('solidworx/platform') ?? 'dev'), 0, 32),
            'php_version' => \PHP_MAJOR_VERSION . '.' . \PHP_MINOR_VERSION,
            'deployment' => ($this->deployment ?? '') !== '' ? $this->deployment : (is_file($this->dockerMarker) ? 'docker' : 'bare'),
        ];
        if ($this->appVersion !== null) {
            $facts['app_version'] = $this->appVersion;
        }
        return $facts;
    }
}
