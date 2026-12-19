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

namespace SolidWorx\Platform\Tests\Bundle\Notification\Repository;

use Carbon\CarbonImmutable;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use SolidWorx\Platform\NotificationBundle\Entity\Dismissal;
use SolidWorx\Platform\NotificationBundle\Entity\Notification;
use SolidWorx\Platform\NotificationBundle\Enum\Audience;
use SolidWorx\Platform\NotificationBundle\Enum\Level;
use SolidWorx\Platform\NotificationBundle\Enum\Source;
use SolidWorx\Platform\NotificationBundle\Repository\NotificationRepository;
use SolidWorx\Platform\PlatformBundle\Model\UserInterface;
use SolidWorx\Platform\Tests\Bundle\Notification\NotificationOrmTestCase;
use Symfony\Component\Uid\Ulid;
use function date_default_timezone_get;
use function date_default_timezone_set;

#[CoversClass(className: NotificationRepository::class)]
final class NotificationRepositoryTest extends NotificationOrmTestCase
{
    private EntityManagerInterface $em;

    private NotificationRepository $repository;

    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->em = $this->createEntityManager();
        $this->repository = $this->createRepository($this->em);
        $this->now = CarbonImmutable::parse('2026-12-01 12:00:00');
    }

    public function testTenantIsolation(): void
    {
        $user = $this->createUser();
        $tenantA = $this->ulid();
        $tenantB = $this->ulid();
        $this->add(tenantId: $tenantA);

        $this->assertCount(1, $this->repository->findActive($user, $tenantA, $this->now));
        $this->assertCount(0, $this->repository->findActive($user, $tenantB, $this->now));
        $this->assertSame(0, $this->repository->countActive($user, $tenantB, $this->now));
        $this->assertCount(0, $this->repository->findHistory($user, $tenantB, $this->now, 1));
    }

    public function testInstallWideVisibleToAllTenants(): void
    {
        $user = $this->createUser();
        $this->add(source: Source::Remote);

        $this->assertCount(1, $this->repository->findActive($user, $this->ulid(), $this->now));
        $this->assertCount(1, $this->repository->findActive($user, tenantId: null, now: $this->now));
        $this->assertSame(1, $this->repository->countActive($user, $this->ulid(), $this->now));
    }

    public function testNullTenantShowsOnlyInstallWideWhenMultiTenancyOn(): void
    {
        $user = $this->createUser();
        $this->add(title: 'tenant', tenantId: $this->ulid());
        $this->add(title: 'wide');

        $on = $this->repository->findActive($user, tenantId: null, now: $this->now);
        $this->assertCount(1, $on);
        $this->assertSame('wide', $on[0]->getTitle());

        $this->assertCount(2, $this->createRepository($this->em, multiTenancyEnabled: false)->findActive($user, tenantId: null, now: $this->now));
    }

    public function testRecipientOnly(): void
    {
        $user = $this->createUser();
        $other = $this->createUser();
        $this->add(recipientId: $user->getId());

        $this->assertCount(1, $this->repository->findActive($user, tenantId: null, now: $this->now));
        $this->assertCount(0, $this->repository->findActive($other, tenantId: null, now: $this->now));
        $this->assertCount(0, $this->repository->findHistory($other, tenantId: null, now: $this->now, page: 1));
    }

    public function testDismissedHiddenFromActiveButInHistory(): void
    {
        $user = $this->createUser();
        $other = $this->createUser();
        $notification = $this->add();
        $this->em->persist(new Dismissal($notification, $user->getId()));
        $this->em->flush();

        $this->assertCount(0, $this->repository->findActive($user, tenantId: null, now: $this->now));
        $this->assertSame(0, $this->repository->countActive($user, tenantId: null, now: $this->now));
        $this->assertCount(1, $this->repository->findHistory($user, tenantId: null, now: $this->now, page: 1));
        $this->assertCount(1, $this->repository->findActive($other, tenantId: null, now: $this->now));
    }

    public function testExpiredHiddenFromActiveButInHistory(): void
    {
        $user = $this->createUser();
        $this->add(expiresAt: CarbonImmutable::parse('2026-11-30'));

        $this->assertCount(0, $this->repository->findActive($user, tenantId: null, now: $this->now));
        $this->assertCount(1, $this->repository->findHistory($user, tenantId: null, now: $this->now, page: 1));
    }

    public function testArrivedBeforeUserJoinedHiddenFromActiveButInHistory(): void
    {
        $user = $this->createUser('2026-06-01');
        $this->add(publishedAt: CarbonImmutable::parse('2026-07-01'), createdAt: CarbonImmutable::parse('2026-05-01'));

        $this->assertCount(0, $this->repository->findActive($user, tenantId: null, now: $this->now));
        $this->assertSame(0, $this->repository->countActive($user, tenantId: null, now: $this->now));
        $this->assertCount(1, $this->repository->findHistory($user, tenantId: null, now: $this->now, page: 1));
    }

    public function testUserIdWithoutARealJoinTimeSeesEverything(): void
    {
        // A UUIDv1 read as a ULID: its timestamp bytes decode to the year 2594. (No NUL byte: SQLite truncates at one.)
        $user = self::createStub(UserInterface::class);
        $user->method('getId')->willReturn(Ulid::fromBinary((string) hex2bin('11EDDD0F4CB979C2AD9CD67FEF8C0701')));
        $this->add(createdAt: CarbonImmutable::parse('2026-05-01'));

        $this->assertCount(1, $this->repository->findActive($user, tenantId: null, now: $this->now));
        $this->assertSame(1, $this->repository->countActive($user, tenantId: null, now: $this->now));
    }

    public function testPublishedBeforeUserJoinedButArrivedAfterIsActive(): void
    {
        // A campaign published before this install existed, received on its first sync.
        $user = $this->createUser('2026-06-01');
        $this->add(publishedAt: CarbonImmutable::parse('2026-05-01'), createdAt: CarbonImmutable::parse('2026-06-02'));

        $this->assertCount(1, $this->repository->findActive($user, tenantId: null, now: $this->now));
        $this->assertSame(1, $this->repository->countActive($user, tenantId: null, now: $this->now));
    }

    public function testJoinCutoffIsTimezoneCorrect(): void
    {
        $original = date_default_timezone_get();
        date_default_timezone_set('America/New_York');

        try {
            $user = $this->createUser('2026-06-01 12:00:00');
            $joined = $user->getId()->getDateTime();
            // Stored as local wall-clock time, like NotificationCenter does with the clock.
            $local = static fn (string $modify): DateTimeImmutable => DateTimeImmutable::createFromInterface($joined)->modify($modify)->setTimezone(new DateTimeZone('America/New_York'));
            $this->add(title: 'after', createdAt: $local('+1 hour'));
            $this->add(title: 'before', createdAt: $local('-1 hour'));

            $active = $this->repository->findActive($user, tenantId: null, now: CarbonImmutable::parse('2026-12-01'));
            $this->assertCount(1, $active);
            $this->assertSame('after', $active[0]->getTitle());
        } finally {
            date_default_timezone_set($original);
        }
    }

    public function testFindVisibleReturnsNullForOtherTenant(): void
    {
        $user = $this->createUser();
        $tenantA = $this->ulid();
        $notification = $this->add(tenantId: $tenantA);

        $this->assertInstanceOf(Notification::class, $this->repository->findVisible($notification->getId(), $user, $tenantA, now: $this->now));
        $this->assertNotInstanceOf(Notification::class, $this->repository->findVisible($notification->getId(), $user, $this->ulid(), now: $this->now));
    }

    public function testFindVisibleReturnsNullForOtherRecipient(): void
    {
        $notification = $this->add(recipientId: $this->createUser()->getId());

        $this->assertNotInstanceOf(Notification::class, $this->repository->findVisible($notification->getId(), $this->createUser(), tenantId: null, now: $this->now));
    }

    public function testScheduledHiddenEverywhereUntilPublished(): void
    {
        $user = $this->createUser('2026-06-01');
        $notification = $this->add(publishedAt: CarbonImmutable::parse('2026-12-02'));
        $later = CarbonImmutable::parse('2026-12-02 00:00:01');

        $this->assertCount(0, $this->repository->findActive($user, tenantId: null, now: $this->now));
        $this->assertSame(0, $this->repository->countActive($user, tenantId: null, now: $this->now));
        $this->assertCount(0, $this->repository->findHistory($user, tenantId: null, now: $this->now, page: 1));
        $this->assertNotInstanceOf(Notification::class, $this->repository->findVisible($notification->getId(), $user, tenantId: null, now: $this->now));

        $this->assertCount(1, $this->repository->findActive($user, tenantId: null, now: $later));
        $this->assertSame(1, $this->repository->countActive($user, tenantId: null, now: $later));
        $this->assertCount(1, $this->repository->findHistory($user, tenantId: null, now: $later, page: 1));
        $this->assertInstanceOf(Notification::class, $this->repository->findVisible($notification->getId(), $user, tenantId: null, now: $later));
    }

    public function testLevelFilter(): void
    {
        $user = $this->createUser();
        $this->add(level: Level::Quiet);
        $this->add(level: Level::Urgent);

        $urgent = $this->repository->findActive($user, tenantId: null, now: $this->now, level: Level::Urgent);
        $this->assertCount(1, $urgent);
        $this->assertSame(Level::Urgent, $urgent[0]->getLevel());
        $this->assertCount(2, $this->repository->findActive($user, tenantId: null, now: $this->now));
    }

    public function testNewestFirstAndPaging(): void
    {
        $user = $this->createUser();
        $this->add(title: 'old', publishedAt: CarbonImmutable::parse('2026-02-01'));
        $this->add(title: 'new', publishedAt: CarbonImmutable::parse('2026-03-01'));

        $this->assertSame('new', $this->repository->findActive($user, tenantId: null, now: $this->now)[0]->getTitle());
        $this->assertSame('old', $this->repository->findHistory($user, tenantId: null, now: $this->now, page: 2, perPage: 1)[0]->getTitle());
    }

    private function add(
        Source $source = Source::App,
        Level $level = Level::Quiet,
        string $title = 'Title',
        ?Ulid $tenantId = null,
        ?Ulid $recipientId = null,
        ?DateTimeImmutable $publishedAt = null,
        ?DateTimeImmutable $expiresAt = null,
        ?DateTimeImmutable $createdAt = null,
    ): Notification {
        $notification = new Notification(
            source: $source,
            level: $level,
            audience: Audience::All,
            title: $title,
            body: 'Body',
            publishedAt: $publishedAt ?? CarbonImmutable::parse('2026-11-01'),
            tenantId: $tenantId,
            recipientId: $recipientId,
            expiresAt: $expiresAt,
            createdAt: $createdAt,
        );
        $this->em->persist($notification);
        $this->em->flush();

        return $notification;
    }
}
