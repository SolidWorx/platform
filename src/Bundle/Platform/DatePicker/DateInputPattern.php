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

use const STR_PAD_LEFT;
use DateTimeInterface;
use IntlDatePatternGenerator;
use InvalidArgumentException;
use function checkdate;
use function count;
use function preg_match;
use function preg_match_all;
use function preg_replace_callback;
use function sprintf;
use function str_pad;
use function str_replace;
use function strlen;
use function substr;

/**
 * How a date is typed and shown in one locale: the numeric day, month and year order and the
 * separators ICU gives the locale (`M/d/y` in `en`, `dd.MM.y` in `ru`, `y/M/d` in `ja`), always
 * with the digits 0-9. The `date-picker` Stimulus controller reads and writes the same pattern, so the
 * browser and the server agree on what `3/4/2026` means.
 *
 * Reading is forgiving: any separator works (`3-4-2026`, `3 4 2026`), a two-digit year is in this
 * century, a missing year is the reference year, eight digits without separators follow the
 * pattern's order, and an ISO `2026-04-03` is always understood.
 */
final readonly class DateInputPattern
{
    private function __construct(
        public string $pattern,
    ) {
    }

    public static function forLocale(string $locale): self
    {
        $pattern = new IntlDatePatternGenerator($locale)->getBestPattern('yMd');

        return self::fromPattern($pattern === false ? 'y-MM-dd' : $pattern);
    }

    /**
     * @param string $pattern An ICU pattern made of `y`, `M` and `d` fields, such as `dd/MM/y`
     */
    public static function fromPattern(string $pattern): self
    {
        $pattern = str_replace("'", '', LocalDigits::normalise($pattern));

        foreach (['y', 'M', 'd'] as $field) {
            if (preg_match_all('/' . $field . '+/', $pattern) !== 1) {
                throw new InvalidArgumentException(sprintf('The date pattern "%s" must have exactly one "%s" field.', $pattern, $field));
            }
        }

        return new self($pattern);
    }

    /**
     * The order the fields are typed in, such as `['d', 'M', 'y']`.
     *
     * @return list<'y'|'M'|'d'>
     */
    public function order(): array
    {
        preg_match_all('/[yMd]/', (string) preg_replace_callback('/([yMd])\1+/', static fn (array $run): string => $run[1], $this->pattern), $fields);

        /** @var list<'y'|'M'|'d'> $order */
        $order = $fields[0];

        return $order;
    }

    public function format(DateTimeInterface $date): string
    {
        return $this->formatParts((int) $date->format('Y'), (int) $date->format('n'), (int) $date->format('j'));
    }

    public function formatParts(int $year, int $month, int $day): string
    {
        return (string) preg_replace_callback('/y+|M+|d+/', static fn (array $token): string => match ($token[0]) {
            'yy' => str_pad((string) ($year % 100), 2, '0', STR_PAD_LEFT),
            'MM' => str_pad((string) $month, 2, '0', STR_PAD_LEFT),
            'dd' => str_pad((string) $day, 2, '0', STR_PAD_LEFT),
            default => match ($token[0][0]) {
                'y' => str_pad((string) $year, 4, '0', STR_PAD_LEFT),
                'M' => (string) $month,
                default => (string) $day,
            },
        }, $this->pattern);
    }

    /**
     * Reads typed text as a calendar date.
     *
     * @param int $referenceYear The year of a date typed without one
     *
     * @return array{int, int, int}|null The year, month and day, or null when the text is not a date
     */
    public function parse(string $text, int $referenceYear): ?array
    {
        $text = LocalDigits::normalise($text);

        if (preg_match('/^\s*(\d{4})-(\d{1,2})-(\d{1,2})\s*$/', $text, $iso) === 1) {
            return self::valid((int) $iso[1], (int) $iso[2], (int) $iso[3]);
        }

        preg_match_all('/\d+/', $text, $matches);
        $groups = $matches[0];
        $order = $this->order();

        if (count($groups) === 1 && (strlen($groups[0]) === 6 || strlen($groups[0]) === 8)) {
            $groups = $this->split($groups[0], $order);
        }

        if (count($groups) === 2) {
            $order = array_values(array_filter($order, static fn (string $field): bool => $field !== 'y'));
            $groups[] = (string) $referenceYear;
            $order[] = 'y';
        }

        if (count($groups) !== 3) {
            return null;
        }

        $parts = [];

        foreach ($order as $index => $field) {
            $parts[$field] = $groups[$index];
        }

        $yearText = $parts['y'] ?? '';
        $year = (int) $yearText;

        if (strlen($yearText) <= 2) {
            $year += 2000;
        }

        return self::valid($year, (int) ($parts['M'] ?? 0), (int) ($parts['d'] ?? 0));
    }

    /**
     * Splits `24122026` or `241226` along the pattern's order: two digits each for the day and
     * month, the rest for the year.
     *
     * @param list<'y'|'M'|'d'> $order
     *
     * @return list<string>
     */
    private function split(string $digits, array $order): array
    {
        $yearLength = strlen($digits) - 4;
        $groups = [];
        $offset = 0;

        foreach ($order as $field) {
            $length = $field === 'y' ? $yearLength : 2;
            $groups[] = substr($digits, $offset, $length);
            $offset += $length;
        }

        return $groups;
    }

    /**
     * @return array{int, int, int}|null
     */
    private static function valid(int $year, int $month, int $day): ?array
    {
        return $year >= 1 && checkdate($month, $day, $year) ? [$year, $month, $day] : null;
    }
}
