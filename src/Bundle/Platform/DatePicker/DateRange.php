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

namespace SolidWorx\Platform\PlatformBundle\DatePicker;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;

/**
 * A run of whole calendar days, from `start` to `end` inclusive, in one timezone: "1 to 7 March in
 * Europe/London". Both ends are midnight in that timezone.
 *
 * Query stored (UTC) instants with {@see startsAt()} and {@see endsBefore()}, which turn the local
 * midnights into instants, so a week with a daylight saving change still covers exactly its days:
 *
 *     $qb->andWhere('e.startedAt >= :from AND e.startedAt < :until')
 *         ->setParameter('from', $range->startsAt())
 *         ->setParameter('until', $range->endsBefore());
 */
final readonly class DateRange
{
    public DateTimeImmutable $start;

    public DateTimeImmutable $end;

    /**
     * Each end is taken as the calendar date it falls on in $timezone (or in its own timezone when null).
     */
    public function __construct(DateTimeInterface $start, DateTimeInterface $end, ?DateTimeZone $timezone = null)
    {
        $timezone ??= $start->getTimezone();
        $this->start = self::midnight($start, $timezone);
        $this->end = self::midnight($end, $timezone);

        if ($this->end < $this->start) {
            throw new InvalidArgumentException('The end of a date range cannot be before its start.');
        }
    }

    /**
     * @param string $start A `Y-m-d` date
     * @param string $end A `Y-m-d` date
     */
    public static function fromDates(string $start, string $end, DateTimeZone $timezone): self
    {
        return new self(new DateTimeImmutable($start, $timezone), new DateTimeImmutable($end, $timezone), $timezone);
    }

    public function getTimezone(): DateTimeZone
    {
        return $this->start->getTimezone();
    }

    /**
     * The first instant of the range, in UTC.
     */
    public function startsAt(): DateTimeImmutable
    {
        return $this->start->setTimezone(new DateTimeZone('UTC'));
    }

    /**
     * The first instant after the range (midnight after its last day), in UTC. Compare with `<`.
     */
    public function endsBefore(): DateTimeImmutable
    {
        return $this->end->modify('+1 day')->setTimezone(new DateTimeZone('UTC'));
    }

    /**
     * The number of days in the range, counting both ends.
     */
    public function days(): int
    {
        return (int) $this->start->diff($this->end)->days + 1;
    }

    public function contains(DateTimeInterface $instant): bool
    {
        return $instant >= $this->startsAt() && $instant < $this->endsBefore();
    }

    public function equals(self $other): bool
    {
        return $this->start->getTimestamp() === $other->start->getTimestamp() && $this->end->getTimestamp() === $other->end->getTimestamp();
    }

    private static function midnight(DateTimeInterface $date, DateTimeZone $timezone): DateTimeImmutable
    {
        return DateTimeImmutable::createFromInterface($date)->setTimezone($timezone)->setTime(0, 0);
    }
}
