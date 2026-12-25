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
use Symfony\Component\Uid\Ulid;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Dispatched after an entity was deleted for real: purged from the trash, past its retention, or
 * removed with `forceRemove()`. The row is gone, so the event carries what identified it.
 */
final class EntityPurgedEvent extends Event
{
    /**
     * @param class-string $entityClass
     * @param array<mixed> $identifier
     */
    public function __construct(
        private readonly string $entityClass,
        private readonly array $identifier,
        private readonly ?Ulid $tenantId,
        private readonly ?UserInterface $actor,
    ) {
    }

    /**
     * @return class-string
     */
    public function getEntityClass(): string
    {
        return $this->entityClass;
    }

    /**
     * The identifier values, by field name.
     *
     * @return array<mixed>
     */
    public function getIdentifier(): array
    {
        return $this->identifier;
    }

    public function getTenantId(): ?Ulid
    {
        return $this->tenantId;
    }

    /**
     * Who purged it, or null for the purge command and other unattended work.
     */
    public function getActor(): ?UserInterface
    {
        return $this->actor;
    }
}
