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
 * How the user wants clock times shown: `3:30 PM` or `15:30`.
 */
enum TimeFormat: string
{
    case Hours12 = '12';
    case Hours24 = '24';
}
