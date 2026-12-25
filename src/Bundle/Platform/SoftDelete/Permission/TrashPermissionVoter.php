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

use Override;
use SolidWorx\Platform\PlatformBundle\Model\UserInterface;
use SolidWorx\Platform\PlatformBundle\Repository\UserTenantRepository;
use SolidWorx\Platform\PlatformBundle\SoftDelete\SoftDeletableInterface;
use SolidWorx\Platform\PlatformBundle\Tenant\Role\TenantRoleProviderInterface;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantAwareInterface;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantContext;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use Symfony\Component\Uid\Ulid;
use function in_array;

/**
 * Answers the {@see TrashPermission} attributes: restoring and purging take the manager role
 * (`admin` by default) or above in the tenant of the item, or in the tenant in scope when the item
 * is not tenant-aware or there is no subject.
 *
 * Without multi-tenancy, the `ROLE_ADMIN` role decides. A deactivated member and a user who is not a
 * member of the tenant are refused.
 *
 * @extends Voter<string, SoftDeletableInterface|null>
 */
final class TrashPermissionVoter extends Voter
{
    public function __construct(
        private readonly ?UserTenantRepository $userTenantRepository = null,
        private readonly ?TenantRoleProviderInterface $roles = null,
        private readonly ?TenantContext $tenantContext = null,
    ) {
    }

    #[Override]
    protected function supports(string $attribute, mixed $subject): bool
    {
        return in_array($attribute, TrashPermission::ALL, strict: true)
            && ($subject === null || $subject instanceof SoftDeletableInterface);
    }

    #[Override]
    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();

        if (! $user instanceof UserInterface) {
            return false;
        }

        if (! $this->userTenantRepository instanceof UserTenantRepository || ! $this->roles instanceof TenantRoleProviderInterface || ! $this->tenantContext instanceof TenantContext) {
            return in_array('ROLE_ADMIN', $token->getRoleNames(), strict: true);
        }

        $tenant = $subject instanceof TenantAwareInterface ? $subject->getTenantId() : null;
        $tenant ??= $this->tenantContext->getTenantId();

        if (! $tenant instanceof Ulid) {
            return false;
        }

        $role = $this->userTenantRepository->findRole($user, $tenant);

        return $role !== null && $this->roles->isAtLeast($tenant, $role, $this->roles->manager($tenant));
    }
}
