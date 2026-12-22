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

namespace SolidWorx\Platform\PlatformBundle\Money\Serializer;

use InvalidArgumentException;
use Override;
use SolidWorx\Platform\PlatformBundle\Money\Money;
use Symfony\Component\Serializer\Exception\NotNormalizableValueException;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use function array_key_exists;
use function count;
use function is_array;
use function is_int;
use function is_string;
use function sprintf;

/**
 * Serializes {@see Money} as `{"amount_minor": 1050, "currency": "ZAR"}`.
 *
 * The amount is always an integer number of minor units, so no float appears in JSON. On the way
 * back in anything but an integer amount (a float, a numeric string) is refused rather than guessed at.
 */
final class MoneyNormalizer implements NormalizerInterface, DenormalizerInterface
{
    /**
     * @return array{amount_minor: int, currency: string}
     */
    #[Override]
    public function normalize(mixed $data, ?string $format = null, array $context = []): array
    {
        if (! $data instanceof Money) {
            throw new InvalidArgumentException(sprintf('Expected an instance of "%s".', Money::class));
        }

        return [
            'amount_minor' => $data->getAmountMinor(),
            'currency' => $data->getCurrency()->getCode(),
        ];
    }

    #[Override]
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof Money;
    }

    #[Override]
    public function denormalize(mixed $data, string $type, ?string $format = null, array $context = []): mixed
    {
        $path = $context['deserialization_path'] ?? null;
        $path = is_string($path) ? $path : null;

        if (! is_array($data) || count($data) !== 2 || ! array_key_exists('amount_minor', $data) || ! array_key_exists('currency', $data)) {
            throw NotNormalizableValueException::createForUnexpectedDataType('Expected an object with "amount_minor" and "currency".', $data, ['array'], $path, useMessageForUser: true);
        }

        $amount = $data['amount_minor'];
        $currency = $data['currency'];

        if (! is_int($amount)) {
            throw NotNormalizableValueException::createForUnexpectedDataType('"amount_minor" must be an integer.', $amount, ['int'], $path, useMessageForUser: true);
        }

        if (! is_string($currency)) {
            throw NotNormalizableValueException::createForUnexpectedDataType('"currency" must be an ISO 4217 code.', $currency, ['string'], $path, useMessageForUser: true);
        }

        try {
            return Money::ofMinor($amount, $currency);
        } catch (InvalidArgumentException $e) {
            throw NotNormalizableValueException::createForUnexpectedDataType($e->getMessage(), $currency, ['string'], $path, useMessageForUser: true, code: 0, previous: $e);
        }
    }

    #[Override]
    public function supportsDenormalization(mixed $data, string $type, ?string $format = null, array $context = []): bool
    {
        return $type === Money::class;
    }

    /**
     * @return array<class-string, bool>
     */
    #[Override]
    public function getSupportedTypes(?string $format): array
    {
        return [
            Money::class => true,
        ];
    }
}
