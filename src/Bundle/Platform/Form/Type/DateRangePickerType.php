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

use DateTimeInterface;
use Override;
use SolidWorx\Platform\PlatformBundle\DatePicker\DateRange;
use SolidWorx\Platform\PlatformBundle\DatePicker\DateRangePreset;
use SolidWorx\Platform\PlatformBundle\DatePicker\DateRangePresetInterface;
use SolidWorx\Platform\PlatformBundle\DatePicker\Form\DatePickerContext;
use SolidWorx\Platform\PlatformBundle\DatePicker\Form\DateRangeTransformer;
use SolidWorx\Platform\PlatformBundle\SolidWorxPlatformBundle;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Translation\TranslatableMessage;
use function is_array;

/**
 * A run of whole days, typed as a start and an end date in the user's locale, picked on a calendar
 * popup, or chosen from presets such as "This week" (worked out in the user's timezone, with weeks
 * starting on their week start day).
 *
 * The field is two real text inputs, `start` and `end`, so it works without JavaScript. Its data is
 * a {@see DateRange} in the user's timezone: query stored instants with `startsAt()` and
 * `endsBefore()`.
 *
 *     $builder->add('period', DateRangePickerType::class, [
 *         'presets' => [DateRangePreset::ThisMonth, DateRangePreset::LastMonth],
 *     ]);
 *
 * `presets` defaults to {@see DateRangePreset::defaults()}; pass `[]` for none. `min` and `max`
 * work as in {@see DatePickerType}.
 *
 * @extends AbstractType<DateRange|null>
 */
final class DateRangePickerType extends AbstractType
{
    public function __construct(
        private readonly DatePickerContext $context,
    ) {
    }

    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $constraints = $this->context->dayConstraints($options['min'], $options['max']);

        foreach ([
            'start' => 'date_picker.start_date',
            'end' => 'date_picker.end_date',
        ] as $name => $label) {
            $builder->add($name, TextType::class, ($constraints === [] ? [] : [
                'constraints' => $constraints,
            ]) + [
                'label' => new TranslatableMessage($label, domain: SolidWorxPlatformBundle::TRANSLATION_DOMAIN),
                'required' => $options['required'],
                'disabled' => $options['disabled'],
                'error_bubbling' => true,
                'invalid_message' => 'solidworx_platform.date_picker.invalid_date',
                'attr' => [
                    'placeholder' => $this->context->dateExample(),
                    'autocomplete' => 'off',
                ],
            ]);

            $builder->get($name)->addViewTransformer($this->context->dateTransformer());
        }

        $builder->addViewTransformer(new DateRangeTransformer($this->context->timezone()));
    }

    /**
     * @param FormInterface<mixed> $form
     */
    #[Override]
    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $now = $this->context->now();
        $weekStart = $this->context->weekStart();
        $presets = [];

        foreach (is_array($options['presets']) ? $options['presets'] : [] as $preset) {
            if (! $preset instanceof DateRangePresetInterface) {
                continue;
            }

            $range = $preset->resolve($now, $weekStart);

            $presets[] = [
                'key' => $preset->getKey(),
                'label' => $preset->getLabel(),
                'start' => $range->start->format('Y-m-d'),
                'end' => $range->end->format('Y-m-d'),
            ];
        }

        $view->vars['date_picker'] = [
            'mode' => 'range',
            ...$this->context->calendarValues($options['min'], $options['max']),
        ];
        $view->vars['presets'] = $presets;
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            // The data is a date object, but the field shows text: never map it as one.
            'data_class' => null,
            'presets' => DateRangePreset::defaults(),
            'min' => null,
            'max' => null,
            'compound' => true,
            'error_bubbling' => false,
            'invalid_message' => 'solidworx_platform.date_picker.invalid_range',
        ]);

        $resolver->setAllowedTypes('presets', DateRangePresetInterface::class . '[]');
        $resolver->setAllowedTypes('min', ['null', 'string', DateTimeInterface::class]);
        $resolver->setAllowedTypes('max', ['null', 'string', DateTimeInterface::class]);
    }

    #[Override]
    public function getBlockPrefix(): string
    {
        return 'date_range_picker';
    }
}
