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

namespace SolidWorx\Platform\PlatformBundle\Money\Form;

use Override;
use SolidWorx\Platform\PlatformBundle\Money\Currency;
use SolidWorx\Platform\PlatformBundle\Money\Money;
use SolidWorx\Platform\PlatformBundle\Money\MoneyParseException;
use SolidWorx\Platform\PlatformBundle\Money\MoneyParser;
use Symfony\Component\Form\DataTransformerInterface;
use Symfony\Component\Form\Exception\TransformationFailedException;
use function is_array;
use function str_replace;
use function trim;

/**
 * Turns a {@see Money} into the two fields of the form ("amount" as locale-formatted text and
 * "currency" as an ISO code) and back, without ever using a float.
 *
 * @implements DataTransformerInterface<Money, array<string, string|null>>
 */
final readonly class MoneyTransformer implements DataTransformerInterface
{
    public function __construct(
        private MoneyParser $parser,
        private string $locale,
        private ?Currency $fixedCurrency,
    ) {
    }

    /**
     * @return array<string, string|null>
     */
    #[Override]
    public function transform(mixed $value): array
    {
        if ($value === null) {
            return [
                'amount' => '',
                'currency' => $this->fixedCurrency?->getCode(),
            ];
        }

        if (! $value instanceof Money) {
            throw new TransformationFailedException('Expected a Money value.');
        }

        if ($this->fixedCurrency instanceof Currency && ! $this->fixedCurrency->equals($value->getCurrency())) {
            throw new TransformationFailedException('The amount is not in the currency of this field.');
        }

        [$decimal] = $this->parser->separators($this->locale);

        return [
            'amount' => str_replace('.', $decimal, $value->getAmount()),
            'currency' => $value->getCurrency()->getCode(),
        ];
    }

    /**
     * @param array<string, string|null>|null $value
     */
    #[Override]
    public function reverseTransform(mixed $value): ?Money
    {
        if (! is_array($value)) {
            throw new TransformationFailedException('Expected an array.');
        }

        $amount = $value['amount'] ?? null;
        $currency = $this->fixedCurrency?->getCode() ?? ($value['currency'] ?? null);

        if ($amount === null || trim($amount) === '') {
            return null;
        }

        if ($currency === null || $currency === '') {
            throw new TransformationFailedException('Choose a currency.', 0, previous: null, invalidMessage: 'solidworx_platform.money.currency_required');
        }

        try {
            return $this->parser->parse($amount, $currency, $this->locale);
        } catch (MoneyParseException $e) {
            $message = $e->reason === MoneyParseException::REASON_TOO_MANY_DECIMALS
                ? 'solidworx_platform.money.too_many_decimals'
                : 'solidworx_platform.money.invalid';

            throw new TransformationFailedException($e->getMessage(), 0, $e, $message);
        }
    }
}
