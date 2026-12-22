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

namespace SolidWorx\Platform\PlatformBundle\Money;

use Brick\Math\Exception\RoundingNecessaryException;
use Brick\Math\RoundingMode;
use InvalidArgumentException;
use Locale;
use NumberFormatter;
use function count;
use function explode;
use function in_array;
use function is_string;
use function ltrim;
use function numfmt_create;
use function numfmt_get_symbol;
use function preg_match;
use function preg_quote;
use function preg_replace;
use function sprintf;
use function str_replace;
use function trim;

/**
 * Reads the text a person types ("1 234,50", "1,234.50") into {@see Money}, following the number
 * conventions of a locale. The text is never turned into a float.
 *
 * It is strict on purpose, because a wrong guess silently changes an amount:
 *
 * - the decimal and grouping separators are the locale's. "1.5" is not read as 15 in a locale that
 *   groups with a dot, and a grouping separator is only accepted in front of exactly three digits;
 * - more decimals than the currency has (1.234 ZAR) is an error, not a rounding.
 */
final class MoneyParser
{
    private const string WHITESPACE = '\s\x{00A0}\x{202F}';

    /**
     * @throws MoneyParseException
     */
    public function parse(string $input, Currency | string $currency, ?string $locale = null): Money
    {
        $currency = Currency::of($currency);
        [$decimal, $group] = $this->separators($locale ?? Locale::getDefault());

        $normalized = $this->normalize($input, $decimal, $group);

        try {
            return Money::of($normalized, $currency, RoundingMode::Unnecessary);
        } catch (InvalidArgumentException $e) {
            if ($e->getPrevious() instanceof RoundingNecessaryException) {
                throw new MoneyParseException(sprintf('"%s" has more decimals than %s allows (%d).', $input, $currency->getCode(), $currency->getMinorDigits()), MoneyParseException::REASON_TOO_MANY_DECIMALS);
            }

            throw new MoneyParseException(sprintf('"%s" is not a valid amount.', $input));
        }
    }

    /**
     * The locale's decimal and grouping separators.
     *
     * @return array{string, string}
     */
    public function separators(string $locale): array
    {
        $formatter = numfmt_create($locale, NumberFormatter::DECIMAL);

        if (! $formatter instanceof NumberFormatter) {
            throw new InvalidArgumentException(sprintf('The locale "%s" is not supported.', $locale));
        }

        $decimal = numfmt_get_symbol($formatter, NumberFormatter::DECIMAL_SEPARATOR_SYMBOL);
        $group = numfmt_get_symbol($formatter, NumberFormatter::GROUPING_SEPARATOR_SYMBOL);

        if (! is_string($decimal) || ! is_string($group)) {
            throw new InvalidArgumentException(sprintf('The number separators of the locale "%s" are not known.', $locale));
        }

        return [$decimal, $group];
    }

    /**
     * Turns localized text into a plain decimal string such as "-1234.50".
     */
    private function normalize(string $input, string $decimal, string $group): string
    {
        $text = trim(str_replace('−', '-', $input));
        $text = (string) preg_replace('/^([+-])[' . self::WHITESPACE . ']+/u', '$1', $text);

        if (preg_match('/^([+-]?)([^+-]*)$/u', $text, $matches) !== 1) {
            throw new MoneyParseException(sprintf('"%s" is not a valid amount.', $input));
        }

        [, $sign, $number] = $matches;

        $parts = $decimal === '' ? [$number] : explode($decimal, $number);

        if (count($parts) > 2) {
            throw new MoneyParseException(sprintf('"%s" is not a valid amount.', $input));
        }

        $integer = $parts[0];
        $fraction = $parts[1] ?? '';

        $integer = $this->removeGrouping($integer, $group, $input);

        if (preg_match('/^[0-9]*$/', $integer) !== 1 || preg_match('/^[0-9]*$/', $fraction) !== 1 || ($integer === '' && $fraction === '')) {
            throw new MoneyParseException(sprintf('"%s" is not a valid amount.', $input));
        }

        if ($integer === '') {
            $integer = '0';
        }

        return ($sign === '-' ? '-' : '') . ltrim($integer, '0') . (ltrim($integer, '0') === '' ? '0' : '') . ($fraction === '' ? '' : '.' . $fraction);
    }

    private function removeGrouping(string $integer, string $group, string $input): string
    {
        $isSpaceGroup = $group === '' || in_array($group, [' ', "\u{00A0}", "\u{202F}"], strict: true);
        $class = $isSpaceGroup ? '[' . self::WHITESPACE . ']' : preg_quote($group, '/');

        // A grouping separator may only sit between a leading group of one to three digits and
        // groups of exactly three.
        if (preg_match('/' . $class . '/u', $integer) === 1) {
            if (preg_match('/^[0-9]{1,3}(?:' . $class . '[0-9]{3})+$/u', $integer) !== 1) {
                throw new MoneyParseException(sprintf('"%s" is not a valid amount.', $input));
            }

            return (string) preg_replace('/' . $class . '/u', '', $integer);
        }

        return $integer;
    }
}
