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

namespace SolidWorx\Platform\PlatformBundle\Form\Type\Security;

use EmailChecker\Constraints\NotThrowawayEmail;
use Override;
use SolidWorx\Platform\PlatformBundle\Security\Password\PasswordPolicyInterface;
use SolidWorx\Platform\PlatformBundle\Security\Registration\Registration;
use SolidWorx\Platform\PlatformBundle\SolidWorxPlatformBundle;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Timezone;

/**
 * Sign-up: a name, an address and a password held to the {@see PasswordPolicyInterface}.
 *
 * It never says that an address is taken. Whoever owns it is told by email.
 *
 * @extends AbstractType<Registration>
 */
final class RegistrationType extends AbstractType
{
    public function __construct(
        private readonly PasswordPolicyInterface $passwordPolicy,
    ) {
    }

    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('firstName', TextType::class, [
                'label' => new TranslatableMessage('field.first_name', domain: SolidWorxPlatformBundle::TRANSLATION_DOMAIN),
                'empty_data' => '',
                'constraints' => [new NotBlank(), new Length(max: 45)],
                'attr' => [
                    'autofocus' => true,
                    'autocomplete' => 'given-name',
                ],
            ])
            ->add('lastName', TextType::class, [
                'label' => new TranslatableMessage('field.last_name', domain: SolidWorxPlatformBundle::TRANSLATION_DOMAIN),
                'empty_data' => '',
                'constraints' => [new NotBlank(), new Length(max: 45)],
                'attr' => [
                    'autocomplete' => 'family-name',
                ],
            ])
            ->add('email', EmailType::class, [
                'label' => new TranslatableMessage('field.email_address', domain: SolidWorxPlatformBundle::TRANSLATION_DOMAIN),
                'empty_data' => '',
                'constraints' => [
                    new NotBlank(message: 'solidworx_platform.email.required'),
                    new Email(message: 'solidworx_platform.email.invalid', mode: Email::VALIDATION_MODE_STRICT),
                    new NotThrowawayEmail(message: 'solidworx_platform.email.disposable'),
                    new Length(max: 180),
                ],
                'attr' => [
                    'autocomplete' => 'email',
                ],
            ])
            ->add('plainPassword', PasswordType::class, [
                'label' => new TranslatableMessage('field.password', domain: SolidWorxPlatformBundle::TRANSLATION_DOMAIN),
                'empty_data' => '',
                'constraints' => $this->passwordPolicy->constraints(),
                'attr' => [
                    'autocomplete' => 'new-password',
                ],
            ])
            // Empty unless the page fills it in, see the documentation.
            ->add('timezone', HiddenType::class, [
                'required' => false,
                'constraints' => [new Timezone()],
                'error_bubbling' => false,
            ]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Registration::class,
            'csrf_token_id' => 'solidworx_platform_registration',
        ]);
    }
}
