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

namespace SolidWorx\Platform\PlatformBundle\Exception;

/**
 * The action would leave a tenant without an owner: the last owner cannot be demoted, deactivated,
 * removed or leave. Hand ownership to another member first.
 */
final class LastOwnerException extends MemberException
{
    public function __construct()
    {
        parent::__construct('A tenant needs at least one active owner.', 'members.error.last_owner');
    }
}
