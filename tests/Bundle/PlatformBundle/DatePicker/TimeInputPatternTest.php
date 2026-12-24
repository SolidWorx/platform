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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\PlatformBundle\DatePicker\LocalDigits;
use SolidWorx\Platform\PlatformBundle\DatePicker\TimeInputPattern;
use SolidWorx\Platform\PlatformBundle\Preferences\TimeFormat;

#[CoversClass(TimeInputPattern::class)]
#[CoversClass(LocalDigits::class)]
final class TimeInputPatternTest extends TestCase
{
    public function testTheClockFollowsTheTimeFormatPreference(): void
    {
        $english = TimeInputPattern::forLocale('en_US', TimeFormat::Hours12);
        $german = TimeInputPattern::forLocale('de', TimeFormat::Hours24);

        $this->assertTrue($english->isTwelveHour());
        $this->assertSame('h:mm a', $english->pattern);
        $this->assertSame(['AM', 'PM'], [$english->am, $english->pm]);
        $this->assertFalse($german->isTwelveHour());
        $this->assertSame('HH:mm', $german->pattern);
    }

    public function testATimeIsShownOnTheUsersClock(): void
    {
        $english = TimeInputPattern::forLocale('en_US', TimeFormat::Hours12);
        $german = TimeInputPattern::forLocale('de', TimeFormat::Hours24);

        $this->assertSame('3:30 PM', $english->format(15, 30));
        $this->assertSame('12:05 AM', $english->format(0, 5));
        $this->assertSame('12:00 PM', $english->format(12, 0));
        $this->assertSame('15:30', $german->format(15, 30));
        $this->assertSame('00:05', $german->format(0, 5));
    }

    /**
     * @return iterable<string, array{string, TimeFormat, string, array{int, int}|null}>
     */
    public static function typedTimes(): iterable
    {
        yield 'en 12h' => ['en_US', TimeFormat::Hours12, '3:30 PM', [15, 30]];
        yield 'en lower case, no space' => ['en_US', TimeFormat::Hours12, '3:30pm', [15, 30]];
        yield 'en hour and marker' => ['en_US', TimeFormat::Hours12, '3 pm', [15, 0]];
        yield 'en single letter' => ['en_US', TimeFormat::Hours12, '3p', [15, 0]];
        yield 'en midnight' => ['en_US', TimeFormat::Hours12, '12:15 am', [0, 15]];
        yield 'en noon' => ['en_US', TimeFormat::Hours12, '12 PM', [12, 0]];
        yield 'en 24h text on a 12h clock' => ['en_US', TimeFormat::Hours12, '15:30', [15, 30]];
        yield 'de 24h' => ['de', TimeFormat::Hours24, '15:30', [15, 30]];
        yield 'de dot' => ['de', TimeFormat::Hours24, '15.30', [15, 30]];
        yield 'de digits only' => ['de', TimeFormat::Hours24, '1530', [15, 30]];
        yield 'de hour only' => ['de', TimeFormat::Hours24, '9', [9, 0]];
        yield 'ja marker' => ['ja', TimeFormat::Hours12, '午後3:30', [15, 30]];
        yield 'es dotted marker' => ['es', TimeFormat::Hours12, '3:30 p. m.', [15, 30]];
        yield 'no such minute' => ['de', TimeFormat::Hours24, '15:60', null];
        yield 'no such hour' => ['de', TimeFormat::Hours24, '25:00', null];
        yield 'pm after 12' => ['en_US', TimeFormat::Hours12, '13 pm', null];
        yield 'not a time' => ['en_US', TimeFormat::Hours12, 'noon', null];
    }

    /**
     * @param array{int, int}|null $expected
     */
    #[DataProvider('typedTimes')]
    public function testTypedTextIsReadAsATimeOfDay(string $locale, TimeFormat $format, string $text, ?array $expected): void
    {
        $this->assertSame($expected, TimeInputPattern::forLocale($locale, $format)->parse($text));
    }

    public function testFormattedTextReadsBackAsTheSameTime(): void
    {
        foreach (['en_US', 'de', 'ja', 'ko', 'ar', 'hi', 'es'] as $locale) {
            foreach (TimeFormat::cases() as $format) {
                $pattern = TimeInputPattern::forLocale($locale, $format);

                foreach ([[0, 0], [9, 5], [12, 0], [23, 59]] as [$hour, $minute]) {
                    $this->assertSame([$hour, $minute], $pattern->parse($pattern->format($hour, $minute)), $locale . ' ' . $format->value . ' ' . $pattern->format($hour, $minute));
                }
            }
        }
    }
}
