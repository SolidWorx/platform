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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures;

use SolidWorx\Platform\PlatformBundle\DatePicker\Form\DatePickerContext;
use SolidWorx\Platform\PlatformBundle\Localization\UserClock;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;

/**
 * The context of the date picker form types for a visitor in a given locale and timezone, at a
 * fixed instant, without a container.
 */
final class DatePickerContextFactory
{
    public static function create(
        string $locale = 'en_US',
        string $timezone = 'UTC',
        string $now = '2026-03-11 15:00:00 UTC',
        string $weekStart = 'monday',
        string $timeFormat = '24',
    ): DatePickerContext {
        $request = new Request();
        $request->setLocale($locale);
        $requestStack = new RequestStack();
        $requestStack->push($request);

        $clock = new UserClock(new TokenStorage(), new MockClock($now), $timezone, defaultWeekStart: $weekStart, defaultTimeFormat: $timeFormat);

        return new DatePickerContext($clock, $requestStack);
    }
}
