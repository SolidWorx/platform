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

use EmailChecker\Constraints\NotThrowawayEmail;
use Override;
use SolidWorx\Platform\PlatformBundle\SolidWorxPlatformBundle;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Asks for the new address. It is not bound to the user, whose address only changes once it is confirmed.
 *
 * @extends AbstractType<mixed>
 */
final class ChangeEmailType extends AbstractType
{
    public const string EMAIL = 'email';

    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add(self::EMAIL, EmailType::class, [
            'label' => new TranslatableMessage('change_email.new_address', domain: SolidWorxPlatformBundle::TRANSLATION_DOMAIN),
            'help' => new TranslatableMessage('profile.email_help', domain: SolidWorxPlatformBundle::TRANSLATION_DOMAIN),
            'attr' => [
                'autofocus' => true,
                'autocomplete' => 'email',
            ],
            'constraints' => [
                new NotBlank(message: 'solidworx_platform.email.required'),
                new Email(message: 'solidworx_platform.email.invalid', mode: Email::VALIDATION_MODE_STRICT),
                new NotThrowawayEmail(message: 'solidworx_platform.email.disposable'),
                new Length(max: 180),
            ],
        ]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => null,
            'csrf_token_id' => 'solidworx_platform_change_email',
        ]);
    }
}
