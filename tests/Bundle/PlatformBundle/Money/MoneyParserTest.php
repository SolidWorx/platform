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
use SolidWorx\Platform\PlatformBundle\Money\MoneyParseException;
use SolidWorx\Platform\PlatformBundle\Money\MoneyParser;

#[CoversClass(MoneyParser::class)]
#[CoversClass(MoneyParseException::class)]
final class MoneyParserTest extends TestCase
{
    #[DataProvider('valid')]
    public function testParsesLocalizedInput(string $input, string $currency, string $locale, int $expectedMinor): void
    {
        self::assertSame($expectedMinor, new MoneyParser()->parse($input, $currency, $locale)->getAmountMinor());
    }

    /**
     * @return iterable<string, array{string, string, string, int}>
     */
    public static function valid(): iterable
    {
        yield 'en plain' => ['1234.50', 'USD', 'en_US', 123450];
        yield 'en grouped' => ['1,234.50', 'USD', 'en_US', 123450];
        yield 'en whole' => ['10', 'USD', 'en_US', 1000];
        yield 'en one decimal' => ['10.5', 'USD', 'en_US', 1050];
        yield 'en no leading digit' => ['.5', 'USD', 'en_US', 50];
        yield 'en negative' => ['-1,234.50', 'USD', 'en_US', -123450];
        yield 'de grouped' => ['1.234,50', 'EUR', 'de_DE', 123450];
        yield 'de plain' => ['1234,5', 'EUR', 'de_DE', 123450];
        yield 'fr narrow no-break space' => ["1\u{202F}234,50", 'EUR', 'fr_FR', 123450];
        yield 'fr no-break space' => ["1\u{00A0}234,50", 'EUR', 'fr_FR', 123450];
        yield 'fr plain space' => ['1 234,50', 'EUR', 'fr_FR', 123450];
        yield 'surrounding whitespace' => ['  12,00  ', 'EUR', 'de_DE', 1200];
        yield 'yen has no decimals' => ['1,234', 'JPY', 'en_US', 1234];
        yield 'dinar has three decimals' => ['1.234', 'KWD', 'en_US', 1234];
        yield 'huge amount stays exact' => ['92,233,720,368,547,758.07', 'USD', 'en_US', PHP_INT_MAX];
    }

    #[DataProvider('invalid')]
    public function testRejectsBadInput(string $input, string $currency, string $locale, string $reason): void
    {
        try {
            new MoneyParser()->parse($input, $currency, $locale);
            self::fail('Expected the input to be rejected.');
        } catch (MoneyParseException $e) {
            self::assertSame($reason, $e->reason);
        }
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function invalid(): iterable
    {
        yield 'letters' => ['abc', 'USD', 'en_US', MoneyParseException::REASON_MALFORMED];
        yield 'empty' => ['', 'USD', 'en_US', MoneyParseException::REASON_MALFORMED];
        yield 'only a sign' => ['-', 'USD', 'en_US', MoneyParseException::REASON_MALFORMED];
        yield 'two decimal separators' => ['1.2.3', 'USD', 'en_US', MoneyParseException::REASON_MALFORMED];
        yield 'currency symbol' => ['$10', 'USD', 'en_US', MoneyParseException::REASON_MALFORMED];
        yield 'exponent' => ['1e3', 'USD', 'en_US', MoneyParseException::REASON_MALFORMED];
        yield 'dot read as decimal in en is fine, but as group in de it is not' => ['1.5', 'EUR', 'de_DE', MoneyParseException::REASON_MALFORMED];
        yield 'bad grouping' => ['1,23,456', 'USD', 'en_US', MoneyParseException::REASON_MALFORMED];
        yield 'comma is not a decimal in en' => ['1,5', 'USD', 'en_US', MoneyParseException::REASON_MALFORMED];
        yield 'too many decimals' => ['1.234', 'USD', 'en_US', MoneyParseException::REASON_TOO_MANY_DECIMALS];
        yield 'yen with decimals' => ['1.5', 'JPY', 'en_US', MoneyParseException::REASON_TOO_MANY_DECIMALS];
        yield 'beyond bigint' => ['92,233,720,368,547,758.08', 'USD', 'en_US', MoneyParseException::REASON_MALFORMED];
    }

    public function testSeparatorsFollowTheLocale(): void
    {
        $parser = new MoneyParser();

        self::assertSame(['.', ','], $parser->separators('en_US'));
        self::assertSame([',', '.'], $parser->separators('de_DE'));
    }
}
