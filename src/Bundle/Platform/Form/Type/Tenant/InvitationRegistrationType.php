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

namespace SolidWorx\Platform\PlatformBundle\Form\Type\Tenant;

use Override;
use SolidWorx\Platform\PlatformBundle\Security\Password\PasswordPolicyInterface;
use SolidWorx\Platform\PlatformBundle\SolidWorxPlatformBundle;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * The minimal sign-up a person gets when they accept an invitation without an account: a name and a
 * password held to the {@see PasswordPolicyInterface}. The email address is the one invited, and is
 * not asked for.
 *
 * @extends AbstractType<mixed>
 */
final class InvitationRegistrationType extends AbstractType
{
    public const string FIRST_NAME = 'firstName';

    public const string LAST_NAME = 'lastName';

    public const string PASSWORD = 'password';

    public function __construct(
        private readonly PasswordPolicyInterface $passwordPolicy,
    ) {
    }

    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add(self::FIRST_NAME, TextType::class, [
                'label' => new TranslatableMessage('field.first_name', domain: SolidWorxPlatformBundle::TRANSLATION_DOMAIN),
                'constraints' => [new NotBlank(), new Length(max: 45)],
                'attr' => [
                    'autofocus' => true,
                    'autocomplete' => 'given-name',
                ],
            ])
            ->add(self::LAST_NAME, TextType::class, [
                'label' => new TranslatableMessage('field.last_name', domain: SolidWorxPlatformBundle::TRANSLATION_DOMAIN),
                'constraints' => [new NotBlank(), new Length(max: 45)],
                'attr' => [
                    'autocomplete' => 'family-name',
                ],
            ])
            ->add(self::PASSWORD, RepeatedType::class, [
                'type' => PasswordType::class,
                'invalid_message' => 'solidworx_platform.password.mismatch',
                'first_options' => [
                    'label' => new TranslatableMessage('field.password', domain: SolidWorxPlatformBundle::TRANSLATION_DOMAIN),
                    'attr' => [
                        'autocomplete' => 'new-password',
                    ],
                ],
                'second_options' => [
                    'label' => new TranslatableMessage('field.repeat_new_password', domain: SolidWorxPlatformBundle::TRANSLATION_DOMAIN),
                    'attr' => [
                        'autocomplete' => 'new-password',
                    ],
                ],
                'constraints' => $this->passwordPolicy->constraints(),
            ]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => null,
            'csrf_token_id' => 'solidworx_platform_invitation_register',
        ]);
    }
}
