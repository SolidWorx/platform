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

use Brick\Money\Currency as BrickCurrency;
use Brick\Money\Exception\UnknownCurrencyException;
use Brick\Money\IsoCurrencyProvider;
use InvalidArgumentException;
use Stringable;
use function sprintf;

/**
 * An ISO 4217 currency, with the number of minor-unit digits it uses (0 for JPY, 2 for ZAR, 3 for KWD).
 */
final readonly class Currency implements Stringable
{
    private function __construct(
        private BrickCurrency $currency,
    ) {
    }

    /**
     * @throws InvalidArgumentException when the code is not a known ISO 4217 currency
     */
    public static function of(self | string $code): self
    {
        if ($code instanceof self) {
            return $code;
        }

        try {
            return new self(BrickCurrency::of($code));
        } catch (UnknownCurrencyException $e) {
            throw new InvalidArgumentException(sprintf('"%s" is not a known ISO 4217 currency.', $code), 0, $e);
        }
    }

    /**
     * @return list<self>
     */
    public static function all(): array
    {
        $currencies = [];

        foreach (IsoCurrencyProvider::getInstance()->getAvailableCurrencies() as $currency) {
            $currencies[] = new self($currency);
        }

        return $currencies;
    }

    public function getCode(): string
    {
        return $this->currency->getCurrencyCode();
    }

    public function getName(): string
    {
        return $this->currency->getName();
    }

    /**
     * The number of digits after the decimal separator: 10^digits minor units make one major unit.
     */
    public function getMinorDigits(): int
    {
        return $this->currency->getDefaultFractionDigits();
    }

    public function equals(self | string $other): bool
    {
        return $this->getCode() === self::of($other)->getCode();
    }

    public function toBrick(): BrickCurrency
    {
        return $this->currency;
    }

    public function __toString(): string
    {
        return $this->getCode();
    }
}
