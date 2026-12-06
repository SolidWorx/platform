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
use function crc32;
use function intdiv;
use function sprintf;

#[CoversClass(SyncRemoteNotificationsTask::class)]
final class SyncRemoteNotificationsTaskTest extends TestCase
{
    #[DataProvider('installIds')]
    public function testScheduleTimeDerivedFromInstallId(string $installId): void
    {
        $hash = crc32($installId);
        $messages = new SyncRemoteNotificationsTask(enabled: true, installId: $installId)->getSchedule()->getRecurringMessages();

        $this->assertCount(1, $messages);
        $this->assertEquals(CronExpressionTrigger::fromSpec(sprintf('%d %d * * *', intdiv($hash, 24) % 60, $hash % 24)), $messages[0]->getTrigger());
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
     * @return iterable<string, array{string}>
     */
    public static function installIds(): iterable
    {
        yield 'a' => ['install-a'];
        yield 'b' => ['install-b'];
    }
}
