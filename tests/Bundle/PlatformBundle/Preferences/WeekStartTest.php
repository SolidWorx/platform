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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Preferences;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\PlatformBundle\Preferences\WeekStart;
use function array_column;

#[CoversClass(WeekStart::class)]
final class WeekStartTest extends TestCase
{
    #[DataProvider('days')]
    public function testItMapsToIsoAndCarbonDays(WeekStart $weekStart, string $value, int $isoDay, int $carbonDay): void
    {
        self::assertSame($value, $weekStart->value);
        self::assertSame($isoDay, $weekStart->isoDay());
        self::assertSame($carbonDay, $weekStart->carbonDay());
        // The ISO number is the one `format('N')` gives for the first day of that week.
        self::assertSame($isoDay, (int) CarbonImmutable::parse('2024-06-01')->startOfWeek($weekStart->carbonDay())->format('N'));
    }

    /**
     * @return iterable<string, array{WeekStart, string, int, int}>
     */
    public static function days(): iterable
    {
        yield 'monday' => [WeekStart::Monday, 'monday', 1, CarbonInterface::MONDAY];
        yield 'sunday' => [WeekStart::Sunday, 'sunday', 7, CarbonInterface::SUNDAY];
        yield 'saturday' => [WeekStart::Saturday, 'saturday', 6, CarbonInterface::SATURDAY];
    }

    public function testOnlyThreeDaysAreSupported(): void
    {
        self::assertSame(['monday', 'sunday', 'saturday'], array_column(WeekStart::cases(), 'value'));
    }
}
