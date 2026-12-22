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

use Brick\Math\RoundingMode;
use Brick\Money\Exception\MoneyMismatchException;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\PlatformBundle\Money\Currency;
use SolidWorx\Platform\PlatformBundle\Money\Money;
use function array_map;
use function strval;

#[CoversClass(Money::class)]
#[CoversClass(Currency::class)]
final class MoneyTest extends TestCase
{
    #[DataProvider('minorDigits')]
    public function testCurrencyKnowsItsMinorDigits(string $code, int $digits): void
    {
        self::assertSame($digits, Currency::of($code)->getMinorDigits());
        self::assertSame($code, Currency::of($code)->getCode());
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function minorDigits(): iterable
    {
        yield 'zero digits' => ['JPY', 0];
        yield 'two digits' => ['ZAR', 2];
        yield 'three digits' => ['KWD', 3];
    }

    public function testUnknownCurrencyIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Currency::of('XXQ');
    }

    public function testAllCurrenciesAreListed(): void
    {
        $codes = array_map(static fn (Currency $currency): string => $currency->getCode(), Currency::all());

        self::assertContains('ZAR', $codes);
        self::assertContains('JPY', $codes);
    }

    #[DataProvider('minorDigits')]
    public function testMajorAndMinorUnitsAgree(string $code, int $digits): void
    {
        $money = Money::of('1', $code);

        self::assertSame(10 ** $digits, $money->getAmountMinor());
        self::assertSame($money->getAmountMinor(), Money::ofMinor($money->getAmountMinor(), $code)->getAmountMinor());
    }

    public function testAmountIsAnExactDecimalString(): void
    {
        self::assertSame('10.50', Money::ofMinor(1050, 'ZAR')->getAmount());
        self::assertSame('100', Money::ofMinor(100, 'JPY')->getAmount());
        self::assertSame('1.234', Money::ofMinor(1234, 'KWD')->getAmount());
        self::assertSame('10.50 ZAR', (string) Money::ofMinor(1050, 'ZAR'));
    }

    #[DataProvider('halfEven')]
    public function testRoundingIsHalfEvenByDefault(string $amount, string $currency, int $expectedMinor): void
    {
        self::assertSame($expectedMinor, Money::of($amount, $currency)->getAmountMinor());
    }

    /**
     * @return iterable<string, array{string, string, int}>
     */
    public static function halfEven(): iterable
    {
        yield '2.345 rounds down to the even digit' => ['2.345', 'ZAR', 234];
        yield '2.355 rounds up to the even digit' => ['2.355', 'ZAR', 236];
        yield '2.346 rounds up' => ['2.346', 'ZAR', 235];
        yield 'negative half goes to even' => ['-2.345', 'ZAR', -234];
        yield '0.5 yen rounds down to 0' => ['0.5', 'JPY', 0];
        yield '1.5 yen rounds up to 2' => ['1.5', 'JPY', 2];
        yield '2.5 yen rounds down to 2' => ['2.5', 'JPY', 2];
        yield 'three digits' => ['0.0005', 'KWD', 0];
        yield 'three digits up' => ['0.0015', 'KWD', 2];
    }

    public function testDivisionAndMultiplicationRoundHalfEven(): void
    {
        self::assertSame(2, Money::ofMinor(5, 'ZAR')->dividedBy(2)->getAmountMinor());
        self::assertSame(4, Money::ofMinor(7, 'ZAR')->dividedBy(2)->getAmountMinor());
        self::assertSame(3, Money::ofMinor(5, 'ZAR')->dividedBy(2, RoundingMode::HalfUp)->getAmountMinor());
        self::assertSame(1250, Money::ofMinor(1000, 'ZAR')->multipliedBy('1.25')->getAmountMinor());
        self::assertSame(2, Money::ofMinor(5, 'ZAR')->multipliedBy('0.5')->getAmountMinor());
    }

    public function testPercentageDoesNotLoseAMinorUnit(): void
    {
        self::assertSame(158, Money::ofMinor(1050, 'ZAR')->percentage(15)->getAmountMinor());
        self::assertSame(79, Money::ofMinor(1050, 'ZAR')->percentage('7.5')->getAmountMinor());
    }

    public function testRoundingCanBeForbidden(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::of('1.005', 'ZAR', RoundingMode::Unnecessary);
    }

    public function testArithmetic(): void
    {
        $a = Money::of('10.10', 'ZAR');
        $b = Money::of('0.20', 'ZAR');

        self::assertSame('10.30', $a->plus($b)->getAmount());
        self::assertSame('9.90', $a->minus($b)->getAmount());
        self::assertSame('-10.10', $a->negated()->getAmount());
        self::assertSame('10.10', $a->negated()->abs()->getAmount());
        self::assertTrue($a->isGreaterThan($b));
        self::assertTrue($b->isLessThan($a));
        self::assertSame(0, $a->compareTo(Money::ofMinor(1010, 'ZAR')));
        self::assertTrue($a->isPositive());
        self::assertTrue($a->negated()->isNegative());
        self::assertTrue(Money::zero('ZAR')->isZero());
    }

    public function testFloatImpreciseSumsStayExact(): void
    {
        // 0.1 + 0.2 is 0.30000000000000004 as a float.
        self::assertSame(30, Money::of('0.10', 'ZAR')->plus(Money::of('0.20', 'ZAR'))->getAmountMinor());
    }

    public function testCurrenciesCannotBeMixed(): void
    {
        $this->expectException(MoneyMismatchException::class);

        Money::of('1', 'ZAR')->plus(Money::of('1', 'USD'));
    }

    public function testEqualityNeverThrowsOnMismatch(): void
    {
        self::assertTrue(Money::of('1', 'ZAR')->equals(Money::ofMinor(100, 'ZAR')));
        self::assertFalse(Money::of('1', 'ZAR')->equals(Money::of('1', 'USD')));
        self::assertFalse(Money::of('1', 'ZAR')->equals(Money::of('2', 'ZAR')));
    }

    public function testAllocationKeepsEveryMinorUnit(): void
    {
        $parts = Money::ofMinor(100, 'ZAR')->allocate(1, 1, 1);

        self::assertSame(['0.34', '0.33', '0.33'], array_map(static fn (Money $m): string => $m->getAmount(), $parts));
        self::assertSame(100, array_sum(array_map(static fn (Money $m): int => $m->getAmountMinor(), $parts)));

        $parts = Money::ofMinor(5, 'JPY')->allocate(70, 30);
        self::assertSame([4, 1], array_map(static fn (Money $m): int => $m->getAmountMinor(), $parts));
    }

    public function testSplitKeepsEveryMinorUnit(): void
    {
        $parts = Money::ofMinor(1000, 'KWD')->split(3);

        self::assertSame([334, 333, 333], array_map(static fn (Money $m): int => $m->getAmountMinor(), $parts));
    }

    public function testAllocationNeedsRatios(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::ofMinor(100, 'ZAR')->allocate();
    }

    public function testSplitNeedsParts(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::ofMinor(100, 'ZAR')->split(0);
    }

    public function testAmountsOutsideBigintAreRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::ofMinor('9223372036854775808', 'ZAR');
    }

    public function testLargestBigintIsSupported(): void
    {
        self::assertSame(PHP_INT_MAX, Money::ofMinor((string) PHP_INT_MAX, 'ZAR')->getAmountMinor());
    }

    public function testNonIntegerMinorAmountIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::ofMinor('10.5', 'ZAR');
    }

    public function testMalformedAmountIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::of('ten', 'ZAR');
    }

    public function testBrickRoundTrip(): void
    {
        $money = Money::ofMinor(1050, 'ZAR');

        self::assertTrue(Money::fromBrick($money->toBrick())->equals($money));
        self::assertSame('ZAR', strval($money->getCurrency()));
        self::assertTrue($money->getCurrency()->equals('ZAR'));
    }
}
