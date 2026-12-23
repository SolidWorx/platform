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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Localization;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;
use SolidWorx\Platform\PlatformBundle\Localization\UserClock;
use SolidWorx\Platform\PlatformBundle\Preferences\WeekStart;
use SolidWorx\Platform\PlatformBundle\Repository\TenantRepository;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantContext;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\ClockTestUser;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Uid\Ulid;

#[CoversClass(UserClock::class)]
final class UserClockTest extends TestCase
{
    public function testTheUsersOwnTimezoneWinsOverTheTenantAndTheApp(): void
    {
        $clock = $this->clock(tenantTimezone: 'Asia/Tokyo');

        self::assertSame('Europe/Amsterdam', $clock->timezoneName($this->user('Europe/Amsterdam')));
    }

    public function testTheTenantTimezoneIsUsedWhenTheUserHasNone(): void
    {
        $clock = $this->clock(tenantTimezone: 'Asia/Tokyo');

        self::assertSame('Asia/Tokyo', $clock->timezoneName($this->user(null)));
    }

    public function testTheAppDefaultIsUsedWhenNeitherTheUserNorTheTenantHasOne(): void
    {
        self::assertSame('America/New_York', $this->clock(tenantTimezone: null)->timezoneName($this->user(null)));
        self::assertSame('America/New_York', $this->clock(withTenant: false)->timezoneName($this->user(null)));
    }

    public function testAnInvalidStoredTimezoneFallsThroughToTheNextLevel(): void
    {
        $clock = $this->clock(tenantTimezone: 'Asia/Tokyo');

        self::assertSame('Asia/Tokyo', $clock->timezoneName($this->user('Not/AZone')));
    }

    public function testAnInvalidAppDefaultFallsBackToUtc(): void
    {
        self::assertSame('UTC', $this->clock(withTenant: false, appDefault: 'nope')->timezoneName());
    }

    public function testTheSignedInUserIsUsedWhenNoneIsGiven(): void
    {
        $user = $this->user('Africa/Johannesburg');
        $tokens = new TokenStorage();
        $tokens->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));

        $clock = new UserClock($tokens, new MockClock('2024-06-01 10:00:00 UTC'), 'UTC');

        self::assertSame('Africa/Johannesburg', $clock->timezone()->getName());
    }

    public function testNowIsTheSameInstantExpressedInTheUsersTimezone(): void
    {
        $now = $this->clock(withTenant: false)->now($this->user('Asia/Tokyo'));

        self::assertSame('Asia/Tokyo', $now->getTimezone()->getName());
        self::assertSame('2024-06-01 19:00:00', $now->format('Y-m-d H:i:s'));
        self::assertEquals(new DateTimeImmutable('2024-06-01 10:00:00 UTC'), $now);
    }

    public function testAFailingTenantLookupDoesNotBreakTheClock(): void
    {
        $tenants = self::createStub(TenantRepository::class);
        $tenants->method('find')->willThrowException(new \RuntimeException('database is down'));

        $context = new TenantContext(new EventDispatcher());
        $context->setTenant(new Ulid());

        $clock = new UserClock(new TokenStorage(), new MockClock('2024-06-01 10:00:00 UTC'), 'Europe/Paris', $context, $tenants);

        self::assertSame('Europe/Paris', $clock->timezoneName());
    }

    public function testTheUsersOwnWeekStartWinsOverTheTenantAndTheApp(): void
    {
        $clock = $this->clock(tenantWeekStart: WeekStart::Sunday, appWeekStart: 'saturday');

        self::assertSame(WeekStart::Monday, $clock->weekStart($this->user(null)->setPreferences([
            'week_start' => 'monday',
        ])));
    }

    public function testTheTenantWeekStartIsUsedWhenTheUserHasNone(): void
    {
        $clock = $this->clock(tenantWeekStart: WeekStart::Sunday, appWeekStart: 'saturday');

        self::assertSame(WeekStart::Sunday, $clock->weekStart($this->user(null)));
    }

    public function testTheAppWeekStartIsUsedWhenNeitherTheUserNorTheTenantHasOne(): void
    {
        self::assertSame(WeekStart::Saturday, $this->clock(appWeekStart: 'saturday')->weekStart($this->user(null)));
        self::assertSame(WeekStart::Saturday, $this->clock(withTenant: false, appWeekStart: 'saturday')->weekStart($this->user(null)));
    }

    public function testTheWeekStartDefaultsToMonday(): void
    {
        self::assertSame(WeekStart::Monday, $this->clock(withTenant: false)->weekStart($this->user(null)));
        self::assertSame(WeekStart::Monday, new UserClock(new TokenStorage(), new MockClock('2024-06-01 10:00:00 UTC'))->weekStart());
    }

    public function testAnInvalidStoredOrConfiguredWeekStartFallsThroughToTheNextLevel(): void
    {
        $clock = $this->clock(tenantWeekStart: WeekStart::Sunday);

        self::assertSame(WeekStart::Sunday, $clock->weekStart($this->user(null)->setPreferences([
            'week_start' => 'friday',
        ])));
        self::assertSame(WeekStart::Sunday, $clock->weekStart($this->user(null)->setPreferences([
            'week_start' => 7,
        ])));
        self::assertSame(WeekStart::Monday, $this->clock(withTenant: false, appWeekStart: 'nope')->weekStart());
    }

    public function testTheSignedInUsersWeekStartIsUsedWhenNoneIsGiven(): void
    {
        $user = $this->user(null)->setPreferences([
            'week_start' => 'saturday',
        ]);
        $tokens = new TokenStorage();
        $tokens->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));

        $clock = new UserClock($tokens, new MockClock('2024-06-01 10:00:00 UTC'));

        self::assertSame(WeekStart::Saturday, $clock->weekStart());
    }

    private function user(?string $timezone): ClockTestUser
    {
        return new ClockTestUser()->setTimezone($timezone);
    }

    private function clock(?string $tenantTimezone = null, bool $withTenant = true, string $appDefault = 'America/New_York', ?WeekStart $tenantWeekStart = null, string $appWeekStart = 'monday'): UserClock
    {
        $context = null;
        $tenants = null;

        if ($withTenant) {
            $tenant = new Tenant('Acme')->setTimezone($tenantTimezone)->setWeekStart($tenantWeekStart);
            $context = new TenantContext(new EventDispatcher());
            $context->setTenant(new Ulid());
            $tenants = self::createStub(TenantRepository::class);
            $tenants->method('find')->willReturn($tenant);
        }

        return new UserClock(new TokenStorage(), new MockClock('2024-06-01 10:00:00 UTC'), $appDefault, $context, $tenants, $appWeekStart);
    }
}
