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

namespace SolidWorx\Platform\PlatformBundle\DatePicker\Form;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use SolidWorx\Platform\PlatformBundle\DatePicker\CalendarNames;
use SolidWorx\Platform\PlatformBundle\DatePicker\DateInputPattern;
use SolidWorx\Platform\PlatformBundle\DatePicker\TimeInputPattern;
use SolidWorx\Platform\PlatformBundle\Localization\UserClock;
use SolidWorx\Platform\PlatformBundle\Preferences\WeekStart;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints\GreaterThanOrEqual;
use Symfony\Component\Validator\Constraints\LessThanOrEqual;
use function is_string;

/**
 * What the date, time and range picker types share: the request's locale and the signed-in user's
 * timezone, week start and clock, and the Stimulus values of the calendar popup.
 *
 * @internal
 */
final readonly class DatePickerContext
{
    public function __construct(
        private UserClock $clock,
        private RequestStack $requestStack,
        #[Autowire(param: 'kernel.default_locale')]
        private string $defaultLocale = 'en',
    ) {
    }

    public function locale(): string
    {
        return $this->requestStack->getMainRequest()?->getLocale() ?? $this->defaultLocale;
    }

    public function timezone(): DateTimeZone
    {
        return $this->clock->timezone();
    }

    public function weekStart(): WeekStart
    {
        return $this->clock->weekStart();
    }

    /**
     * The current instant in the user's timezone.
     */
    public function now(): DateTimeImmutable
    {
        return $this->clock->now();
    }

    public function dateInputPattern(): DateInputPattern
    {
        return DateInputPattern::forLocale($this->locale());
    }

    public function timeInputPattern(): TimeInputPattern
    {
        return TimeInputPattern::forLocale($this->locale(), $this->clock->timeFormat());
    }

    /**
     * The transformer between a calendar day and the text typed for it.
     */
    public function dateTransformer(): DateTransformer
    {
        return new DateTransformer($this->dateInputPattern(), $this->timezone(), (int) $this->now()->format('Y'));
    }

    /**
     * The 31st of December this year in the locale's pattern: a placeholder that shows the field order.
     */
    public function dateExample(): string
    {
        return $this->dateInputPattern()->formatParts((int) $this->now()->format('Y'), 12, 31);
    }

    /**
     * Server-side checks for the `min` and `max` options.
     *
     * @return list<Constraint>
     */
    public function dayConstraints(mixed $min, mixed $max): array
    {
        $constraints = [];

        if (($day = $this->day($min)) instanceof DateTimeImmutable) {
            $constraints[] = new GreaterThanOrEqual($day);
        }

        if (($day = $this->day($max)) instanceof DateTimeImmutable) {
            $constraints[] = new LessThanOrEqual($day);
        }

        return $constraints;
    }

    /**
     * The Stimulus values of a calendar popup, given the `min` and `max` options.
     *
     * @return array<string, mixed>
     */
    public function calendarValues(mixed $min, mixed $max): array
    {
        $names = new CalendarNames($this->locale());
        $weekStart = $this->weekStart();
        $now = $this->now();

        return [
            'datePattern' => $this->dateInputPattern()->pattern,
            'monthYearPattern' => $names->monthYearPattern(),
            'dayLabelPattern' => $names->dayLabelPattern(),
            'months' => $names->months(),
            'monthsInDates' => $names->monthsInDates(),
            'weekdays' => $names->weekdays($weekStart),
            'weekStart' => $weekStart->isoDay(),
            'today' => $now->format('Y-m-d'),
            'referenceYear' => (int) $now->format('Y'),
            'min' => self::ymd($this->day($min)),
            'max' => self::ymd($this->day($max)),
        ];
    }

    /**
     * A `min` or `max` option as midnight of its calendar day in the user's timezone: an instant is
     * taken on the day it falls on there, a string (`2026-03-01`, `today`, `-1 year`) is read from
     * the user's "now".
     */
    public function day(mixed $date): ?DateTimeImmutable
    {
        if ($date instanceof DateTimeInterface) {
            return DateTimeImmutable::createFromInterface($date)->setTimezone($this->timezone())->setTime(0, 0);
        }

        return is_string($date) ? $this->now()->modify($date)->setTime(0, 0) : null;
    }

    private static function ymd(?DateTimeInterface $date): string
    {
        return $date instanceof DateTimeInterface ? $date->format('Y-m-d') : '';
    }
}
