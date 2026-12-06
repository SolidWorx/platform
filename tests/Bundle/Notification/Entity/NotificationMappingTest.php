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

namespace SolidWorx\Platform\Tests\Bundle\Notification\Entity;

use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use SolidWorx\Platform\NotificationBundle\Entity\Dismissal;
use SolidWorx\Platform\NotificationBundle\Entity\Notification;
use SolidWorx\Platform\NotificationBundle\Enum\Audience;
use SolidWorx\Platform\NotificationBundle\Enum\Level;
use SolidWorx\Platform\NotificationBundle\Enum\Source;
use SolidWorx\Platform\Tests\Bundle\Notification\NotificationOrmTestCase;

#[CoversClass(Notification::class)]
#[CoversClass(Dismissal::class)]
final class NotificationMappingTest extends NotificationOrmTestCase
{
    public function testPersistsAndReloadsEveryField(): void
    {
        $em = $this->createEntityManager();
        $id = $this->ulid();
        $tenant = $this->ulid();
        $recipient = $this->ulid();
        $published = CarbonImmutable::parse('2026-01-02 03:04:05');
        $expires = CarbonImmutable::parse('2026-02-03 04:05:06');
        $created = CarbonImmutable::parse('2026-01-01 00:00:00');

        $em->persist(new Notification(Source::Remote, Level::Urgent, Audience::All, 'Title', 'Body', $published, 'r1', $tenant, $recipient, 'kind', $expires, $id, $created));
        $em->flush();
        $em->clear();

        $n = $em->find(Notification::class, $id);
        $this->assertInstanceOf(Notification::class, $n);
        $this->assertSame(Source::Remote, $n->getSource());
        $this->assertSame(Level::Urgent, $n->getLevel());
        $this->assertSame('r1', $n->getRemoteId());
        $this->assertTrue($tenant->equals($n->getTenantId()));
        $this->assertTrue($recipient->equals($n->getRecipientId()));
        $this->assertSame('kind', $n->getKind());
        $this->assertSame('Title', $n->getTitle());
        $this->assertSame('Body', $n->getBody());
        $this->assertEquals($published, $n->getPublishedAt());
        $this->assertEquals($expires, $n->getExpiresAt());
        $this->assertEquals($created, $n->getCreatedAt());
        $this->assertTrue($n->isExpired(CarbonImmutable::parse('2026-03-01')));
        $this->assertFalse($n->isExpired(CarbonImmutable::parse('2026-01-15')));
    }

    public function testDeletingNotificationDeletesDismissals(): void
    {
        $em = $this->createEntityManager();
        $em->getConnection()->executeStatement('PRAGMA foreign_keys = ON');
        $n = new Notification(Source::App, Level::Notice, Audience::All, 'T', 'B', CarbonImmutable::now(), id: $this->ulid());
        $em->persist($n);
        $em->persist(new Dismissal($n, $this->ulid()));
        $em->flush();

        $em->remove($n);
        $em->flush();

        $this->assertSame(0, $em->getConnection()->fetchOne('SELECT COUNT(*) FROM platform_notification_dismissal'));
    }
}
