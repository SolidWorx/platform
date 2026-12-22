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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Money\Serializer;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\PlatformBundle\Money\Money;
use SolidWorx\Platform\PlatformBundle\Money\Serializer\MoneyNormalizer;
use Symfony\Component\Serializer\Exception\NotNormalizableValueException;
use Symfony\Component\Serializer\Serializer;

#[CoversClass(MoneyNormalizer::class)]
final class MoneyNormalizerTest extends TestCase
{
    public function testNormalizesToMinorUnitsAndCurrency(): void
    {
        self::assertSame(
            [
                'amount_minor' => 1050,
                'currency' => 'ZAR',
            ],
            new MoneyNormalizer()->normalize(Money::ofMinor(1050, 'ZAR')),
        );
    }

    public function testRoundTripThroughJsonKeepsEveryDigit(): void
    {
        $serializer = new Serializer([new MoneyNormalizer()], [new \Symfony\Component\Serializer\Encoder\JsonEncoder()]);

        foreach ([Money::ofMinor(0, 'JPY'), Money::ofMinor(-1234, 'KWD'), Money::ofMinor(PHP_INT_MAX, 'ZAR')] as $money) {
            $json = $serializer->serialize($money, 'json');
            $back = $serializer->deserialize($json, Money::class, 'json');

            self::assertTrue($money->equals($back), $json);
        }

        self::assertSame('{"amount_minor":1050,"currency":"ZAR"}', $serializer->serialize(Money::ofMinor(1050, 'ZAR'), 'json'));
    }

    public function testSupportsOnlyMoney(): void
    {
        $normalizer = new MoneyNormalizer();

        self::assertTrue($normalizer->supportsNormalization(Money::zero('ZAR')));
        self::assertFalse($normalizer->supportsNormalization(new \stdClass()));
        self::assertTrue($normalizer->supportsDenormalization([], Money::class));
        self::assertFalse($normalizer->supportsDenormalization([], \stdClass::class));
        self::assertSame([
            Money::class => true,
        ], $normalizer->getSupportedTypes('json'));
    }

    #[DataProvider('invalid')]
    public function testRefusesAnythingButAnIntegerAmountAndKnownCurrency(mixed $data): void
    {
        $this->expectException(NotNormalizableValueException::class);

        new MoneyNormalizer()->denormalize($data, Money::class);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalid(): iterable
    {
        yield 'not an object' => ['10.50 ZAR'];
        yield 'float amount' => [[
            'amount_minor' => 10.5,
            'currency' => 'ZAR',
        ]];
        yield 'whole float amount' => [[
            'amount_minor' => 10.0,
            'currency' => 'ZAR',
        ]];
        yield 'string amount' => [[
            'amount_minor' => '1050',
            'currency' => 'ZAR',
        ]];
        yield 'missing currency' => [[
            'amount_minor' => 1050,
        ]];
        yield 'missing amount' => [[
            'currency' => 'ZAR',
        ]];
        yield 'extra key' => [[
            'amount_minor' => 1050,
            'currency' => 'ZAR',
            'amount' => '10.50',
        ]];
        yield 'unknown currency' => [[
            'amount_minor' => 1050,
            'currency' => 'XXQ',
        ]];
        yield 'currency not a string' => [[
            'amount_minor' => 1050,
            'currency' => 710,
        ]];
    }
}
