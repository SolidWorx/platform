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

namespace SolidWorx\Platform\PlatformBundle\SoftDelete\Permission;

/**
 * The permissions the trash asks before it lets someone act on a soft-deleted item.
 *
 * They are the defaults of every registered type. {@see TrashPermissionVoter} answers them from the
 * member's role. Name an attribute of your own on a type to put its own voter in charge instead.
 */
final class TrashPermission
{
    /**
     * Restore a soft-deleted item.
     */
    public const string RESTORE = 'TRASH_RESTORE';

    /**
     * Delete a soft-deleted item for good.
     */
    public const string PURGE = 'TRASH_PURGE';

    /**
     * @var list<string>
     */
    public const array ALL = [
        self::RESTORE,
        self::PURGE,
    ];
}
