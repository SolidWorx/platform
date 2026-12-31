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

namespace SolidWorx\Platform\PlatformBundle\Form\Extension;

use Closure;
use Override;
use SolidWorx\Platform\PlatformBundle\Autocomplete\ChoiceCallable;
use SolidWorx\Platform\PlatformBundle\Autocomplete\ChoiceRenderData;
use SolidWorx\Platform\PlatformBundle\Autocomplete\ChoiceSection;
use SolidWorx\Platform\PlatformBundle\Autocomplete\ChoiceSections;
use SolidWorx\Platform\PlatformBundle\Autocomplete\StimulusAttributes;
use SolidWorx\Platform\PlatformBundle\SolidWorxPlatformBundle;
use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;
use Symfony\Component\PropertyAccess\PropertyPathInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Traversable;
use function count;
use function in_array;
use function is_array;
use function is_callable;
use function is_int;
use function is_iterable;
use function is_string;

/**
 * Adds grouped-autocomplete options to every choice field (and so to entity fields and to the
 * `#[AsEntityAutocompleteField]` types of Symfony UX Autocomplete):
 *
 *  - `recent_choices` / `favourite_choices`: leading "Recent" and "Favourites" sections, each an
 *    iterable of choices or a callable returning one. See {@see ChoiceSections} for their order and
 *    how a choice that is in several of them is listed once;
 *  - `choice_color`: a property path or callable giving a choice's colour, drawn as a dot;
 *  - `choice_secondary_label`: a property path or callable giving a secondary label, such as a code.
 *
 * The sections are built on `group_by` and `preferred_choices`, which Symfony renders and UX
 * Autocomplete's endpoint returns, so they work for preloaded and for remote (Ajax) fields alike.
 */
final class GroupedAutocompleteTypeExtension extends AbstractTypeExtension
{
    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly PropertyAccessorInterface $propertyAccessor,
    ) {
    }

    /**
     * @return list<class-string>
     */
    #[Override]
    public static function getExtendedTypes(): iterable
    {
        return [ChoiceType::class];
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'recent_choices' => null,
            'favourite_choices' => null,
            'choice_color' => null,
            'choice_secondary_label' => null,
            'duplicate_preferred_choices' => static fn (Options $options): bool => self::sections($options)->isEmpty(),
        ]);

        $resolver->setAllowedTypes('recent_choices', ['null', 'array', Traversable::class, 'callable']);
        $resolver->setAllowedTypes('favourite_choices', ['null', 'array', Traversable::class, 'callable']);
        $resolver->setAllowedTypes('choice_color', ['null', 'callable', 'string', PropertyPathInterface::class]);
        $resolver->setAllowedTypes('choice_secondary_label', ['null', 'callable', 'string', PropertyPathInterface::class]);

        $resolver->setInfo('recent_choices', 'The choices to list first, under "Recent": an iterable of choices or a callable returning one.');
        $resolver->setInfo('favourite_choices', 'The choices to list after the recent ones, under "Favourites": an iterable of choices or a callable returning one.');

        // Resolve the provider callables once, so the sections are the same for every option that reads them.
        $resolver->setNormalizer('recent_choices', static fn (Options $options, mixed $recent): ChoiceSections => ChoiceSections::from($recent, $options['favourite_choices']));
        $resolver->addNormalizer('group_by', $this->normalizeGroupBy(...));
        $resolver->addNormalizer('preferred_choices', $this->normalizePreferredChoices(...));
        $resolver->addNormalizer('choice_attr', $this->normalizeChoiceAttr(...));
    }

    /**
     * @param FormInterface<mixed> $form
     */
    #[Override]
    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $sections = self::sections($options);

        // The sections replace the separator Symfony draws below the preferred choices.
        if (! $sections->isEmpty()) {
            $view->vars['separator'] = null;
        }

        if (($options['autocomplete'] ?? false) !== true) {
            return;
        }

        if (! $sections->isEmpty() || ! $this->renderData($options)->isEmpty()) {
            StimulusAttributes::mount($view);
        }
    }

    /**
     * @param array<string, mixed>|Options<array<string, mixed>> $options
     */
    public static function sections(array | Options $options): ChoiceSections
    {
        $sections = $options['recent_choices'] ?? null;

        return $sections instanceof ChoiceSections ? $sections : ChoiceSections::from(recent: null, favourites: null);
    }

    /**
     * @param array<string, mixed>|Options<array<string, mixed>> $options
     */
    public function renderData(array | Options $options): ChoiceRenderData
    {
        return ChoiceRenderData::fromOptions($options['choice_color'] ?? null, $options['choice_secondary_label'] ?? null, $this->propertyAccessor);
    }

    /**
     * @param Options<array<string, mixed>> $options
     */
    private function normalizeGroupBy(Options $options, mixed $groupBy): mixed
    {
        $sections = self::sections($options);

        if ($sections->isEmpty()) {
            return $groupBy;
        }

        $inner = ChoiceCallable::from($groupBy, $this->propertyAccessor);
        $labels = [];

        // The labels are translated here: entity fields do not translate their group labels.
        foreach (ChoiceSection::cases() as $section) {
            $labels[$section->value] = $this->translator->trans($section->translationKey(), domain: SolidWorxPlatformBundle::TRANSLATION_DOMAIN);
        }

        return static function (mixed $choice, mixed $key = null, mixed $value = null) use ($sections, $labels, $inner): mixed {
            $section = $sections->sectionOf($choice);

            if ($section instanceof ChoiceSection) {
                return $labels[$section->value];
            }

            return $inner instanceof Closure ? $inner($choice, $key, $value) : null;
        };
    }

    /**
     * Lists the sections first. An array keeps working with UX Autocomplete's endpoint, which orders
     * the preferred entities first in its query; a callable or a property path only works for
     * preloaded choices.
     */
    /**
     * @param Options<array<string, mixed>> $options
     */
    private function normalizePreferredChoices(Options $options, mixed $preferred): mixed
    {
        $sections = self::sections($options);

        if ($sections->isEmpty()) {
            return $preferred;
        }

        $preferred = ChoiceCallable::unwrap($preferred);

        if (is_iterable($preferred) && ! is_callable($preferred)) {
            $choices = $sections->choices();

            foreach ($preferred as $choice) {
                if (! in_array($choice, $choices, strict: true)) {
                    $choices[] = $choice;
                }
            }

            return $choices;
        }

        $inner = ChoiceCallable::from($preferred, $this->propertyAccessor);
        $offset = count($sections->choices());

        return static function (mixed $choice, mixed $key = null, mixed $value = null) use ($sections, $inner, $offset): int | false {
            $position = $sections->positionOf($choice);

            if ($position !== false) {
                return $position;
            }

            return $inner instanceof Closure && $inner($choice, $key, $value) === true ? $offset : false;
        };
    }

    /**
     * @param Options<array<string, mixed>> $options
     */
    private function normalizeChoiceAttr(Options $options, mixed $choiceAttr): mixed
    {
        $renderData = $this->renderData($options);

        if ($renderData->isEmpty()) {
            return $choiceAttr;
        }

        $inner = is_array($choiceAttr) ? null : ChoiceCallable::from($choiceAttr, $this->propertyAccessor);

        return static function (mixed $choice, mixed $key = null, mixed $value = null) use ($renderData, $choiceAttr, $inner): array {
            $attr = $inner instanceof Closure ? $inner($choice, $key, $value) : (is_array($choiceAttr) && (is_int($key) || is_string($key)) ? ($choiceAttr[$key] ?? []) : []);
            $attr = is_array($attr) ? $attr : [];

            foreach ($renderData->for($choice, $key, $value) as $name => $data) {
                $attr[$name === ChoiceRenderData::COLOR ? 'data-color' : 'data-secondary-label'] = $data;
            }

            return $attr;
        };
    }
}
