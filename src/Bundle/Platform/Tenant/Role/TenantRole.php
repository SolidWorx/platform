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

namespace SolidWorx\Platform\PlatformBundle\Tenant\Role;

/**
 * The roles the platform itself knows about.
 *
 * The owner is a built-in role: it is always called `owner` and always comes first in
 * `platform.multi_tenancy.roles`. The rules that keep a tenant from losing its last owner, and
 * the handing over of ownership, are written against it.
 */
final class TenantRole
{
    public const string OWNER = 'owner';
}
