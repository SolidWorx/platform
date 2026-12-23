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
 * Dispatched after an invitation email was sent, for a new invitation and for a resend alike.
 */
final class InvitationSentEvent extends Event
{
    public function __construct(
        private readonly Invitation $invitation,
        private readonly bool $resent = false,
    ) {
    }

    public function getInvitation(): Invitation
    {
        return $this->invitation;
    }

    public function isResent(): bool
    {
        return $this->resent;
    }
}
