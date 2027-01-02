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

use Override;
use SolidWorx\Platform\PlatformBundle\SolidWorxPlatformBundle;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Asks for the current password. The page checks it, because it also counts the attempts.
 *
 * @extends AbstractType<mixed>
 */
final class ConfirmAccessType extends AbstractType
{
    public const string PASSWORD = 'password';

    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add(self::PASSWORD, PasswordType::class, [
            'label' => new TranslatableMessage('field.current_password', domain: SolidWorxPlatformBundle::TRANSLATION_DOMAIN),
            'attr' => [
                'autofocus' => true,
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
        $resolver->setDefaults([
            'data_class' => null,
            'csrf_token_id' => 'solidworx_platform_confirm_access',
        ]);
    }
}
