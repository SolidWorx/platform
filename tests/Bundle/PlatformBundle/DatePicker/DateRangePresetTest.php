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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\DatePicker;

use Carbon\CarbonImmutable;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\PlatformBundle\DatePicker\CustomDateRangePreset;
use SolidWorx\Platform\PlatformBundle\DatePicker\DateRange;
use SolidWorx\Platform\PlatformBundle\DatePicker\DateRangePreset;
use SolidWorx\Platform\PlatformBundle\Preferences\WeekStart;
use Symfony\Component\Translation\TranslatableMessage;

#[CoversClass(DateRangePreset::class)]
#[CoversClass(CustomDateRangePreset::class)]
#[CoversClass(DateRange::class)]
final class DateRangePresetTest extends TestCase
{
    /**
     * @return iterable<string, array{DateRangePreset, string, string, string}>
     */
    public static function presets(): iterable
    {
        // Wednesday 11 March 2026 in Johannesburg.
        yield 'today' => [DateRangePreset::Today, 'monday', '2026-03-11', '2026-03-11'];
        yield 'yesterday' => [DateRangePreset::Yesterday, 'monday', '2026-03-10', '2026-03-10'];
        yield 'this week from Monday' => [DateRangePreset::ThisWeek, 'monday', '2026-03-09', '2026-03-15'];
        yield 'this week from Sunday' => [DateRangePreset::ThisWeek, 'sunday', '2026-03-08', '2026-03-14'];
        yield 'this week from Saturday' => [DateRangePreset::ThisWeek, 'saturday', '2026-03-07', '2026-03-13'];
        yield 'last week from Monday' => [DateRangePreset::LastWeek, 'monday', '2026-03-02', '2026-03-08'];
        yield 'last week from Sunday' => [DateRangePreset::LastWeek, 'sunday', '2026-03-01', '2026-03-07'];
        yield 'last 7 days' => [DateRangePreset::Last7Days, 'monday', '2026-03-05', '2026-03-11'];
        yield 'this month' => [DateRangePreset::ThisMonth, 'monday', '2026-03-01', '2026-03-31'];
        yield 'last month' => [DateRangePreset::LastMonth, 'monday', '2026-02-01', '2026-02-28'];
        yield 'last 30 days' => [DateRangePreset::Last30Days, 'monday', '2026-02-10', '2026-03-11'];
        yield 'this year' => [DateRangePreset::ThisYear, 'monday', '2026-01-01', '2026-12-31'];
    }

    #[DataProvider('presets')]
    public function testEachPresetResolvesFromTheUsersNow(DateRangePreset $preset, string $weekStart, string $start, string $end): void
    {
        $now = new DateTimeImmutable('2026-03-11 14:30:00', new DateTimeZone('Africa/Johannesburg'));
        $range = $preset->resolve($now, WeekStart::from($weekStart));

        $this->assertSame($start, $range->start->format('Y-m-d'));
        $this->assertSame($end, $range->end->format('Y-m-d'));
        $this->assertSame('Africa/Johannesburg', $range->getTimezone()->getName());
    }

    public function testThisWeekOnTheWeekStartDayItselfStartsThatDay(): void
    {
        $sunday = new DateTimeImmutable('2026-03-08 09:00:00', new DateTimeZone('UTC'));

        $this->assertSame('2026-03-08', DateRangePreset::ThisWeek->resolve($sunday, WeekStart::Sunday)->start->format('Y-m-d'));
        $this->assertSame('2026-03-02', DateRangePreset::ThisWeek->resolve($sunday, WeekStart::Monday)->start->format('Y-m-d'));
    }

    public function testTodayIsTheUsersDayNotTheServers(): void
    {
        // 03:00 UTC on the 11th is still the evening of the 10th in New York.
        $now = CarbonImmutable::parse('2026-03-11 03:00:00 UTC')->setTimezone(new DateTimeZone('America/New_York'));

        $this->assertSame('2026-03-10', DateRangePreset::Today->resolve($now, WeekStart::Monday)->start->format('Y-m-d'));
    }

    public function testAWeekWithTheClocksGoingForwardInNewYork(): void
    {
        // Clocks go forward at 02:00 on Sunday 8 March 2026, from EST (UTC-5) to EDT (UTC-4).
        $now = new DateTimeImmutable('2026-03-11 12:00:00', new DateTimeZone('America/New_York'));
        $range = DateRangePreset::ThisWeek->resolve($now, WeekStart::Sunday);

        $this->assertSame('2026-03-08T05:00:00+00:00', $range->startsAt()->format(DATE_ATOM));
        $this->assertSame('2026-03-15T04:00:00+00:00', $range->endsBefore()->format(DATE_ATOM));
        $this->assertSame(7, $range->days());
        $this->assertSame(167 * 3600, $range->endsBefore()->getTimestamp() - $range->startsAt()->getTimestamp());
    }

    public function testTheShortDayInNewYorkIsStillAWholeDay(): void
    {
        $now = new DateTimeImmutable('2026-03-09 08:00:00', new DateTimeZone('America/New_York'));
        $range = DateRangePreset::Yesterday->resolve($now, WeekStart::Monday);

        $this->assertSame('2026-03-08', $range->start->format('Y-m-d'));
        $this->assertSame('2026-03-08T05:00:00+00:00', $range->startsAt()->format(DATE_ATOM));
        $this->assertSame('2026-03-09T04:00:00+00:00', $range->endsBefore()->format(DATE_ATOM));
        $this->assertSame(1, $range->days());
        $this->assertTrue($range->contains(CarbonImmutable::parse('2026-03-09 03:59:59 UTC')));
        $this->assertFalse($range->contains(CarbonImmutable::parse('2026-03-09 04:00:00 UTC')));
    }

    public function testLastSevenDaysAcrossTheChangeInNewYork(): void
    {
        $now = new DateTimeImmutable('2026-03-10 18:00:00', new DateTimeZone('America/New_York'));
        $range = DateRangePreset::Last7Days->resolve($now, WeekStart::Monday);

        $this->assertSame('2026-03-04', $range->start->format('Y-m-d'));
        $this->assertSame('2026-03-04T05:00:00+00:00', $range->startsAt()->format(DATE_ATOM));
        $this->assertSame('2026-03-11T04:00:00+00:00', $range->endsBefore()->format(DATE_ATOM));
        $this->assertSame(7, $range->days());
    }

    public function testAWeekWithTheClocksGoingForwardInLondon(): void
    {
        // Clocks go forward at 01:00 GMT on Sunday 29 March 2026, from GMT to BST (UTC+1).
        $now = new DateTimeImmutable('2026-03-31 10:00:00', new DateTimeZone('Europe/London'));
        $lastWeek = DateRangePreset::LastWeek->resolve($now, WeekStart::Monday);

        $this->assertSame('2026-03-23', $lastWeek->start->format('Y-m-d'));
        $this->assertSame('2026-03-29', $lastWeek->end->format('Y-m-d'));
        $this->assertSame('2026-03-23T00:00:00+00:00', $lastWeek->startsAt()->format(DATE_ATOM));
        $this->assertSame('2026-03-29T23:00:00+00:00', $lastWeek->endsBefore()->format(DATE_ATOM));
        $this->assertSame(7, $lastWeek->days());

        $thisMonth = DateRangePreset::ThisMonth->resolve($now, WeekStart::Monday);

        $this->assertSame('2026-03-01T00:00:00+00:00', $thisMonth->startsAt()->format(DATE_ATOM));
        $this->assertSame('2026-03-31T23:00:00+00:00', $thisMonth->endsBefore()->format(DATE_ATOM));
        $this->assertSame(31, $thisMonth->days());
    }

    public function testTheDefaultsAndTheirLabels(): void
    {
        $this->assertNotContains(DateRangePreset::Last7Days, DateRangePreset::defaults());
        $this->assertSame('date_picker.today', self::message(DateRangePreset::Today->getLabel())->getMessage());
        $this->assertSame('date_picker.preset.this_week', self::message(DateRangePreset::ThisWeek->getLabel())->getMessage());
        $this->assertSame('this_week', DateRangePreset::ThisWeek->getKey());
    }

    public function testACustomPresetResolvesWithItsOwnRule(): void
    {
        $preset = new CustomDateRangePreset(
            'next_7_days',
            new TranslatableMessage('next_7_days'),
            static fn (DateTimeImmutable $now, WeekStart $weekStart): DateRange => new DateRange($now, $now->modify('+6 days')),
        );

        $range = $preset->resolve(new DateTimeImmutable('2026-03-11 10:00:00', new DateTimeZone('Europe/London')), WeekStart::Monday);

        $this->assertSame('next_7_days', $preset->getKey());
        $this->assertSame(['2026-03-11', '2026-03-17'], [$range->start->format('Y-m-d'), $range->end->format('Y-m-d')]);
    }

    private static function message(mixed $label): TranslatableMessage
    {
        self::assertInstanceOf(TranslatableMessage::class, $label);

        return $label;
    }
}
