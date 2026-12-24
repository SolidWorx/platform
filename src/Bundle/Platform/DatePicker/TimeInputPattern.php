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
use IntlDateFormatter;
use IntlDatePatternGenerator;
use SolidWorx\Platform\PlatformBundle\Preferences\TimeFormat;
use function count;
use function datefmt_format;
use function mb_strtolower;
use function preg_match;
use function preg_match_all;
use function preg_replace;
use function preg_replace_callback;
use function str_contains;
use function str_pad;
use function str_replace;
use function strlen;
use function substr;
use function trim;

/**
 * How a clock time is typed and shown in one locale on a 12 or 24 hour clock: `15:30`, `3:30 PM`,
 * `15.30` in `id`, `午後3:30` in `ja`, always with the digits 0-9. The `date-picker` Stimulus
 * controller reads and writes the same pattern and day period markers.
 *
 * Reading is forgiving: `1530`, `15:30`, `3.30pm`, `3 pm` and `3p` all work, and so do the
 * locale's own markers (`a. m.`, `午後`).
 */
final readonly class TimeInputPattern
{
    private function __construct(
        public string $pattern,
        public string $am,
        public string $pm,
    ) {
    }

    public static function forLocale(string $locale, TimeFormat $timeFormat): self
    {
        $pattern = new IntlDatePatternGenerator($locale)->getBestPattern($timeFormat === TimeFormat::Hours12 ? 'hm' : 'Hm');
        $formatter = new IntlDateFormatter($locale, IntlDateFormatter::NONE, IntlDateFormatter::NONE, 'UTC', IntlDateFormatter::GREGORIAN, 'a');

        return self::fromPattern(
            $pattern === false ? 'HH:mm' : $pattern,
            (string) datefmt_format($formatter, 9 * 3600),
            (string) datefmt_format($formatter, 21 * 3600),
        );
    }

    /**
     * @param string $pattern An ICU pattern of an hour field (`H`, `h`, `K` or `k`), `mm` and, on a
     *                        12 hour clock, `a`
     */
    public static function fromPattern(string $pattern, string $am = 'AM', string $pm = 'PM'): self
    {
        // A flexible day period ("in the afternoon") cannot be typed back; use AM/PM instead.
        $pattern = (string) preg_replace('/[Bb]+/', 'a', str_replace("'", '', LocalDigits::normalise($pattern)));

        return new self($pattern, LocalDigits::normalise($am), LocalDigits::normalise($pm));
    }

    public function isTwelveHour(): bool
    {
        return preg_match('/[hK]/', $this->pattern) === 1;
    }

    public function format(int $hour, int $minute): string
    {
        return trim((string) preg_replace_callback('/H+|h+|K+|k+|m+|a+/', fn (array $token): string => match ($token[0][0]) {
            'H' => self::pad($hour, strlen($token[0])),
            'k' => self::pad($hour === 0 ? 24 : $hour, strlen($token[0])),
            'h' => self::pad($hour % 12 === 0 ? 12 : $hour % 12, strlen($token[0])),
            'K' => self::pad($hour % 12, strlen($token[0])),
            'm' => self::pad($minute, 2),
            default => $hour < 12 ? $this->am : $this->pm,
        }, $this->pattern));
    }

    /**
     * Reads typed text as a time of day.
     *
     * @return array{int, int}|null The hour (0-23) and minute, or null when the text is not a time
     */
    public function parse(string $text): ?array
    {
        $text = LocalDigits::normalise($text);
        $period = $this->period($text);

        preg_match_all('/\d+/', $text, $matches);
        $groups = $matches[0];

        if (count($groups) === 1 && strlen($groups[0]) > 2) {
            $groups = [substr($groups[0], 0, -2), substr($groups[0], -2)];
        }

        if (count($groups) === 1) {
            $groups[] = '0';
        }

        if (count($groups) !== 2 || strlen($groups[0]) > 2 || strlen($groups[1]) > 2) {
            return null;
        }

        $hour = (int) $groups[0];
        $minute = (int) $groups[1];

        if ($minute > 59) {
            return null;
        }

        if ($period === null) {
            return $hour <= 23 ? [$hour, $minute] : null;
        }

        if ($hour > 12) {
            return null;
        }

        return [$hour % 12 + ($period === 'pm' ? 12 : 0), $minute];
    }

    /**
     * @return 'am'|'pm'|null
     */
    private function period(string $text): ?string
    {
        $letters = self::squash((string) preg_replace('/[\d:.\s]+/u', '', $text));

        if ($letters === '') {
            return null;
        }

        foreach ([
            'pm' => $this->pm,
            'am' => $this->am,
        ] as $period => $marker) {
            $marker = self::squash($marker);

            if ($marker !== '' && str_contains($letters, $marker)) {
                return $period;
            }
        }

        if (str_contains($letters, 'p')) {
            return 'pm';
        }

        return str_contains($letters, 'a') ? 'am' : null;
    }

    private static function squash(string $text): string
    {
        return mb_strtolower((string) preg_replace('/[\s.]+/u', '', $text));
    }

    private static function pad(int $number, int $length): string
    {
        return str_pad((string) $number, $length, '0', STR_PAD_LEFT);
    }
}
