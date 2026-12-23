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

use Override;
use SolidWorx\Platform\PlatformBundle\Model\TenantInterface;
use SolidWorx\Platform\PlatformBundle\Model\UserInterface;
use SolidWorx\Platform\PlatformBundle\Repository\UserTenantRepository;
use SolidWorx\Platform\PlatformBundle\Tenant\Role\TenantRole;
use SolidWorx\Platform\PlatformBundle\Tenant\Role\TenantRoleProviderInterface;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantContext;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use function in_array;

/**
 * Answers the {@see TenantPermission} attributes from the member's role in the tenant:
 *
 * - viewing the member list takes any role;
 * - managing members and inviting take the manager role (`admin` by default) or above;
 * - handing ownership on takes the owner role.
 *
 * The subject is the tenant to check. Without one, the tenant in scope is used. A deactivated
 * member and a user who is not a member are refused.
 *
 * @extends Voter<string, TenantInterface|null>
 */
final class TenantPermissionVoter extends Voter
{
    public function __construct(
        private readonly UserTenantRepository $userTenantRepository,
        private readonly TenantRoleProviderInterface $roles,
        private readonly TenantContext $tenantContext,
    ) {
    }

    #[Override]
    protected function supports(string $attribute, mixed $subject): bool
    {
        return in_array($attribute, TenantPermission::ALL, strict: true)
            && ($subject === null || $subject instanceof TenantInterface);
    }

    #[Override]
    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();

        if (! $user instanceof UserInterface) {
            return false;
        }

        $tenant = $subject ?? $this->tenantContext->getTenantId();

        if ($tenant === null) {
            return false;
        }

        $role = $this->userTenantRepository->findRole($user, $tenant);

        if ($role === null) {
            return false;
        }

        return match ($attribute) {
            TenantPermission::MEMBERS_VIEW => $this->roles->isAtLeast($tenant, $role, $this->roles->lowest($tenant)),
            TenantPermission::MEMBERS_MANAGE, TenantPermission::INVITE => $this->roles->isAtLeast($tenant, $role, $this->roles->manager($tenant)),
            TenantPermission::OWNERSHIP_TRANSFER => $role === TenantRole::OWNER,
            default => false,
        };
    }
}
