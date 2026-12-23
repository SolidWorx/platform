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

use SolidWorx\Platform\PlatformBundle\Entity\Invitation;
use SolidWorx\Platform\PlatformBundle\Model\UserInterface;
use SolidWorx\Platform\PlatformBundle\Model\UserTenantInterface;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Dispatched after an invitation was accepted and the membership created.
 */
final class InvitationAcceptedEvent extends Event
{
    public function __construct(
        private readonly Invitation $invitation,
        private readonly UserTenantInterface $membership,
        private readonly bool $newUser,
    ) {
    }

    public function getInvitation(): Invitation
    {
        return $this->invitation;
    }

    public function getMembership(): UserTenantInterface
    {
        return $this->membership;
    }

    public function getUser(): UserInterface
    {
        return $this->membership->getUser();
    }

    /**
     * Whether the account was created while accepting.
     */
    public function isNewUser(): bool
    {
        return $this->newUser;
    }
}
