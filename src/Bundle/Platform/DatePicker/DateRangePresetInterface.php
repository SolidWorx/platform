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
use SolidWorx\Platform\PlatformBundle\Preferences\WeekStart;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * A named range offered next to the range picker's calendar, such as "This week". The platform ships
 * the common ones in {@see DateRangePreset}; build others with {@see CustomDateRangePreset}.
 */
interface DateRangePresetInterface
{
    /**
     * A stable name, such as `this_week`.
     */
    public function getKey(): string;

    public function getLabel(): TranslatableInterface;

    /**
     * @param DateTimeImmutable $now The current instant in the user's timezone; resolve in that timezone
     * @param WeekStart $weekStart The first day of the user's week
     */
    public function resolve(DateTimeImmutable $now, WeekStart $weekStart): DateRange;
}
