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

namespace SolidWorx\Platform\NotificationBundle\Scheduler;

use SolidWorx\Platform\NotificationBundle\Remote\FeedSynchronizer;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class SyncRemoteNotificationsHandler
{
    public function __construct(
        private FeedSynchronizer $synchronizer,
    ) {
    }

    public function __invoke(SyncRemoteNotifications $message): void
    {
        $this->synchronizer->sync();
    }
}
