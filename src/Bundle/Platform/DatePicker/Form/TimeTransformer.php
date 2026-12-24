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
use SolidWorx\Platform\PlatformBundle\DatePicker\TimeInputPattern;
use Symfony\Component\Form\DataTransformerInterface;
use Symfony\Component\Form\Exception\TransformationFailedException;
use Symfony\Component\Form\Exception\UnexpectedTypeException;
use function is_string;
use function sprintf;
use function trim;

/**
 * A time of day and the text the user types for it.
 *
 * Without a reference date the time stands on its own: it is read and written as 1 January 1970 in
 * the model timezone, with no conversion. With one, the time is on that date in the view (user's)
 * timezone and the result is converted to the model timezone, so 09:00 in Johannesburg becomes
 * 07:00 UTC.
 *
 * @implements DataTransformerInterface<DateTimeImmutable, string>
 */
final readonly class TimeTransformer implements DataTransformerInterface
{
    public function __construct(
        private TimeInputPattern $pattern,
        private DateTimeZone $modelTimezone,
        private DateTimeZone $viewTimezone,
        private ?DateTimeInterface $referenceDate = null,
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

        // Without a reference date the time stands on its own: show its wall clock time as it is, so
        // a `time` column hydrated in PHP's default timezone is not shifted.
        $local = $this->referenceDate instanceof DateTimeInterface
            ? DateTimeImmutable::createFromInterface($value)->setTimezone($this->viewTimezone)
            : $value;

        return $this->pattern->format((int) $local->format('G'), (int) $local->format('i'));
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

        $parts = $this->pattern->parse($value);

        if ($parts === null) {
            throw new TransformationFailedException(sprintf('"%s" is not a time.', $value));
        }

        if (! $this->referenceDate instanceof DateTimeInterface) {
            return new DateTimeImmutable(sprintf('1970-01-01 %02d:%02d:00', ...$parts), $this->modelTimezone);
        }

        $date = DateTimeImmutable::createFromInterface($this->referenceDate)->setTimezone($this->viewTimezone)->format('Y-m-d');

        return new DateTimeImmutable(sprintf('%s %02d:%02d:00', $date, ...$parts), $this->viewTimezone)->setTimezone($this->modelTimezone);
    }
}
