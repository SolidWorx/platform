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

use Brick\Money\CurrencyDisplay;
use Locale;

/**
 * Formats {@see Money} for people, in the conventions of a locale (symbol position, separators,
 * the number of digits the currency uses). It formats the exact decimal amount, never a float.
 */
final class MoneyFormatter
{
    /**
     * @param string|null $locale defaults to the current default locale, which Symfony sets per request
     */
    public function format(Money $money, ?string $locale = null, bool $hideFractionIfWhole = false, CurrencyDisplay $display = CurrencyDisplay::Symbol): string
    {
        return $money->toBrick()->formatToLocale($locale ?? Locale::getDefault(), $display, $hideFractionIfWhole);
    }
}
