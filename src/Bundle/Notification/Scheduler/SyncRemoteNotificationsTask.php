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

use Override;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;
use function crc32;
use function intdiv;
use function sprintf;

/**
 * Sync every 4 hours, at times derived from the install id so that installs do not all call the feed at the same moment.
 */
#[AsSchedule(name: 'notification_sync')]
final readonly class SyncRemoteNotificationsTask implements ScheduleProviderInterface
{
    public function __construct(
        #[Autowire(param: 'solidworx_platform.notification.remote.enabled')]
        private bool $enabled,
        #[Autowire(param: 'solidworx_platform.notification.remote.install_id')]
        private ?string $installId,
    ) {
    }

    #[Override]
    public function getSchedule(): Schedule
    {
        $schedule = new Schedule();
        if (! $this->enabled || $this->installId === null) {
            return $schedule;
        }

        $hash = crc32($this->installId);
        $hour = $hash % 4;

        return $schedule->add(RecurringMessage::cron(
            sprintf('%d %d,%d,%d,%d,%d,%d * * *', intdiv($hash, 24) % 60, $hour, $hour + 4, $hour + 8, $hour + 12, $hour + 16, $hour + 20),
            new SyncRemoteNotifications(),
        ));
    }
}
