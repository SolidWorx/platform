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

namespace SolidWorx\Platform\PlatformBundle\Tenant\Permission;

/**
 * The permissions the platform checks before it lets someone act on a tenant's members.
 *
 * Ask for them like any other attribute: `isGranted(TenantPermission::INVITE, $tenant)`, or
 * `is_granted('TENANT_INVITE')` in Twig for the tenant in scope. {@see TenantPermissionVoter}
 * answers them from the member's role. An application that keeps custom roles or groups adds a
 * voter of its own, and every place the platform asks changes its answer with it.
 */
final class TenantPermission
{
    /**
     * See the member list.
     */
    public const string MEMBERS_VIEW = 'TENANT_MEMBERS_VIEW';

    /**
     * Change a member's role, deactivate, reactivate or remove them.
     */
    public const string MEMBERS_MANAGE = 'TENANT_MEMBERS_MANAGE';

    /**
     * Invite people, and send again or revoke invitations.
     */
    public const string INVITE = 'TENANT_INVITE';

    /**
     * Hand ownership of the tenant to another member.
     */
    public const string OWNERSHIP_TRANSFER = 'TENANT_OWNERSHIP_TRANSFER';

    /**
     * @var list<string>
     */
    public const array ALL = [
        self::MEMBERS_VIEW,
        self::MEMBERS_MANAGE,
        self::INVITE,
        self::OWNERSHIP_TRANSFER,
    ];
}
