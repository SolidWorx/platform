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

namespace SolidWorx\Platform\PlatformBundle\DatePicker\Form;

use DateTimeInterface;
use DateTimeZone;
use Override;
use SolidWorx\Platform\PlatformBundle\DatePicker\DateRange;
use Symfony\Component\Form\DataTransformerInterface;
use Symfony\Component\Form\Exception\TransformationFailedException;
use Symfony\Component\Form\Exception\UnexpectedTypeException;
use function is_array;

/**
 * A {@see DateRange} and the start and end fields of the range picker.
 *
 * @implements DataTransformerInterface<DateRange, array{start: DateTimeInterface|null, end: DateTimeInterface|null}>
 */
final readonly class DateRangeTransformer implements DataTransformerInterface
{
    public function __construct(
        private DateTimeZone $timezone,
    ) {
    }

    /**
     * @return array{start: DateTimeInterface|null, end: DateTimeInterface|null}
     */
    #[Override]
    public function transform(mixed $value): array
    {
        if ($value === null) {
            return [
                'start' => null,
                'end' => null,
            ];
        }

        if (! $value instanceof DateRange) {
            throw new UnexpectedTypeException($value, DateRange::class);
        }

        return [
            'start' => $value->start->setTimezone($this->timezone),
            'end' => $value->end->setTimezone($this->timezone),
        ];
    }

    #[Override]
    public function reverseTransform(mixed $value): ?DateRange
    {
        if (! is_array($value)) {
            throw new TransformationFailedException('Expected an array.');
        }

        $start = $value['start'] ?? null;
        $end = $value['end'] ?? null;

        if ($start === null && $end === null) {
            return null;
        }

        if (! $start instanceof DateTimeInterface || ! $end instanceof DateTimeInterface) {
            throw new TransformationFailedException('A date range needs both a start and an end.');
        }

        if ($end < $start) {
            throw new TransformationFailedException('The end of a date range cannot be before its start.');
        }

        return new DateRange($start, $end, $this->timezone);
    }
}
