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

namespace SolidWorx\Platform\PlatformBundle\Twig\Runtime;

use SolidWorx\Platform\PlatformBundle\Model\TenantInterface;
use SolidWorx\Platform\PlatformBundle\Security\Voter\TenantRoleVoter;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Twig\Extension\RuntimeExtensionInterface;

/**
 * `is_tenant_role('admin')`: whether the signed-in user holds that role in the tenant in scope, or a
 * role above it. Pass a tenant as the second argument to ask about another one.
 *
 * It asks the authorization checker rather than a tenancy service, so a template that uses it keeps
 * rendering, and answers false, when multi-tenancy is switched off.
 */
final readonly class TenantRoleRuntime implements RuntimeExtensionInterface
{
    public function __construct(
        private AuthorizationCheckerInterface $authorizationChecker,
    ) {
    }

    public function isRole(string $role, ?TenantInterface $tenant = null): bool
    {
        return $this->authorizationChecker->isGranted(TenantRoleVoter::attributeFor($role), $tenant);
    }
}
