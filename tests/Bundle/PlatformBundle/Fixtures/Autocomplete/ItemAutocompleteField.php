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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\Autocomplete;

use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\UX\Autocomplete\Form\AsEntityAutocompleteField;
use Symfony\UX\Autocomplete\Form\BaseEntityAutocompleteType;

/**
 * A remote autocomplete of items, grouped by category, with recent and favourite sections.
 *
 * @extends AbstractType<mixed>
 */
#[AsEntityAutocompleteField]
final class ItemAutocompleteField extends AbstractType
{
    public function __construct(
        private readonly ItemSections $sections,
    ) {
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'class' => Item::class,
            'searchable_fields' => ['name'],
            'max_results' => 50,
            'group_by' => 'category.name',
            'choice_color' => 'color',
            'choice_secondary_label' => 'code',
            'recent_choices' => $this->sections->recent(...),
            'favourite_choices' => $this->sections->favourites(...),
        ]);
    }

    #[Override]
    public function getParent(): string
    {
        return BaseEntityAutocompleteType::class;
    }
}
