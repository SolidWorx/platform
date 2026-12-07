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

namespace SolidWorx\Platform\NotificationBundle\Remote;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Local veto over remote notifications, applied at sync time. Rejected notifications are not stored.
 */
#[AutoconfigureTag(name: 'solidworx_platform.notification.remote_filter')]
interface RemoteNotificationFilterInterface
{
    public function accepts(RemoteNotification $notification): bool;
}
