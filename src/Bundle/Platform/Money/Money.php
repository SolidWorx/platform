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

use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;
use Brick\Money\AllocationMode;
use Brick\Money\Context\DefaultContext;
use Brick\Money\Exception\MoneyMismatchException;
use Brick\Money\Money as BrickMoney;
use Brick\Money\SplitMode;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use InvalidArgumentException;
use Stringable;
use function array_values;
use function sprintf;

/**
 * An amount of money in integer minor units (cents) and an ISO 4217 currency.
 *
 * Nothing in here, nor in the mapping, form, serializer or formatter built on it, goes through a
 * float. Arithmetic is exact (it is done by brick/money) and every division rounds explicitly,
 * HALF_EVEN by default.
 *
 * It is also a Doctrine embeddable, stored as `amount_minor BIGINT` and `currency CHAR(3)`:
 *
 *     #[ORM\Embedded(class: Money::class, columnPrefix: 'price_')]
 *     private Money $price;
 */
#[ORM\Embeddable]
final readonly class Money implements Stringable
{
    public const RoundingMode DEFAULT_ROUNDING = RoundingMode::HalfEven;

    #[ORM\Column(name: 'amount_minor', type: Types::BIGINT)]
    private int $amountMinor;

    #[ORM\Column(name: 'currency', type: Types::STRING, length: 3, options: [
        'fixed' => true,
    ])]
    private string $currency;

    private function __construct(int $amountMinor, Currency $currency)
    {
        $this->amountMinor = $amountMinor;
        $this->currency = $currency->getCode();
    }

    /**
     * @param int|string $amountMinor the amount in minor units, for example 1050 for 10.50 ZAR
     *
     * @throws InvalidArgumentException when the amount is not a whole number or does not fit in a 64-bit integer
     */
    public static function ofMinor(int | string $amountMinor, Currency | string $currency): self
    {
        $currency = Currency::of($currency);

        try {
            $minor = BrickMoney::ofMinor($amountMinor, $currency->toBrick())->getMinorAmount()->toInt();
        } catch (MathException $e) {
            throw new InvalidArgumentException(sprintf('"%s" is not a valid amount in minor units.', $amountMinor), 0, $e);
        }

        return new self($minor, $currency);
    }

    /**
     * @param int|string $amount the amount in major units, for example "10.50". A float is rejected on purpose.
     *
     * @throws InvalidArgumentException when the amount is malformed, or has more digits than the currency allows and
     *                                  the rounding mode is {@see RoundingMode::Unnecessary}
     */
    public static function of(int | string $amount, Currency | string $currency, RoundingMode $rounding = self::DEFAULT_ROUNDING): self
    {
        $currency = Currency::of($currency);

        try {
            return self::fromBrick(BrickMoney::of($amount, $currency->toBrick(), new DefaultContext(), $rounding));
        } catch (MathException $e) {
            throw new InvalidArgumentException(sprintf('"%s" is not a valid %s amount.', $amount, $currency->getCode()), 0, $e);
        }
    }

    public static function zero(Currency | string $currency): self
    {
        return new self(0, Currency::of($currency));
    }

    /**
     * @throws InvalidArgumentException when the amount does not fit in a 64-bit integer
     */
    public static function fromBrick(BrickMoney $money): self
    {
        try {
            return new self($money->getMinorAmount()->toInt(), Currency::of($money->getCurrency()->getCurrencyCode()));
        } catch (MathException $e) {
            throw new InvalidArgumentException('The amount does not fit in a whole number of minor units.', 0, $e);
        }
    }

    public function getAmountMinor(): int
    {
        return $this->amountMinor;
    }

    public function getCurrency(): Currency
    {
        return Currency::of($this->currency);
    }

    /**
     * The amount in major units as an exact decimal string, for example "10.50".
     */
    public function getAmount(): string
    {
        return (string) $this->toBrick()->getAmount();
    }

    public function toBrick(): BrickMoney
    {
        return BrickMoney::ofMinor($this->amountMinor, $this->currency);
    }

    /**
     * @throws MoneyMismatchException when the currencies differ
     */
    public function plus(self $that): self
    {
        return self::fromBrick($this->toBrick()->plus($that->toBrick()));
    }

    /**
     * @throws MoneyMismatchException when the currencies differ
     */
    public function minus(self $that): self
    {
        return self::fromBrick($this->toBrick()->minus($that->toBrick()));
    }

    /**
     * @param int|string $factor an integer or an exact decimal string, never a float
     */
    public function multipliedBy(int | string $factor, RoundingMode $rounding = self::DEFAULT_ROUNDING): self
    {
        return self::fromBrick($this->toBrick()->multipliedBy($factor, $rounding));
    }

    /**
     * @param int|string $divisor an integer or an exact decimal string, never a float
     */
    public function dividedBy(int | string $divisor, RoundingMode $rounding = self::DEFAULT_ROUNDING): self
    {
        return self::fromBrick($this->toBrick()->dividedBy($divisor, $rounding));
    }

    /**
     * Takes a percentage of the amount, for example "15" for 15%, rounded to a whole minor unit.
     */
    public function percentage(int | string $percentage, RoundingMode $rounding = self::DEFAULT_ROUNDING): self
    {
        return self::fromBrick(
            $this->toBrick()
                ->toRational()
                ->multipliedBy($percentage)
                ->dividedBy(100)
                ->toContext(new DefaultContext(), $rounding),
        );
    }

    /**
     * Splits the amount in proportion to the ratios without losing or gaining a minor unit. The
     * parts always add up to this amount; the remainder goes to the first parts.
     *
     * @return list<self>
     */
    public function allocate(int ...$ratios): array
    {
        $ratios = array_values($ratios);

        if ($ratios === []) {
            throw new InvalidArgumentException('At least one ratio is needed to allocate an amount.');
        }

        return $this->fromBrickList($this->toBrick()->allocate($ratios, AllocationMode::FloorToFirst));
    }

    /**
     * Splits the amount in equal parts without losing or gaining a minor unit.
     *
     * @return list<self>
     */
    public function split(int $parts): array
    {
        if ($parts < 1) {
            throw new InvalidArgumentException('An amount can only be split in one or more parts.');
        }

        return $this->fromBrickList($this->toBrick()->split($parts, SplitMode::ToFirst));
    }

    public function negated(): self
    {
        return self::fromBrick($this->toBrick()->negated());
    }

    public function abs(): self
    {
        return self::fromBrick($this->toBrick()->abs());
    }

    public function isZero(): bool
    {
        return $this->amountMinor === 0;
    }

    public function isPositive(): bool
    {
        return $this->amountMinor > 0;
    }

    public function isNegative(): bool
    {
        return $this->amountMinor < 0;
    }

    /**
     * @return -1|0|1
     *
     * @throws MoneyMismatchException when the currencies differ
     */
    public function compareTo(self $that): int
    {
        return $this->toBrick()->compareTo($that->toBrick());
    }

    public function isGreaterThan(self $that): bool
    {
        return $this->compareTo($that) > 0;
    }

    public function isLessThan(self $that): bool
    {
        return $this->compareTo($that) < 0;
    }

    /**
     * Whether both have the same amount and the same currency. Never throws on a currency mismatch.
     */
    public function equals(self $that): bool
    {
        return $this->amountMinor === $that->amountMinor && $this->currency === $that->currency;
    }

    public function __toString(): string
    {
        return $this->getAmount() . ' ' . $this->currency;
    }

    /**
     * @param list<BrickMoney> $moneys
     *
     * @return list<self>
     */
    private function fromBrickList(array $moneys): array
    {
        $result = [];

        foreach ($moneys as $money) {
            $result[] = self::fromBrick($money);
        }

        return $result;
    }
}
