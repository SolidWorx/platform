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

use SolidWorx\Platform\PlatformBundle\Model\TenantInterface;
use SolidWorx\Platform\PlatformBundle\Model\UserInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;

/**
 * Asks the security voters whether a given user holds a {@see TenantPermission} in a tenant.
 *
 * The managers act for an explicit user rather than the signed-in one, so they cannot use the
 * request's authorization checker. This builds a token for that user and asks the same voters.
 */
final readonly class TenantPermissionChecker
{
    public function __construct(
        private AccessDecisionManagerInterface $accessDecisionManager,
    ) {
    }

    public function isGranted(UserInterface $user, string $permission, TenantInterface $tenant): bool
    {
        return $this->accessDecisionManager->decide(new ActorToken($user), [$permission], $tenant);
    }
}
