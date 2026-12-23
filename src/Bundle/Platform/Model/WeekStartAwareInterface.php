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

namespace SolidWorx\Platform\PlatformBundle\Model;

use SolidWorx\Platform\PlatformBundle\Preferences\WeekStart;

/**
 * Something that carries a default day for the week to start on, such as the tenant model.
 *
 * {@see \SolidWorx\Platform\PlatformBundle\Localization\UserClock::weekStart()} walks user, then
 * tenant, then application. `null` means "no preference, use the next level".
 */
interface WeekStartAwareInterface
{
    public function getWeekStart(): ?WeekStart;
}
