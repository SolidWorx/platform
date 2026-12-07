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

namespace SolidWorx\Platform\Tests\Bundle\Notification\Scheduler;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\NotificationBundle\Scheduler\SyncRemoteNotificationsTask;
use Symfony\Component\Scheduler\Trigger\CronExpressionTrigger;

#[CoversClass(SyncRemoteNotificationsTask::class)]
final class SyncRemoteNotificationsTaskTest extends TestCase
{
    #[DataProvider('installIds')]
    public function testScheduleTimeDerivedFromInstallId(string $installId, string $cron): void
    {
        $messages = new SyncRemoteNotificationsTask(enabled: true, installId: $installId)->getSchedule()->getRecurringMessages();

        $this->assertCount(1, $messages);
        $this->assertEquals(CronExpressionTrigger::fromSpec($cron), $messages[0]->getTrigger());
    }

    public function testKnownInstallIdsMapToDifferentTimes(): void
    {
        $a = new SyncRemoteNotificationsTask(enabled: true, installId: 'install-a')->getSchedule()->getRecurringMessages()[0]->getTrigger();
        $b = new SyncRemoteNotificationsTask(enabled: true, installId: 'install-b')->getSchedule()->getRecurringMessages()[0]->getTrigger();

        $this->assertNotEquals($a, $b);
    }

    public function testDisabledScheduleIsEmpty(): void
    {
        $this->assertSame([], new SyncRemoteNotificationsTask(enabled: false, installId: null)->getSchedule()->getRecurringMessages());
        $this->assertSame([], new SyncRemoteNotificationsTask(enabled: false, installId: 'x')->getSchedule()->getRecurringMessages());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function installIds(): iterable
    {
        yield 'a' => ['install-a', '47 2,6,10,14,18,22 * * *'];
        yield 'b' => ['install-b', '38 0,4,8,12,16,20 * * *'];
    }
}
