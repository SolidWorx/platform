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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Money\Form;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use SolidWorx\Platform\PlatformBundle\Money\Form\MoneyTransformer;
use SolidWorx\Platform\PlatformBundle\Money\Form\MoneyType;
use SolidWorx\Platform\PlatformBundle\Money\Money;
use Symfony\Component\Form\Test\TypeTestCase;

#[CoversClass(MoneyType::class)]
#[CoversClass(MoneyTransformer::class)]
#[AllowMockObjectsWithoutExpectations]
final class MoneyTypeTest extends TypeTestCase
{
    public function testParsesAnAmountInTheLocaleWithAChosenCurrency(): void
    {
        $form = $this->factory->create(MoneyType::class, null, [
            'locale' => 'de_DE',
        ]);
        $form->submit([
            'amount' => '1.234,50',
            'currency' => 'EUR',
        ]);

        self::assertTrue($form->isSynchronized());
        $data = $form->getData();
        self::assertInstanceOf(Money::class, $data);
        self::assertSame(123450, $data->getAmountMinor());
        self::assertSame('EUR', $data->getCurrency()->getCode());
    }

    public function testParsesAnAmountInAnotherLocale(): void
    {
        $form = $this->factory->create(MoneyType::class, null, [
            'locale' => 'en_US',
        ]);
        $form->submit([
            'amount' => '1,234.50',
            'currency' => 'USD',
        ]);

        $data = $form->getData();
        self::assertInstanceOf(Money::class, $data);
        self::assertSame(123450, $data->getAmountMinor());
    }

    public function testFixedCurrencyHidesTheCurrencyField(): void
    {
        $form = $this->factory->create(MoneyType::class, null, [
            'currency' => 'JPY',
            'locale' => 'en_US',
        ]);

        self::assertFalse($form->has('currency'));

        $form->submit([
            'amount' => '1,500',
        ]);
        $data = $form->getData();
        self::assertInstanceOf(Money::class, $data);
        self::assertSame(1500, $data->getAmountMinor());
        self::assertSame('JPY', $data->getCurrency()->getCode());
        self::assertSame(0, $form->createView()->vars['minor_digits']);
    }

    public function testExistingMoneyIsShownInTheLocale(): void
    {
        $form = $this->factory->create(MoneyType::class, Money::ofMinor(123450, 'EUR'), [
            'locale' => 'de_DE',
        ]);

        self::assertSame('1234,50', $form->get('amount')->getViewData());
        self::assertSame('EUR', $form->get('currency')->getViewData());

        $form = $this->factory->create(MoneyType::class, Money::ofMinor(1234, 'KWD'), [
            'locale' => 'en_US',
            'currency' => 'KWD',
        ]);
        self::assertSame('1.234', $form->get('amount')->getViewData());
    }

    public function testEmptyAmountIsNull(): void
    {
        $form = $this->factory->create(MoneyType::class, null, [
            'locale' => 'en_US',
            'required' => false,
        ]);
        $form->submit([
            'amount' => '',
            'currency' => '',
        ]);

        self::assertTrue($form->isSynchronized());
        self::assertNull($form->getData());
    }

    public function testBadInputIsAValidationError(): void
    {
        $form = $this->factory->create(MoneyType::class, null, [
            'locale' => 'en_US',
        ]);
        $form->submit([
            'amount' => 'abc',
            'currency' => 'USD',
        ]);

        self::assertFalse($form->isSynchronized());
        self::assertSame('solidworx_platform.money.invalid', $form->getTransformationFailure()?->getInvalidMessage());
    }

    public function testTooManyDecimalsIsAValidationErrorNotARounding(): void
    {
        $form = $this->factory->create(MoneyType::class, null, [
            'locale' => 'en_US',
        ]);
        $form->submit([
            'amount' => '1.234',
            'currency' => 'USD',
        ]);

        self::assertFalse($form->isSynchronized());
        self::assertSame('solidworx_platform.money.too_many_decimals', $form->getTransformationFailure()?->getInvalidMessage());
    }

    public function testASeparatorOfAnotherLocaleIsNotGuessed(): void
    {
        $form = $this->factory->create(MoneyType::class, null, [
            'locale' => 'de_DE',
        ]);
        $form->submit([
            'amount' => '1.5',
            'currency' => 'EUR',
        ]);

        self::assertFalse($form->isSynchronized());
    }

    public function testMissingCurrencyIsAValidationError(): void
    {
        $form = $this->factory->create(MoneyType::class, null, [
            'locale' => 'en_US',
            'currencies' => ['USD', 'EUR'],
        ]);
        $form->submit([
            'amount' => '10',
            'currency' => '',
        ]);

        self::assertFalse($form->isSynchronized());
    }

    public function testOnlyTheOfferedCurrenciesAreAccepted(): void
    {
        $form = $this->factory->create(MoneyType::class, null, [
            'locale' => 'en_US',
            'currencies' => ['USD', 'EUR'],
        ]);
        $form->submit([
            'amount' => '10',
            'currency' => 'ZAR',
        ]);

        self::assertFalse($form->isValid());
    }
}
