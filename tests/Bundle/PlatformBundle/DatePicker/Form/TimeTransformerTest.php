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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\DatePicker\Form;

use Carbon\CarbonImmutable;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\PlatformBundle\DatePicker\Form\TimeTransformer;
use SolidWorx\Platform\PlatformBundle\DatePicker\TimeInputPattern;
use SolidWorx\Platform\PlatformBundle\Preferences\TimeFormat;
use Symfony\Component\Form\Exception\TransformationFailedException;

#[CoversClass(TimeTransformer::class)]
#[CoversClass(TimeInputPattern::class)]
final class TimeTransformerTest extends TestCase
{
    public function testWithoutAReferenceDateTheTimeStandsOnItsOwn(): void
    {
        $transformer = $this->transformer('en_US', TimeFormat::Hours12, 'Africa/Johannesburg');
        $time = $transformer->reverseTransform('9:15 PM');

        $this->assertSame('1970-01-01T21:15:00+00:00', $time?->format(DATE_ATOM));
        $this->assertSame('9:15 PM', $transformer->transform($time));
    }

    public function testATimeColumnValueKeepsItsWallClockTime(): void
    {
        // A `time` column hydrates in PHP's default timezone, which need not be UTC.
        $stored = new DateTimeImmutable('1970-01-01 21:15:00', new DateTimeZone('Europe/Berlin'));

        $this->assertSame('21:15', $this->transformer('de', TimeFormat::Hours24, 'Africa/Johannesburg')->transform($stored));
    }

    public function testWithAReferenceDateTheTimeIsAnInstant(): void
    {
        $transformer = $this->transformer('de', TimeFormat::Hours24, 'Africa/Johannesburg', CarbonImmutable::parse('2026-03-09'));
        $time = $transformer->reverseTransform('09:00');

        $this->assertSame('2026-03-09T07:00:00+00:00', $time?->format(DATE_ATOM));
        $this->assertSame('09:00', $transformer->transform($time));
    }

    public function testTheReferenceDateUsesTheOffsetOfThatDay(): void
    {
        $before = $this->transformer('en_US', TimeFormat::Hours12, 'America/New_York', CarbonImmutable::parse('2026-03-07 12:00 UTC'));
        $after = $this->transformer('en_US', TimeFormat::Hours12, 'America/New_York', CarbonImmutable::parse('2026-03-09 12:00 UTC'));

        $this->assertSame('2026-03-07T14:00:00+00:00', $before->reverseTransform('9 am')?->format(DATE_ATOM));
        $this->assertSame('2026-03-09T13:00:00+00:00', $after->reverseTransform('9 am')?->format(DATE_ATOM));
    }

    public function testItRoundTripsOnBothClocks(): void
    {
        foreach ([
            'en_US' => TimeFormat::Hours12,
            'de' => TimeFormat::Hours24,
        ] as $locale => $format) {
            $transformer = $this->transformer($locale, $format, 'Europe/London', CarbonImmutable::parse('2026-03-29'));
            $instant = CarbonImmutable::parse('2026-03-29 16:45:00 UTC');

            $this->assertEquals($instant, $transformer->reverseTransform($transformer->transform($instant)), $locale);
        }
    }

    public function testTextThatIsNotATimeFails(): void
    {
        $this->expectException(TransformationFailedException::class);

        $this->transformer('de', TimeFormat::Hours24, 'UTC')->reverseTransform('25:99');
    }

    private function transformer(string $locale, TimeFormat $format, string $timezone, ?DateTimeImmutable $referenceDate = null): TimeTransformer
    {
        return new TimeTransformer(TimeInputPattern::forLocale($locale, $format), new DateTimeZone('UTC'), new DateTimeZone($timezone), $referenceDate);
    }
}
