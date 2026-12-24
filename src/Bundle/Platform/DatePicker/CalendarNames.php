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

namespace SolidWorx\Platform\PlatformBundle\DatePicker;

use IntlDateFormatter;
use IntlDatePatternGenerator;
use SolidWorx\Platform\PlatformBundle\Preferences\WeekStart;
use function datefmt_format;
use function gmmktime;

/**
 * The words a calendar popup shows in one locale: month and weekday names, and the patterns of its
 * heading ("March 2026") and of a day's spoken label ("Monday, March 9, 2026"). Worked out on the
 * server with ICU, so the `date-picker` Stimulus controller needs no locale data of its own.
 */
final readonly class CalendarNames
{
    public function __construct(
        private string $locale,
    ) {
    }

    /**
     * The twelve month names as they stand alone, January first: the calendar heading's.
     *
     * @return list<string>
     */
    public function months(): array
    {
        return $this->monthsIn('LLLL');
    }

    /**
     * The twelve month names as they appear inside a date, January first (`9 марта`, not `9 март`).
     *
     * @return list<string>
     */
    public function monthsInDates(): array
    {
        return $this->monthsIn('MMMM');
    }

    /**
     * The seven weekdays in the order the calendar shows them, starting on $weekStart.
     *
     * @return list<array{iso: int, short: string, long: string}>
     */
    public function weekdays(WeekStart $weekStart): array
    {
        $short = $this->formatter('cccccc');
        $long = $this->formatter('EEEE');
        $weekdays = [];

        for ($offset = 0; $offset < 7; ++$offset) {
            $iso = ($weekStart->isoDay() - 1 + $offset) % 7 + 1;
            // 5 January 2026 is a Monday, so ISO day N is N - 1 days later.
            $timestamp = (int) gmmktime(12, 0, 0, 1, 4 + $iso, 2026);

            $weekdays[] = [
                'iso' => $iso,
                'short' => (string) datefmt_format($short, $timestamp),
                'long' => (string) datefmt_format($long, $timestamp),
            ];
        }

        return $weekdays;
    }

    /**
     * The ICU pattern of the calendar heading, such as `MMMM y` or `LLLL y 'г'.`.
     */
    public function monthYearPattern(): string
    {
        return $this->bestPattern('yMMMM', 'MMMM y');
    }

    /**
     * The ICU pattern a day is read out with, such as `EEEE, MMMM d, y`.
     */
    public function dayLabelPattern(): string
    {
        return $this->bestPattern('yMMMMEEEEd', 'EEEE, d MMMM y');
    }

    /**
     * @return list<string>
     */
    private function monthsIn(string $pattern): array
    {
        $formatter = $this->formatter($pattern);
        $months = [];

        for ($month = 1; $month <= 12; ++$month) {
            $months[] = (string) datefmt_format($formatter, (int) gmmktime(12, 0, 0, $month, 15, 2026));
        }

        return $months;
    }

    private function formatter(string $pattern): IntlDateFormatter
    {
        return new IntlDateFormatter($this->locale, IntlDateFormatter::NONE, IntlDateFormatter::NONE, 'UTC', IntlDateFormatter::GREGORIAN, $pattern);
    }

    private function bestPattern(string $skeleton, string $fallback): string
    {
        $pattern = new IntlDatePatternGenerator($this->locale)->getBestPattern($skeleton);

        return LocalDigits::normalise($pattern === false ? $fallback : $pattern);
    }
}
