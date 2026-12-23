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

namespace SolidWorx\Platform\PlatformBundle\Tenant\Event;

use SolidWorx\Platform\PlatformBundle\Model\UserInterface;
use SolidWorx\Platform\PlatformBundle\Model\UserTenantInterface;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Dispatched after a member's role was changed, including by an ownership transfer (once for each
 * of the two members). The membership already holds the new role.
 */
final class MemberRoleChangedEvent extends Event
{
    public function __construct(
        private readonly UserTenantInterface $membership,
        private readonly string $previousRole,
        private readonly ?UserInterface $actor,
    ) {
    }

    public function getMembership(): UserTenantInterface
    {
        return $this->membership;
    }

    public function getPreviousRole(): string
    {
        return $this->previousRole;
    }

    public function getRole(): string
    {
        return $this->membership->getRole();
    }

    /**
     * The member who made the change, null when it did not come from a signed-in member.
     */
    public function getActor(): ?UserInterface
    {
        return $this->actor;
    }
}
