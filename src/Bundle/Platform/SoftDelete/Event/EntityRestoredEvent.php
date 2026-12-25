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

namespace SolidWorx\Platform\PlatformBundle\SoftDelete\Event;

use SolidWorx\Platform\PlatformBundle\Model\UserInterface;
use SolidWorx\Platform\PlatformBundle\SoftDelete\SoftDeletableInterface;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Dispatched after a soft-deleted entity was restored and the change was flushed.
 */
final class EntityRestoredEvent extends Event
{
    public function __construct(
        private readonly SoftDeletableInterface $entity,
        private readonly ?UserInterface $actor,
    ) {
    }

    public function getEntity(): SoftDeletableInterface
    {
        return $this->entity;
    }

    /**
     * Who restored it, or null when nobody was signed in.
     */
    public function getActor(): ?UserInterface
    {
        return $this->actor;
    }
}
