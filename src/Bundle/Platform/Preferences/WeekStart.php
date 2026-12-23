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

namespace SolidWorx\Platform\PlatformBundle\Preferences;

use Carbon\CarbonInterface;

/**
 * The day a week starts on for a user: Monday, Sunday or Saturday.
 *
 * Read it through {@see \SolidWorx\Platform\PlatformBundle\Localization\UserClock::weekStart()},
 * which applies the user, tenant and application fallback.
 */
enum WeekStart: string
{
    case Monday = 'monday';
    case Sunday = 'sunday';
    case Saturday = 'saturday';

    /**
     * The ISO-8601 day number: 1 for Monday up to 7 for Sunday.
     */
    public function isoDay(): int
    {
        return match ($this) {
            self::Monday => 1,
            self::Saturday => 6,
            self::Sunday => 7,
        };
    }

    /**
     * The matching Carbon day constant (`CarbonInterface::MONDAY`, `SUNDAY` or `SATURDAY`), as
     * accepted by Carbon's `startOfWeek()`.
     *
     * @return CarbonInterface::MONDAY|CarbonInterface::SUNDAY|CarbonInterface::SATURDAY
     */
    public function carbonDay(): int
    {
        return match ($this) {
            self::Monday => CarbonInterface::MONDAY,
            self::Sunday => CarbonInterface::SUNDAY,
            self::Saturday => CarbonInterface::SATURDAY,
        };
    }
}
