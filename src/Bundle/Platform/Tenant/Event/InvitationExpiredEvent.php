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
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Dispatched once when an invitation that nobody accepted is marked as expired, with its tenant in
 * scope. One that is sent again and expires again is announced again.
 */
final class InvitationExpiredEvent extends Event
{
    public function __construct(
        private readonly Invitation $invitation,
    ) {
    }

    public function getInvitation(): Invitation
    {
        return $this->invitation;
    }
}
