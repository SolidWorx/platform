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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures;

use Override;
use SolidWorx\Platform\PlatformBundle\Config\PlatformConfigSectionInterface;
use Symfony\Component\HttpKernel\Bundle\Bundle;

/**
 * Has no constructor or boot logic, so Symfony 8.2 creates it only on demand.
 */
final class LazyConfigSectionBundle extends Bundle implements PlatformConfigSectionInterface
{
    /**
     * @var array<string, mixed>|null
     */
    public ?array $receivedConfig = null;

    #[Override]
    public function getConfigSectionKey(): string
    {
        return 'saas';
    }

    #[Override]
    public function setPlatformRawConfig(array $rawConfig): void
    {
        $this->receivedConfig = $rawConfig;
    }
}
