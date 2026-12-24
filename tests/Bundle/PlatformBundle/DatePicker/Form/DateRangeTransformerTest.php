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
use DateTimeZone;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\PlatformBundle\DatePicker\DateRange;
use SolidWorx\Platform\PlatformBundle\DatePicker\Form\DateRangeTransformer;
use Symfony\Component\Form\Exception\TransformationFailedException;

#[CoversClass(DateRangeTransformer::class)]
#[CoversClass(DateRange::class)]
final class DateRangeTransformerTest extends TestCase
{
    public function testItRoundTrips(): void
    {
        $timezone = new DateTimeZone('Europe/London');
        $transformer = new DateRangeTransformer($timezone);
        $range = DateRange::fromDates('2026-03-23', '2026-03-29', $timezone);

        $fields = $transformer->transform($range);

        $this->assertSame('2026-03-23', $fields['start']?->format('Y-m-d'));
        $this->assertSame('2026-03-29', $fields['end']?->format('Y-m-d'));

        $back = $transformer->reverseTransform($fields);

        $this->assertInstanceOf(DateRange::class, $back);
        $this->assertTrue($range->equals($back));
    }

    public function testBothEndsEmptyIsNoRange(): void
    {
        $transformer = new DateRangeTransformer(new DateTimeZone('UTC'));

        $this->assertNull($transformer->reverseTransform([
            'start' => null,
            'end' => null,
        ]));
        $this->assertSame([
            'start' => null,
            'end' => null,
        ], $transformer->transform(value: null));
    }

    public function testOneEndAloneFails(): void
    {
        $this->expectException(TransformationFailedException::class);

        new DateRangeTransformer(new DateTimeZone('UTC'))->reverseTransform([
            'start' => CarbonImmutable::parse('2026-03-01'),
            'end' => null,
        ]);
    }

    public function testAnEndBeforeTheStartFails(): void
    {
        $this->expectException(TransformationFailedException::class);

        new DateRangeTransformer(new DateTimeZone('UTC'))->reverseTransform([
            'start' => CarbonImmutable::parse('2026-03-10'),
            'end' => CarbonImmutable::parse('2026-03-01'),
        ]);
    }
}
