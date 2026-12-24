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

use Carbon\CarbonImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\PlatformBundle\DatePicker\DateInputPattern;
use SolidWorx\Platform\PlatformBundle\DatePicker\LocalDigits;

#[CoversClass(DateInputPattern::class)]
#[CoversClass(LocalDigits::class)]
final class DateInputPatternTest extends TestCase
{
    public function testTheLocaleDecidesTheFieldOrder(): void
    {
        $this->assertSame('M/d/y', DateInputPattern::forLocale('en_US')->pattern);
        $this->assertSame(['M', 'd', 'y'], DateInputPattern::forLocale('en_US')->order());
        $this->assertSame('d.M.y', DateInputPattern::forLocale('de')->pattern);
        $this->assertSame(['d', 'M', 'y'], DateInputPattern::forLocale('de')->order());
        $this->assertSame(['y', 'M', 'd'], DateInputPattern::forLocale('ja')->order());
    }

    public function testADateIsShownInTheLocalesPattern(): void
    {
        $date = CarbonImmutable::parse('2026-03-09');

        $this->assertSame('3/9/2026', DateInputPattern::forLocale('en_US')->format($date));
        $this->assertSame('9.3.2026', DateInputPattern::forLocale('de')->format($date));
        $this->assertSame('09.03.2026', DateInputPattern::forLocale('ru')->format($date));
        $this->assertSame('09/03/26', DateInputPattern::fromPattern('dd/MM/yy')->format($date));
    }

    /**
     * @return iterable<string, array{string, string, array{int, int, int}|null}>
     */
    public static function typedDates(): iterable
    {
        yield 'en: month first' => ['en_US', '3/9/2026', [2026, 3, 9]];
        yield 'de: day first' => ['de', '3.9.2026', [2026, 9, 3]];
        yield 'de: padded' => ['de', '09.03.2026', [2026, 3, 9]];
        yield 'en: any separator' => ['en_US', '3-9-2026', [2026, 3, 9]];
        yield 'de: any separator' => ['de', '9 3 2026', [2026, 3, 9]];
        yield 'en: two digit year' => ['en_US', '3/9/26', [2026, 3, 9]];
        yield 'en: no year' => ['en_US', '12/24', [2025, 12, 24]];
        yield 'de: no year' => ['de', '24.12.', [2025, 12, 24]];
        yield 'en: eight digits' => ['en_US', '03092026', [2026, 3, 9]];
        yield 'de: eight digits' => ['de', '09032026', [2026, 3, 9]];
        yield 'de: six digits' => ['de', '090326', [2026, 3, 9]];
        yield 'iso in any locale' => ['de', '2026-03-09', [2026, 3, 9]];
        yield 'arabic-indic digits' => ['ar', '٩/٣/٢٠٢٦', [2026, 3, 9]];
        yield 'en: no such day' => ['en_US', '2/30/2026', null];
        yield 'de: no such month' => ['de', '1.13.2026', null];
        yield 'not a date' => ['en_US', 'tomorrow', null];
        yield 'too many fields' => ['en_US', '1/2/3/4', null];
    }

    /**
     * @param array{int, int, int}|null $expected
     */
    #[DataProvider('typedDates')]
    public function testTypedTextIsReadInTheLocalesOrder(string $locale, string $text, ?array $expected): void
    {
        $this->assertSame($expected, DateInputPattern::forLocale($locale)->parse($text, 2025));
    }

    public function testFormattedTextReadsBackAsTheSameDate(): void
    {
        foreach (['en_US', 'de', 'ru', 'ja', 'ar', 'fr', 'zh'] as $locale) {
            $pattern = DateInputPattern::forLocale($locale);

            $this->assertSame([2026, 11, 7], $pattern->parse($pattern->formatParts(2026, 11, 7), 2000), $locale);
        }
    }

    public function testAPatternNeedsEveryField(): void
    {
        $this->expectException(InvalidArgumentException::class);

        DateInputPattern::fromPattern('MM/y');
    }
}
