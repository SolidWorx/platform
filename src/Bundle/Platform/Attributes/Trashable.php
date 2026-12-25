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

namespace SolidWorx\Platform\PlatformBundle\Attributes;

use Attribute;
use SolidWorx\Platform\PlatformBundle\SoftDelete\Permission\TrashPermission;

/**
 * Lists a soft-deletable entity in the trash and in `platform:trash:purge`.
 *
 * The entity must implement SoftDeletableInterface. An entity without this attribute is still
 * soft-deleted, but the trash does not list it and the purge command does not delete it.
 *
 * ```php
 * #[Trashable(label: 'client.plural', icon: 'tabler:users', retentionDays: 90)]
 * class Client implements SoftDeletableInterface
 * ```
 *
 * @see \SolidWorx\Platform\PlatformBundle\SoftDelete\SoftDeleteRegistry
 */
#[Attribute(flags: Attribute::TARGET_CLASS)]
final readonly class Trashable
{
    /**
     * @param string $label what the trash calls the type, translated by the application (`Clients`)
     * @param string $icon a `ux_icon()` name
     * @param string $displayProperty the property shown as the name of an item; the id when it has none
     * @param string $restoreAttribute the voter attribute asked before an item is restored
     * @param string $purgeAttribute the voter attribute asked before an item is deleted for good
     * @param int|null $retentionDays days in the trash before `platform:trash:purge` deletes it; null uses `platform.soft_delete.retention_days`
     */
    public function __construct(
        public string $label,
        public string $icon = 'tabler:trash',
        public string $displayProperty = 'name',
        public string $restoreAttribute = TrashPermission::RESTORE,
        public string $purgeAttribute = TrashPermission::PURGE,
        public ?int $retentionDays = null,
    ) {
    }
}
