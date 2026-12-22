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

use InvalidArgumentException;
use Override;
use SolidWorx\Platform\PlatformBundle\SolidWorxPlatformBundle;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\NotBlank;
use function is_string;

/**
 * @extends AbstractType<mixed>
 */
final class LoginType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $usernameParameter = $options['username_parameter'];
        $passwordParameter = $options['password_parameter'];

        if (! is_string($usernameParameter) || ! is_string($passwordParameter)) {
            throw new InvalidArgumentException('The "username_parameter" and "password_parameter" options must be strings.');
        }

        $builder
            ->add($usernameParameter, EmailType::class, [
                'label' => new TranslatableMessage('field.email_address', domain: SolidWorxPlatformBundle::TRANSLATION_DOMAIN),
                'placeholder' => new TranslatableMessage('field.email_placeholder', domain: SolidWorxPlatformBundle::TRANSLATION_DOMAIN),
                'required' => true,
                'attr' => [
                    'autofocus' => true,
                    'autocomplete' => 'username',
                ],
                'constraints' => [
                    new NotBlank(),
                    new Email(
                        mode: Email::VALIDATION_MODE_STRICT,
                    ),
                ],
            ]);

        $builder->add($passwordParameter, PasswordType::class, [
            'label' => new TranslatableMessage('field.password', domain: SolidWorxPlatformBundle::TRANSLATION_DOMAIN),
            'required' => true,
            'attr' => [
                'autocomplete' => 'current-password',
            ],
            'constraints' => [
                new NotBlank(),
            ],
        ]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('username_parameter');
        $resolver->setRequired('password_parameter');
        $resolver->setAllowedTypes('username_parameter', 'string');
        $resolver->setAllowedTypes('password_parameter', 'string');
    }
}
