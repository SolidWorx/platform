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

namespace SolidWorx\Platform\DataGridBundle\Preferences;

/**
 * How much room a grid gives each row.
 */
enum Density: string
{
    case Comfortable = 'comfortable';
    case Compact = 'compact';
}
