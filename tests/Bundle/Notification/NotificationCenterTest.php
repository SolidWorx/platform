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

namespace SolidWorx\Platform\Tests\Bundle\Notification;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use SolidWorx\Platform\NotificationBundle\Entity\Dismissal;
use SolidWorx\Platform\NotificationBundle\Enum\Level;
use SolidWorx\Platform\NotificationBundle\Exception\MissingTenantException;
use SolidWorx\Platform\NotificationBundle\NotificationCenter;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantContext;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\EventDispatcher\EventDispatcher;

#[CoversClass(NotificationCenter::class)]
final class NotificationCenterTest extends NotificationOrmTestCase
{
    private TenantContext $context;

    protected function setUp(): void
    {
        $this->context = new TenantContext(new EventDispatcher());
    }

    public function testSendUsesExplicitTenant(): void
    {
        $explicit = $this->ulid();
        $this->context->setTenant($this->ulid());
        $user = $this->createUser();

        $notification = $this->center(multiTenancy: true)->send($user, 'Hi', 'Body', Level::Notice, $explicit);

        $this->assertEquals($explicit, $notification->getTenantId());
        $this->assertEquals($user->getId(), $notification->getRecipientId());
        $this->assertSame(Level::Notice, $notification->getLevel());
    }

    public function testSendFallsBackToTenantContext(): void
    {
        $tenant = $this->ulid();
        $this->context->setTenant($tenant);

        $this->assertEquals($tenant, $this->center(multiTenancy: true)->send(recipient: null, title: 'Hi', body: 'Body')->getTenantId());
    }

    public function testSendWithoutTenantThrowsWhenMultiTenancyOn(): void
    {
        $this->expectException(MissingTenantException::class);

        $this->center(multiTenancy: true)->send(recipient: null, title: 'Hi', body: 'Body');
    }

    public function testSendWithoutTenantOkWhenMultiTenancyOff(): void
    {
        $this->assertNull($this->center(multiTenancy: false)->send(recipient: null, title: 'Hi', body: 'Body')->getTenantId());
    }

    public function testSendIgnoresTenantWhenMultiTenancyOff(): void
    {
        $this->context->setTenant($this->ulid());

        $this->assertNull($this->center(multiTenancy: false)->send(recipient: null, title: 'Hi', body: 'Body', tenant: $this->ulid())->getTenantId());
    }

    public function testTitleTooLongThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->center(multiTenancy: false)->send(recipient: null, title: str_repeat('a', 121), body: 'Body');
    }

    public function testBodyTooLongThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->center(multiTenancy: false)->send(recipient: null, title: 'Hi', body: str_repeat('a', 4097));
    }

    public function testDismissIsIdempotent(): void
    {
        $em = $this->createEntityManager();
        $center = new NotificationCenter($em, new MockClock('2026-12-01'), multiTenancyEnabled: false, tenantContext: $this->context);
        $user = $this->createUser();
        $notification = $center->send(recipient: null, title: 'Hi', body: 'Body');

        $center->dismiss($notification, $user);
        $center->dismiss($notification, $user);

        $this->assertCount(1, $em->getRepository(Dismissal::class)->findAll());
    }

    private function center(bool $multiTenancy): NotificationCenter
    {
        return new NotificationCenter($this->createEntityManager(), new MockClock('2026-12-01'), $multiTenancy, $this->context);
    }
}
