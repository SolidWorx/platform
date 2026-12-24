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

use DateTimeImmutable;
use Override;
use SolidWorx\Platform\PlatformBundle\Preferences\WeekStart;
use SolidWorx\Platform\PlatformBundle\SolidWorxPlatformBundle;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;
use function sprintf;

/**
 * The ranges the platform offers in the range picker. Each one is worked out from the user's own
 * "now", in their timezone, and weeks start on their week start day.
 */
enum DateRangePreset: string implements DateRangePresetInterface
{
    case Today = 'today';
    case Yesterday = 'yesterday';
    case ThisWeek = 'this_week';
    case LastWeek = 'last_week';
    case Last7Days = 'last_7_days';
    case ThisMonth = 'this_month';
    case LastMonth = 'last_month';
    case Last30Days = 'last_30_days';
    case ThisYear = 'this_year';

    #[Override]
    public function getKey(): string
    {
        return $this->value;
    }

    #[Override]
    public function getLabel(): TranslatableInterface
    {
        return new TranslatableMessage($this === self::Today ? 'date_picker.today' : 'date_picker.preset.' . $this->value, domain: SolidWorxPlatformBundle::TRANSLATION_DOMAIN);
    }

    #[Override]
    public function resolve(DateTimeImmutable $now, WeekStart $weekStart): DateRange
    {
        $today = $now->setTime(0, 0);
        $weekBegins = $today->modify(sprintf('-%d days', ((int) $today->format('N') - $weekStart->isoDay() + 7) % 7));
        $monthBegins = $today->modify('first day of this month');

        return match ($this) {
            self::Today => new DateRange($today, $today),
            self::Yesterday => new DateRange($today->modify('-1 day'), $today->modify('-1 day')),
            self::ThisWeek => new DateRange($weekBegins, $weekBegins->modify('+6 days')),
            self::LastWeek => new DateRange($weekBegins->modify('-7 days'), $weekBegins->modify('-1 day')),
            self::Last7Days => new DateRange($today->modify('-6 days'), $today),
            self::ThisMonth => new DateRange($monthBegins, $today->modify('last day of this month')),
            self::LastMonth => new DateRange($monthBegins->modify('-1 month'), $monthBegins->modify('-1 day')),
            self::Last30Days => new DateRange($today->modify('-29 days'), $today),
            self::ThisYear => new DateRange($today->setDate((int) $today->format('Y'), 1, 1), $today->setDate((int) $today->format('Y'), 12, 31)),
        };
    }

    /**
     * The presets the range picker offers unless told otherwise.
     *
     * @return list<self>
     */
    public static function defaults(): array
    {
        return [self::Today, self::Yesterday, self::ThisWeek, self::LastWeek, self::ThisMonth, self::LastMonth, self::Last30Days, self::ThisYear];
    }
}
