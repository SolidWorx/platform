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

namespace SolidWorx\Platform\PlatformBundle\Preferences;

/**
 * The value type of a preference. Stored values are coerced to it on read, so a value saved as
 * `"1"` or `1` by an older version of the app still comes back as a `bool`.
 */
enum PreferenceType: string
{
    case String = 'string';
    case Bool = 'bool';
    case Int = 'int';

    /**
     * A string limited to the definition's choices.
     */
    case Choice = 'choice';
}
