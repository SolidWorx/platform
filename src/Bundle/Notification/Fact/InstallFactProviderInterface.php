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

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag(name: 'solidworx_platform.notification.install_fact')]
interface InstallFactProviderInterface
{
    /**
     * Anonymous install-level facts. Must never contain personal data.
     *
     * @return array<string, string>
     */
    public function provide(): array;
}
