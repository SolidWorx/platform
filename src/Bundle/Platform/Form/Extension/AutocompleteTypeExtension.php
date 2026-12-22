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

use Override;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Turns every dropdown into a searchable tom-select one, by switching on the `autocomplete` option of
 * Symfony UX Autocomplete. Pass `'autocomplete' => false` to keep the browser's own select.
 *
 * The negative priority runs it after UX's own extension, which defaults the option to false.
 */
#[AutoconfigureTag(name: 'form.type_extension', attributes: [
    'priority' => -1,
])]
final class AutocompleteTypeExtension extends AbstractTypeExtension
{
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
        // Expanded choices render radios/checkboxes in a div, which the controller refuses to connect to.
        $resolver->setDefault('autocomplete', static fn (Options $options): bool => $options['expanded'] !== true);
    }
}
