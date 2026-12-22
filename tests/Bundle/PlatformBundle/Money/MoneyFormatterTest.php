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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Money;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\PlatformBundle\Money\Money;
use SolidWorx\Platform\PlatformBundle\Money\MoneyFormatter;

#[CoversClass(MoneyFormatter::class)]
final class MoneyFormatterTest extends TestCase
{
    #[DataProvider('formats')]
    public function testFormatsInTheConventionsOfTheLocale(string $amount, string $currency, string $locale, string $expected): void
    {
        self::assertSame($expected, new MoneyFormatter()->format(Money::of($amount, $currency), $locale));
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function formats(): iterable
    {
        yield 'en_US dollars' => ['1234567.5', 'USD', 'en_US', '$1,234,567.50'];
        yield 'en_US negative' => ['-5', 'USD', 'en_US', '-$5.00'];
        yield 'de_DE euros' => ['1234567.5', 'EUR', 'de_DE', "1.234.567,50\u{00A0}€"];
        yield 'fr_FR euros' => ['1234567.5', 'EUR', 'fr_FR', "1\u{202F}234\u{202F}567,50\u{00A0}€"];
        yield 'zero digit currency' => ['1234', 'JPY', 'en_US', '¥1,234'];
        yield 'three digit currency' => ['1.234', 'KWD', 'en_US', "KWD\u{00A0}1.234"];
    }

    public function testWholeAmountsCanHideTheFraction(): void
    {
        $formatter = new MoneyFormatter();

        self::assertSame('$10', $formatter->format(Money::of('10', 'USD'), 'en_US', true));
        self::assertSame('$10.50', $formatter->format(Money::of('10.50', 'USD'), 'en_US', true));
    }
}
