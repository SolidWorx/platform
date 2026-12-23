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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures;

use SolidWorx\Platform\PlatformBundle\Repository\UserTenantRepository;
use SolidWorx\Platform\PlatformBundle\Tenant\Permission\TenantPermissionChecker;
use SolidWorx\Platform\PlatformBundle\Tenant\Permission\TenantPermissionVoter;
use SolidWorx\Platform\PlatformBundle\Tenant\Role\TenantRoleProviderInterface;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantContext;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManager;

/**
 * Builds the permission services the way the container does: the real voter on top of a role provider.
 */
final class TenantPermissions
{
    public static function decisionManager(UserTenantRepository $memberships, TenantRoleProviderInterface $roles, ?TenantContext $context = null): AccessDecisionManager
    {
        return new AccessDecisionManager([
            new TenantPermissionVoter($memberships, $roles, $context ?? new TenantContext(new EventDispatcher())),
        ]);
    }

    public static function checker(UserTenantRepository $memberships, TenantRoleProviderInterface $roles): TenantPermissionChecker
    {
        return new TenantPermissionChecker(self::decisionManager($memberships, $roles));
    }
}
