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

namespace SolidWorx\Platform\NotificationBundle\Visibility;

use SolidWorx\Platform\NotificationBundle\Enum\Audience;
use SolidWorx\Platform\PlatformBundle\Model\UserInterface;

/**
 * The single place that decides whether a user belongs to an audience; roles plug in here later.
 */
class AudienceResolver
{
    public function includes(Audience $audience, UserInterface $user): bool
    {
        // v1 has a single audience (everyone); overridable so role/permission audiences can plug in later.
        return true;
    }
}
