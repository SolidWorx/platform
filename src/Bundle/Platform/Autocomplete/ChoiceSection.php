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

namespace SolidWorx\Platform\PlatformBundle\Autocomplete;

/**
 * The leading sections an autocomplete can show above its normal groups, in the order they are shown.
 */
enum ChoiceSection: string
{
    case Recent = 'recent';
    case Favourites = 'favourites';

    public function translationKey(): string
    {
        return match ($this) {
            self::Recent => 'autocomplete.recent',
            self::Favourites => 'autocomplete.favourites',
        };
    }
}
