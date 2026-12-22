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
use SolidWorx\Platform\PlatformBundle\Validator\Constraint\TwoFactorCode;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Validator\Constraints\NotBlank;
use function is_string;

/**
 * @extends AbstractType<mixed>
 */
final class TwoFactorVerifyType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $secret = $options['secret'];

        if (! is_string($secret)) {
            throw new InvalidArgumentException('The "secret" option must be a string.');
        }

        $builder
            // A text field, not a number: about one code in ten starts with 0, and a number drops it
            ->add('code', TextType::class, [
                'label' => new TranslatableMessage('two_factor.setup.verification_code_label', domain: SolidWorxPlatformBundle::TRANSLATION_DOMAIN),
                'required' => true,
                'attr' => [
                    'maxlength' => 6,
                    'inputmode' => 'numeric',
                    'autocomplete' => 'one-time-code',
                    'autofocus' => 'autofocus',
                    'pattern' => '[0-9]*',
                ],
                'constraints' => [
                    new NotBlank(),
                    new TwoFactorCode(secret: $secret),
                ],
            ])
            ->add('secret', HiddenType::class, [
                'data' => $secret,
            ]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('secret');
        $resolver->setAllowedTypes('secret', 'string');
    }
}
