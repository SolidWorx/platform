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

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\PlatformBundle\DatePicker\CalendarNames;
use SolidWorx\Platform\PlatformBundle\DatePicker\LocalDigits;
use SolidWorx\Platform\PlatformBundle\Preferences\WeekStart;

#[CoversClass(CalendarNames::class)]
#[CoversClass(LocalDigits::class)]
final class CalendarNamesTest extends TestCase
{
    public function testTheWeekStartsOnTheUsersDay(): void
    {
        $names = new CalendarNames('en_US');

        $this->assertSame([1, 2, 3, 4, 5, 6, 7], array_column($names->weekdays(WeekStart::Monday), 'iso'));
        $this->assertSame([7, 1, 2, 3, 4, 5, 6], array_column($names->weekdays(WeekStart::Sunday), 'iso'));
        $this->assertSame([6, 7, 1, 2, 3, 4, 5], array_column($names->weekdays(WeekStart::Saturday), 'iso'));
        $this->assertSame(['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'], array_column($names->weekdays(WeekStart::Sunday), 'short'));
        $this->assertSame('Monday', $names->weekdays(WeekStart::Monday)[0]['long']);
    }

    public function testNamesAreInTheLocale(): void
    {
        $german = new CalendarNames('de');

        $this->assertSame('März', $german->months()[2]);
        $this->assertSame('Montag', $german->weekdays(WeekStart::Monday)[0]['long']);
        $this->assertSame('Sonntag', $german->weekdays(WeekStart::Sunday)[0]['long']);
        $this->assertCount(12, $german->months());
    }

    public function testMonthNamesInsideADateCanDifferFromTheHeadings(): void
    {
        $russian = new CalendarNames('ru');

        $this->assertSame('март', $russian->months()[2]);
        $this->assertSame('марта', $russian->monthsInDates()[2]);
    }

    public function testThePatternsOfTheHeadingAndOfASpokenDay(): void
    {
        $this->assertSame('MMMM y', new CalendarNames('en_US')->monthYearPattern());
        $this->assertSame('EEEE, MMMM d, y', new CalendarNames('en_US')->dayLabelPattern());
        $this->assertSame('EEEE, d. MMMM y', new CalendarNames('de')->dayLabelPattern());
    }
}
