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

namespace SolidWorx\Platform\PlatformBundle\Form\Type\Profile;

use Override;
use SolidWorx\Platform\PlatformBundle\Model\UserPreferencesAwareInterface;
use SolidWorx\Platform\PlatformBundle\Preferences\PreferenceDefinition;
use SolidWorx\Platform\PlatformBundle\Preferences\PreferencesRegistry;
use SolidWorx\Platform\PlatformBundle\Preferences\PreferenceType;
use SolidWorx\Platform\PlatformBundle\Preferences\UserPreferences;
use SolidWorx\Platform\PlatformBundle\SolidWorxPlatformBundle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\LocaleType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\TimezoneType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormTypeInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Validator\Constraint;
use function in_array;

/**
 * The form behind the profile "Preferences" page: the user's timezone and locale, then one field
 * for every preference an application registered with {@see PreferencesRegistry}.
 *
 * The registered fields live in a `preferences` child form. They are not mapped to the user; when
 * the form is submitted and valid they are written through {@see UserPreferences}, so a preference
 * left empty is removed and falls back to its default.
 *
 * @extends AbstractType<UserPreferencesAwareInterface>
 */
final class PreferencesType extends AbstractType
{
    /**
     * The only group of the user's constraints this form validates.
     */
    public const string VALIDATION_GROUP = 'preferences';

    /**
     * @param class-string $userClass The class configured under `platform.models.user`
     * @param list<string> $enabledLocales `framework.enabled_locales`; empty offers every locale
     */
    public function __construct(
        private readonly PreferencesRegistry $registry,
        private readonly UserPreferences $userPreferences,
        #[Autowire(param: 'solidworx_platform.models.user')]
        private readonly string $userClass,
        #[Autowire(param: 'kernel.enabled_locales')]
        private readonly array $enabledLocales = [],
    ) {
    }

    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $enabledLocales = $this->enabledLocales;

        $builder
            ->add('timezone', TimezoneType::class, [
                'label' => new TranslatableMessage('preferences.timezone.label', domain: SolidWorxPlatformBundle::TRANSLATION_DOMAIN),
                'required' => false,
                'placeholder' => new TranslatableMessage('preferences.timezone.placeholder', domain: SolidWorxPlatformBundle::TRANSLATION_DOMAIN),
                'help' => new TranslatableMessage('preferences.timezone.help', domain: SolidWorxPlatformBundle::TRANSLATION_DOMAIN),
            ])
            ->add('locale', LocaleType::class, [
                'label' => new TranslatableMessage('preferences.locale.label', domain: SolidWorxPlatformBundle::TRANSLATION_DOMAIN),
                'required' => false,
                'placeholder' => new TranslatableMessage('preferences.locale.placeholder', domain: SolidWorxPlatformBundle::TRANSLATION_DOMAIN),
                'choice_filter' => $enabledLocales === [] ? null : static fn (?string $locale): bool => $locale !== null && in_array($locale, $enabledLocales, strict: true),
            ])
        ;

        $user = $options['data'] ?? null;
        $group = $builder->create('preferences', FormType::class, [
            'mapped' => false,
            'label' => false,
            'inherit_data' => false,
            // The registered fields' constraints are in the default group.
            'validation_groups' => [Constraint::DEFAULT_GROUP],
        ]);

        foreach ($this->registry->all() as $key => $definition) {
            $group->add($key, $definition->formType ?? self::fieldFor($definition), self::fieldOptions($definition, $user instanceof UserPreferencesAwareInterface ? $this->userPreferences->get($user, $key) : $definition->default));
        }

        $builder->add($group);

        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event): void {
            $form = $event->getForm();
            $user = $event->getData();

            if (! $form->isValid() || ! $user instanceof UserPreferencesAwareInterface) {
                return;
            }

            foreach ($this->registry->all() as $key => $definition) {
                $value = $form->get('preferences')->get($key)->getData();

                // An unchecked box submits false, which is a real answer; only "nothing" resets.
                $this->userPreferences->set($user, $key, $value === '' ? null : $definition->coerce($value));
            }
        });
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => $this->userClass,
            // Not the user's own rules: a missing name or a blocked email address is nothing this
            // page can fix. `false` would also let an unknown timezone through.
            'validation_groups' => [self::VALIDATION_GROUP],
        ]);
    }

    /**
     * @return class-string<FormTypeInterface<mixed>>
     */
    private static function fieldFor(PreferenceDefinition $definition): string
    {
        return match ($definition->type) {
            PreferenceType::Bool => CheckboxType::class,
            PreferenceType::Int => IntegerType::class,
            PreferenceType::Choice => ChoiceType::class,
            PreferenceType::String => TextType::class,
        };
    }

    /**
     * @return array<string, mixed>
     */
    private static function fieldOptions(PreferenceDefinition $definition, bool | int | string | null $current): array
    {
        $options = [
            'label' => $definition->label,
            'help' => $definition->help,
            'mapped' => false,
            'required' => false,
            'data' => $current,
        ];

        if ($definition->type === PreferenceType::Choice) {
            $options['choices'] = $definition->choices;
            $options['required'] = true;
        }

        return $definition->formOptions + $options;
    }
}
