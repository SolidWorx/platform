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

namespace SolidWorx\Platform\PlatformBundle\Form\Type;

use DateTimeImmutable;
use DateTimeInterface;
use Override;
use SolidWorx\Platform\PlatformBundle\DatePicker\Form\DatePickerContext;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;
use function is_array;

/**
 * A calendar date, typed in the user's locale (`3/9/2026` in `en`, `09.03.2026` in `de`) or picked
 * from an accessible calendar popup whose week starts on the user's week start day.
 *
 * The field is a real text input, so it works without JavaScript. Its data is a
 * {@see DateTimeImmutable} at midnight of the chosen day in the user's timezone; store it as an
 * instant (UTC) or as a date.
 *
 *     $builder->add('dueOn', DatePickerType::class, ['min' => 'today']);
 *
 * `min` and `max` take an instant (read on the day it falls on in the user's timezone) or a string
 * read from the user's "now" (`2026-03-01`, `today`, `+1 year`). They limit the calendar and are
 * checked on the server.
 *
 * @extends AbstractType<DateTimeImmutable|null>
 */
final class DatePickerType extends AbstractType
{
    public function __construct(
        private readonly DatePickerContext $context,
    ) {
    }

    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->addViewTransformer($this->context->dateTransformer());
    }

    /**
     * @param FormInterface<mixed> $form
     */
    #[Override]
    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $view->vars['date_picker'] = [
            'mode' => 'date',
            ...$this->context->calendarValues($options['min'], $options['max']),
        ];

        $attr = is_array($view->vars['attr'] ?? null) ? $view->vars['attr'] : [];
        $attr['placeholder'] ??= $this->context->dateExample();
        $attr['autocomplete'] ??= 'off';
        $view->vars['attr'] = $attr;
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            // The data is a date object, but the field shows text: never map it as one.
            'data_class' => null,
            'min' => null,
            'max' => null,
            'invalid_message' => 'solidworx_platform.date_picker.invalid_date',
        ]);

        $resolver->setAllowedTypes('min', ['null', 'string', DateTimeInterface::class]);
        $resolver->setAllowedTypes('max', ['null', 'string', DateTimeInterface::class]);

        if ($resolver->isDefined('constraints')) {
            $resolver->addNormalizer('constraints', fn (Options $options, mixed $constraints): array => [
                ...(is_array($constraints) ? $constraints : [$constraints]),
                ...$this->context->dayConstraints($options['min'], $options['max']),
            ]);
        }
    }

    #[Override]
    public function getParent(): string
    {
        return TextType::class;
    }

    #[Override]
    public function getBlockPrefix(): string
    {
        return 'date_picker';
    }
}
