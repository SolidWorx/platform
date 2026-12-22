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

use Locale;
use Override;
use SolidWorx\Platform\PlatformBundle\Money\Currency;
use SolidWorx\Platform\PlatformBundle\Money\Money;
use SolidWorx\Platform\PlatformBundle\Money\MoneyParser;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Webmozart\Assert\Assert;
use function array_map;
use function is_string;

/**
 * Edits a {@see \SolidWorx\Platform\PlatformBundle\Money\Money}: an amount typed in the conventions
 * of the user's locale and, unless the `currency` option fixes it, a choice of currency.
 *
 *     $builder->add('price', MoneyType::class);                          // amount and currency choice
 *     $builder->add('price', MoneyType::class, ['currency' => 'ZAR']);   // amount only
 *
 * The amount is parsed from text to an exact number of minor units. It is never cast to a float,
 * and more decimals than the currency has (1.234 ZAR) is a validation error rather than a rounding.
 * An empty amount gives `null`.
 * @extends AbstractType<array{amount: string, currency: string}>
 */
/**
 * @extends AbstractType<Money>
 */
final class MoneyType extends AbstractType
{
    public function __construct(
        private readonly MoneyParser $parser = new MoneyParser(),
    ) {
    }

    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $fixed = $options['currency'];
        $currencies = $options['currencies'];
        $locale = $options['locale'];
        $amountAttr = $options['amount_attr'];
        $required = (bool) $options['required'];

        Assert::nullOrIsInstanceOf($fixed, Currency::class);
        Assert::isArray($currencies);
        Assert::allIsInstanceOf($currencies, Currency::class);
        Assert::string($locale);
        Assert::isArray($amountAttr);

        $builder->add('amount', TextType::class, [
            'label' => false,
            'required' => $required,
            'attr' => [
                'inputmode' => 'decimal',
                'autocomplete' => 'off',
            ] + $amountAttr,
        ]);

        if (! $fixed instanceof Currency) {
            $choices = [];
            foreach ($currencies as $currency) {
                $choices[$currency->getCode() . ' - ' . $currency->getName()] = $currency->getCode();
            }

            $builder->add('currency', ChoiceType::class, [
                'label' => false,
                'required' => $required,
                'choices' => $choices,
                'placeholder' => $required ? false : '',
            ]);
        }

        $builder->addViewTransformer(new MoneyTransformer($this->parser, $locale, $fixed));
    }

    /**
     * @param FormInterface<mixed> $form
     */
    #[Override]
    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $view->vars['currency'] = $options['currency'] instanceof Currency ? $options['currency']->getCode() : null;
        $view->vars['minor_digits'] = $options['currency'] instanceof Currency ? $options['currency']->getMinorDigits() : null;
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'compound' => true,
            'data_class' => null,
            'currency' => null,
            'currencies' => static fn (Options $options): array => Currency::all(),
            'locale' => static fn (): string => Locale::getDefault(),
            'amount_attr' => [],
            'invalid_message' => 'solidworx_platform.money.invalid',
        ]);

        $resolver->setAllowedTypes('currency', ['null', 'string', Currency::class]);
        $resolver->setAllowedTypes('currencies', 'array');
        $resolver->setAllowedTypes('locale', 'string');
        $resolver->setAllowedTypes('amount_attr', 'array');

        $resolver->setNormalizer('currency', static fn (Options $options, mixed $value): ?Currency => $value instanceof Currency || is_string($value) ? Currency::of($value) : null);
        $resolver->setNormalizer('currencies', static function (Options $options, mixed $value): array {
            Assert::isArray($value);

            return array_map(static function (mixed $currency): Currency {
                Assert::true($currency instanceof Currency || is_string($currency));

                return Currency::of($currency);
            }, $value);
        });
    }

    #[Override]
    public function getBlockPrefix(): string
    {
        return 'platform_money';
    }
}
