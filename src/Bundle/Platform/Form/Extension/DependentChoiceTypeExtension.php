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
use LogicException;
use Override;
use SolidWorx\Platform\PlatformBundle\Autocomplete\ChoiceCallable;
use SolidWorx\Platform\PlatformBundle\Autocomplete\DependentChoices;
use SolidWorx\Platform\PlatformBundle\Autocomplete\StimulusAttributes;
use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\Form\ChoiceList\ChoiceListInterface;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;
use Symfony\Component\PropertyAccess\PropertyPathInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use function in_array;
use function is_array;
use function is_iterable;
use function is_string;
use function sprintf;

/**
 * Makes a choice field depend on another field of the same form, its parent (a cascading field):
 *
 *  - `depends_on`: the name of the parent field, a sibling added before this one;
 *  - `choice_parent`: a property path or callable giving the parent choice of a choice (the
 *    `depends_on` name by default, so `item.category` for `'depends_on' => 'category'`).
 *
 * Only the choices of the selected parent are offered and accepted: a submitted choice of another
 * parent, or any choice while no parent is selected, is an invalid choice. In the browser, changing
 * or clearing the parent clears this field. A remote (Ajax) field sends the parent value to its
 * endpoint, which {@see EntityAutocompleteTypeExtension} filters on.
 */
final class DependentChoiceTypeExtension extends AbstractTypeExtension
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
            'depends_on' => null,
            'choice_parent' => static fn (Options $options): ?string => is_string($options['depends_on']) ? $options['depends_on'] : null,
        ]);

        $resolver->setAllowedTypes('depends_on', ['null', 'string']);
        $resolver->setAllowedTypes('choice_parent', ['null', 'callable', 'string', PropertyPathInterface::class]);

        $resolver->setInfo('depends_on', 'The name of the field this one depends on: only the choices of its selected value are offered and accepted.');
        $resolver->setInfo('choice_parent', 'A property path or callable giving the parent choice of a choice.');
    }

    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if (! is_string($options['depends_on'])) {
            return;
        }

        $dependsOn = $options['depends_on'];
        $choiceParent = $this->choiceParent($options);

        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event) use ($dependsOn, $choiceParent, $options): void {
            $form = $event->getForm();
            $parentField = $this->parentField($form, $dependsOn);

            if (! $parentField->isSubmitted()) {
                throw new LogicException(sprintf('The "%s" field depends on the "%s" field, which must be added to the form before it.', $form->getName(), $dependsOn));
            }

            $selected = DependentChoices::selectedValues($parentField->getViewData());
            $data = $form->getData();

            foreach (is_iterable($data) ? $data : [$data] as $choice) {
                if ($choice === null) {
                    continue;
                }

                $parentValue = DependentChoices::valueOf($choiceParent($choice), $parentField->getConfig(), $this->propertyAccessor);

                if ($parentValue === null || ! in_array($parentValue, $selected, strict: true)) {
                    $form->addError($this->invalidChoiceError($options));

                    return;
                }
            }
        });
    }

    /**
     * @param FormInterface<mixed> $form
     */
    #[Override]
    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        if (! is_string($options['depends_on'])) {
            return;
        }

        $parentField = $this->parentField($form, $options['depends_on']);
        $values = [
            'depends-on' => $this->parentFieldId($view, $options['depends_on']),
        ];

        if ($form->getConfig()->hasAttribute('autocomplete_url') || ($options['autocomplete_url'] ?? null) !== null) {
            // Remote: the endpoint filters on the parent value, sent in this query parameter.
            $values['parent-parameter'] = DependentChoices::PARENT_PARAMETER;
        } else {
            // Preloaded: every choice is rendered, and the controller only shows the ones of the parent.
            $values['parents'] = $this->parentValues($form, $parentField, $this->choiceParent($options));
        }

        StimulusAttributes::mount($view, $values);
    }

    /**
     * The id of the parent field's element: the one of its view when it is built already, else the
     * one Symfony gives it.
     */
    private function parentFieldId(FormView $view, string $dependsOn): string
    {
        $id = $view->parent?->children[$dependsOn]->vars['id'] ?? null;

        if (is_string($id) && $id !== '') {
            return $id;
        }

        $formId = $view->parent?->vars['id'] ?? null;

        return is_string($formId) && $formId !== '' ? $formId . '_' . $dependsOn : $dependsOn;
    }

    /**
     * The parent value of every choice, keyed by the choice value.
     *
     * @param FormInterface<mixed> $form
     * @param FormInterface<mixed> $parentField
     *
     * @return array<string, string|null>
     */
    private function parentValues(FormInterface $form, FormInterface $parentField, Closure $choiceParent): array
    {
        $choiceList = $form->getConfig()->getAttribute('choice_list');

        if (! $choiceList instanceof ChoiceListInterface) {
            return [];
        }

        $parents = [];

        foreach ($choiceList->getChoices() as $value => $choice) {
            $parents[(string) $value] = DependentChoices::valueOf($choiceParent($choice), $parentField->getConfig(), $this->propertyAccessor);
        }

        return $parents;
    }

    /**
     * The error of a choice the field does not offer: its `invalid_message`, as Symfony reports it.
     *
     * @param array<string, mixed> $options
     */
    private function invalidChoiceError(array $options): FormError
    {
        $message = is_string($options['invalid_message'] ?? null) ? $options['invalid_message'] : 'The selected choice is invalid.';
        $parameters = [];

        foreach (is_array($options['invalid_message_parameters'] ?? null) ? $options['invalid_message_parameters'] : [] as $name => $value) {
            $parameters[(string) $name] = $value;
        }

        return new FormError($this->translator->trans($message, $parameters, 'validators'), $message, $parameters);
    }

    /**
     * @param array<string, mixed> $options
     */
    private function choiceParent(array $options): Closure
    {
        return ChoiceCallable::from($options['choice_parent'], $this->propertyAccessor)
            ?? throw new LogicException('The "choice_parent" option must be set on a field with the "depends_on" option.');
    }

    /**
     * @param FormInterface<mixed> $form
     *
     * @return FormInterface<mixed>
     */
    private function parentField(FormInterface $form, string $dependsOn): FormInterface
    {
        $parent = $form->getParent();

        if (! $parent instanceof FormInterface || ! $parent->has($dependsOn)) {
            throw new LogicException(sprintf('The "%s" field depends on the "%s" field, which its form does not have.', $form->getName(), $dependsOn));
        }

        return $parent->get($dependsOn);
    }
}
