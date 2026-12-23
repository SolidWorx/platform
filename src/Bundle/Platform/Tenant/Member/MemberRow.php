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

namespace SolidWorx\Platform\PlatformBundle\Tenant\Member;

use SolidWorx\Platform\PlatformBundle\Model\UserTenantInterface;

/**
 * One row of the members table: a membership and what the signed-in member may do to it.
 */
final readonly class MemberRow
{
    /**
     * @param list<string> $assignableRoles the roles the signed-in member can give this one; empty
     *                                      when they cannot change its role
     */
    public function __construct(
        public UserTenantInterface $membership,
        public bool $isSelf,
        public array $assignableRoles,
        public bool $canDeactivate,
        public bool $canReactivate,
        public bool $canRemove,
        public bool $canTransferOwnership,
        public bool $canLeave,
    ) {
    }

    public function hasActions(): bool
    {
        return $this->assignableRoles !== []
            || $this->canDeactivate
            || $this->canReactivate
            || $this->canRemove
            || $this->canTransferOwnership
            || $this->canLeave;
    }
}
