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

namespace SolidWorx\Platform\PlatformBundle\SoftDelete;

use DateTimeImmutable;
use SolidWorx\Platform\PlatformBundle\Model\UserInterface;

/**
 * Implemented by entities that are hidden instead of deleted.
 *
 * A soft-deleted entity stays in its table with `deleted_at` set. Gedmo's soft delete filter
 * leaves it out of every query, and it can be restored until it is purged. Use together with
 * {@see SoftDeletableTrait} for the mapping and accessors.
 */
interface SoftDeletableInterface
{
    /**
     * The name of the Doctrine filter that hides soft-deleted rows.
     */
    public const string FILTER = 'soft_delete';

    public function getDeletedAt(): ?DateTimeImmutable;

    /**
     * Who deleted it, or null when nobody was signed in (a command, a worker).
     */
    public function getDeletedBy(): ?UserInterface;

    public function isDeleted(): bool;

    /**
     * Marks the entity deleted at the given time. Call the repository's `remove()` instead: it also
     * records who deleted it and dispatches the event.
     */
    public function markDeleted(DateTimeImmutable $at): void;

    /**
     * Clears the deleted marker. Call the repository's `restore()` instead.
     */
    public function markRestored(): void;
}
