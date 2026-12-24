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
use SolidWorx\Platform\PlatformBundle\DatePicker\DateInputPattern;
use SolidWorx\Platform\PlatformBundle\DatePicker\Form\DateTransformer;
use Symfony\Component\Form\Exception\TransformationFailedException;

#[CoversClass(DateTransformer::class)]
#[CoversClass(DateInputPattern::class)]
final class DateTransformerTest extends TestCase
{
    public function testTextBecomesMidnightInTheUsersTimezone(): void
    {
        $date = $this->transformer('en_US', 'America/New_York')->reverseTransform('3/9/2026');

        $this->assertInstanceOf(DateTimeImmutable::class, $date);
        $this->assertSame('2026-03-09 00:00:00 America/New_York', $date->format('Y-m-d H:i:s e'));
        $this->assertSame('2026-03-09T04:00:00+00:00', $date->setTimezone(new DateTimeZone('UTC'))->format(DATE_ATOM));
    }

    public function testAStoredInstantIsShownOnTheDayItFallsOnForTheUser(): void
    {
        // 02:00 UTC on the 10th is the evening of the 9th in New York.
        $stored = CarbonImmutable::parse('2026-03-10 02:00:00 UTC');

        $this->assertSame('3/9/2026', $this->transformer('en_US', 'America/New_York')->transform($stored));
        $this->assertSame('10.3.2026', $this->transformer('de', 'Europe/Berlin')->transform($stored));
    }

    public function testADateColumnValueKeepsItsCalendarDate(): void
    {
        // A `date` column hydrates as midnight in PHP's default timezone, here UTC.
        $stored = new DateTimeImmutable('2026-03-10 00:00:00', new DateTimeZone('UTC'));

        $this->assertSame('3/10/2026', $this->transformer('en_US', 'America/New_York')->transform($stored));
        $this->assertSame('10.3.2026', $this->transformer('de', 'Asia/Tokyo')->transform($stored));
    }

    public function testItRoundTrips(): void
    {
        foreach ([
            'en_US' => 'America/New_York',
            'de' => 'Europe/Berlin',
            'ja' => 'Asia/Tokyo',
        ] as $locale => $timezone) {
            $transformer = $this->transformer($locale, $timezone);
            $date = new DateTimeImmutable('2026-11-07 00:00:00', new DateTimeZone($timezone));

            $this->assertEquals($date, $transformer->reverseTransform($transformer->transform($date)), $locale);
        }
    }

    public function testATypedDateWithoutAYearIsInTheReferenceYear(): void
    {
        $this->assertSame('2027-12-24', $this->transformer('de', 'UTC')->reverseTransform('24.12')?->format('Y-m-d'));
    }

    public function testEmptyTextIsNoDate(): void
    {
        $this->assertNull($this->transformer('en_US', 'UTC')->reverseTransform('  '));
        $this->assertNull($this->transformer('en_US', 'UTC')->reverseTransform(value: null));
        $this->assertSame('', $this->transformer('en_US', 'UTC')->transform(value: null));
    }

    public function testTextThatIsNotADateFails(): void
    {
        $this->expectException(TransformationFailedException::class);

        $this->transformer('en_US', 'UTC')->reverseTransform('13/45/2026');
    }

    private function transformer(string $locale, string $timezone): DateTransformer
    {
        return new DateTransformer(DateInputPattern::forLocale($locale), new DateTimeZone($timezone), 2027);
    }
}
