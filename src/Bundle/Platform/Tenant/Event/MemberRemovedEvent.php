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

use SolidWorx\Platform\PlatformBundle\Model\TenantInterface;
use SolidWorx\Platform\PlatformBundle\Model\UserInterface;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Dispatched after a member was removed from a tenant, or left it. The membership row is gone, so
 * the event carries what it said.
 */
final class MemberRemovedEvent extends Event
{
    public function __construct(
        private readonly TenantInterface $tenant,
        private readonly UserInterface $user,
        private readonly string $role,
        private readonly ?UserInterface $actor,
    ) {
    }

    public function getTenant(): TenantInterface
    {
        return $this->tenant;
    }

    public function getUser(): UserInterface
    {
        return $this->user;
    }

    /**
     * The role the member held when they were removed.
     */
    public function getRole(): string
    {
        return $this->role;
    }

    /**
     * Who removed them. The member themselves when they left.
     */
    public function getActor(): ?UserInterface
    {
        return $this->actor;
    }

    public function hasLeft(): bool
    {
        return $this->actor?->getId()->equals($this->user->getId()) === true;
    }
}
