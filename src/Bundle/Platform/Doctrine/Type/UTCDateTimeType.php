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

namespace SolidWorx\Platform\PlatformBundle\Doctrine\Type;

use DateTime;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\DateTimeTzImmutableType;
use Doctrine\DBAL\Types\Exception\InvalidFormat;
use Doctrine\DBAL\Types\Exception\InvalidType;
use InvalidArgumentException;
use Override;
use function is_a;
use function is_string;
use function sprintf;

/**
 * Writes dates in UTC and reads them back in UTC, whatever PHP's default timezone is.
 *
 * Doctrine creates types without arguments, so the class to hydrate is set once, globally, by
 * the bundle at boot from `platform.doctrine.types.utc_date_class`.
 */
final class UTCDateTimeType extends DateTimeTzImmutableType
{
    private static DateTimeZone $utc;

    /**
     * @var class-string<DateTimeImmutable>
     */
    private static string $dateClass = DateTimeImmutable::class;

    /**
     * @param class-string<DateTimeImmutable> $class
     */
    public static function setDateClass(string $class): void
    {
        if (! is_a($class, DateTimeImmutable::class, allow_string: true)) {
            throw new InvalidArgumentException(sprintf('The UTC date class must be %s or a subclass of it, got "%s".', DateTimeImmutable::class, $class));
        }

        self::$dateClass = $class;
    }

    /**
     * @return class-string<DateTimeImmutable>
     */
    public static function getDateClass(): string
    {
        return self::$dateClass;
    }

    /**
     * @throws InvalidType
     */
    #[Override]
    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if ($value instanceof DateTime || $value instanceof DateTimeImmutable) {
            $value = $value->setTimezone($this->getUtc());
        }

        return parent::convertToDatabaseValue($value, $platform);
    }

    /**
     * @throws InvalidFormat|InvalidType
     */
    #[Override]
    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?DateTimeImmutable
    {
        if ($value === null) {
            return null;
        }

        if ($value instanceof DateTimeInterface) {
            return self::$dateClass::createFromInterface($value)->setTimezone($this->getUtc());
        }

        if (! is_string($value)) {
            throw InvalidType::new(
                $value,
                self::class,
                ['null', 'string', DateTimeInterface::class],
            );
        }

        $converted = self::$dateClass::createFromFormat(
            $platform->getDateTimeTzFormatString(),
            $value,
            $this->getUtc()
        );

        if ($converted === false) {
            throw InvalidFormat::new(
                $value,
                self::class,
                $platform->getDateTimeFormatString(),
            );
        }

        // A string with an offset (PostgreSQL's timestamptz) keeps that offset: normalise to UTC.
        return $converted->setTimezone($this->getUtc());
    }

    private function getUtc(): DateTimeZone
    {
        return self::$utc ??= new DateTimeZone('UTC');
    }
}
