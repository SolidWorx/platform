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

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Override;
use SolidWorx\Platform\PlatformBundle\DatePicker\DateInputPattern;
use Symfony\Component\Form\DataTransformerInterface;
use Symfony\Component\Form\Exception\TransformationFailedException;
use Symfony\Component\Form\Exception\UnexpectedTypeException;
use function is_string;
use function sprintf;
use function trim;

/**
 * A calendar date and the text the user types for it. The date is midnight in $timezone; the text
 * follows the locale's {@see DateInputPattern}.
 *
 * @implements DataTransformerInterface<DateTimeImmutable, string>
 */
final readonly class DateTransformer implements DataTransformerInterface
{
    public function __construct(
        private DateInputPattern $pattern,
        private DateTimeZone $timezone,
        private int $referenceYear,
    ) {
    }

    #[Override]
    public function transform(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (! $value instanceof DateTimeInterface) {
            throw new UnexpectedTypeException($value, DateTimeInterface::class);
        }

        // A value at midnight in its own timezone is a calendar date (a `date` column hydrates as
        // midnight in PHP's default timezone): show that date as it is. Anything else is an instant.
        if ($value->format('H:i:s') === '00:00:00') {
            return $this->pattern->format($value);
        }

        return $this->pattern->format(DateTimeImmutable::createFromInterface($value)->setTimezone($this->timezone));
    }

    #[Override]
    public function reverseTransform(mixed $value): ?DateTimeImmutable
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }

        if (! is_string($value)) {
            throw new TransformationFailedException('Expected a string.');
        }

        $parts = $this->pattern->parse($value, $this->referenceYear);

        if ($parts === null) {
            throw new TransformationFailedException(sprintf('"%s" is not a date in the pattern "%s".', $value, $this->pattern->pattern));
        }

        return new DateTimeImmutable(sprintf('%04d-%02d-%02d 00:00:00', ...$parts), $this->timezone);
    }
}
