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
 * Dispatched after a member was deactivated: they keep their membership but can no longer enter the
 * tenant.
 */
final class MemberDeactivatedEvent extends Event
{
    public function __construct(
        private readonly UserTenantInterface $membership,
        private readonly ?UserInterface $actor,
    ) {
    }

    public function getMembership(): UserTenantInterface
    {
        return $this->membership;
    }

    public function getActor(): ?UserInterface
    {
        return $this->actor;
    }
}
