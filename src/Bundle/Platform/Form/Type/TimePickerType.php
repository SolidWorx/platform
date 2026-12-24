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
use DateTimeZone;
use Override;
use SolidWorx\Platform\PlatformBundle\DatePicker\Form\DatePickerContext;
use SolidWorx\Platform\PlatformBundle\DatePicker\Form\TimeTransformer;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;
use function is_array;

/**
 * A clock time, typed in the user's locale on their 12 or 24 hour clock (`3:30 PM`, `15:30`) or
 * picked from a list of times every `step` minutes.
 *
 * The field is a real text input, so it works without JavaScript. Its data is a
 * {@see DateTimeImmutable}:
 *
 * - without `reference_date`, the time on its own: 1 January 1970 at that time, in UTC, with no
 *   timezone conversion (for "opens at 09:00");
 * - with `reference_date`, that time on the reference date in the user's timezone, as a UTC instant
 *   (09:00 in Johannesburg on a given day becomes 07:00 UTC).
 *
 * @extends AbstractType<DateTimeImmutable|null>
 */
final class TimePickerType extends AbstractType
{
    public function __construct(
        private readonly DatePickerContext $context,
    ) {
    }

    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $referenceDate = $options['reference_date'];

        $builder->addViewTransformer(new TimeTransformer(
            $this->context->timeInputPattern(),
            new DateTimeZone('UTC'),
            $this->context->timezone(),
            $referenceDate instanceof DateTimeInterface ? $referenceDate : null,
        ));
    }

    /**
     * @param FormInterface<mixed> $form
     */
    #[Override]
    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $pattern = $this->context->timeInputPattern();

        $view->vars['date_picker'] = [
            'mode' => 'time',
            'timePattern' => $pattern->pattern,
            'am' => $pattern->am,
            'pm' => $pattern->pm,
            'step' => $options['step'],
        ];

        $attr = is_array($view->vars['attr'] ?? null) ? $view->vars['attr'] : [];
        $attr['placeholder'] ??= $pattern->format(15, 30);
        $attr['autocomplete'] ??= 'off';
        $view->vars['attr'] = $attr;
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            // The data is a date object, but the field shows text: never map it as one.
            'data_class' => null,
            'reference_date' => null,
            'step' => 30,
            'invalid_message' => 'solidworx_platform.date_picker.invalid_time',
        ]);

        $resolver->setAllowedTypes('reference_date', ['null', DateTimeInterface::class]);
        $resolver->setAllowedTypes('step', 'int');
        $resolver->setAllowedValues('step', static fn (int $step): bool => $step >= 1 && $step <= 720);
    }

    #[Override]
    public function getParent(): string
    {
        return TextType::class;
    }

    #[Override]
    public function getBlockPrefix(): string
    {
        return 'time_picker';
    }
}
