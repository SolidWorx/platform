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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Doctrine\Type;

use const DATE_ATOM;
use Carbon\CarbonImmutable;
use DateTime;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use InvalidArgumentException;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\PlatformBundle\Doctrine\Type\UTCDateTimeType;
use function date_default_timezone_get;
use function date_default_timezone_set;

#[CoversClass(UTCDateTimeType::class)]
final class UTCDateTimeTypeTest extends TestCase
{
    private string $timezone;

    #[Override]
    protected function setUp(): void
    {
        $this->timezone = date_default_timezone_get();
        date_default_timezone_set('Pacific/Auckland');
    }

    #[Override]
    protected function tearDown(): void
    {
        date_default_timezone_set($this->timezone);
        UTCDateTimeType::setDateClass(DateTimeImmutable::class);
    }

    public function testWritesInUtc(): void
    {
        $local = new DateTimeImmutable('2026-12-25 03:00:00', new DateTimeZone('Pacific/Auckland'));

        self::assertSame('2026-12-24 14:00:00', new UTCDateTimeType()->convertToDatabaseValue($local, new SQLitePlatform()));
    }

    public function testReadsInUtcWhateverTheDefaultTimezone(): void
    {
        $read = new UTCDateTimeType()->convertToPHPValue('2026-12-24 14:00:00', new SQLitePlatform());

        self::assertInstanceOf(DateTimeImmutable::class, $read);
        self::assertSame(DateTimeImmutable::class, $read::class);
        self::assertSame('2026-12-24T14:00:00+00:00', $read->format(DATE_ATOM));
    }

    public function testHydratesTheConfiguredClass(): void
    {
        UTCDateTimeType::setDateClass(CarbonImmutable::class);

        $read = new UTCDateTimeType()->convertToPHPValue('2026-12-24 14:00:00', new SQLitePlatform());

        self::assertInstanceOf(CarbonImmutable::class, $read);
        self::assertSame('2026-12-24T14:00:00+00:00', $read->format(DATE_ATOM));
    }

    public function testNormalisesAStoredOffsetToUtc(): void
    {
        $read = new UTCDateTimeType()->convertToPHPValue('2026-12-25 03:00:00+1300', new PostgreSQLPlatform());

        self::assertInstanceOf(DateTimeImmutable::class, $read);
        self::assertSame('2026-12-24T14:00:00+00:00', $read->format(DATE_ATOM));
    }

    public function testConvertsADateObjectToTheConfiguredClassInUtc(): void
    {
        UTCDateTimeType::setDateClass(CarbonImmutable::class);

        $read = new UTCDateTimeType()->convertToPHPValue(new DateTime('2026-12-25 03:00:00', new DateTimeZone('Pacific/Auckland')), new SQLitePlatform());

        self::assertInstanceOf(CarbonImmutable::class, $read);
        self::assertSame('2026-12-24T14:00:00+00:00', $read->format(DATE_ATOM));
    }

    public function testRejectsAClassThatIsNotADateTimeImmutable(): void
    {
        $this->expectException(InvalidArgumentException::class);

        /** @phpstan-ignore argument.type (the invalid class is the point) */
        UTCDateTimeType::setDateClass(DateTime::class);
    }
}
