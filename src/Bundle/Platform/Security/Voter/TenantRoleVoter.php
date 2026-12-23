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

namespace SolidWorx\Platform\PlatformBundle\Security\Voter;

use Override;
use SolidWorx\Platform\PlatformBundle\Model\TenantInterface;
use SolidWorx\Platform\PlatformBundle\Model\UserInterface;
use SolidWorx\Platform\PlatformBundle\Repository\UserTenantRepository;
use SolidWorx\Platform\PlatformBundle\Tenant\Role\TenantRoleProviderInterface;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantContext;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use function str_starts_with;
use function strlen;
use function strtoupper;
use function substr;

/**
 * Grants `TENANT_ROLE_<ROLE>` when the authenticated user holds that role in the tenant, or a role
 * above it: `TENANT_ROLE_ADMIN` is granted to admins and owners, `TENANT_ROLE_MEMBER` to everyone.
 *
 * The subject is the tenant to check. Without one, the tenant in scope is used. A deactivated
 * member, a user who is not a member, and an attribute naming a role that is not configured are
 * all refused.
 *
 * @extends Voter<string, TenantInterface|null>
 */
final class TenantRoleVoter extends Voter
{
    public const string PREFIX = 'TENANT_ROLE_';

    public function __construct(
        private readonly UserTenantRepository $userTenantRepository,
        private readonly TenantRoleProviderInterface $roles,
        private readonly TenantContext $tenantContext,
    ) {
    }

    /**
     * The attribute that asks for a role, e.g. `TENANT_ROLE_ADMIN`.
     */
    public static function attributeFor(string $role): string
    {
        return self::PREFIX . strtoupper($role);
    }

    #[Override]
    protected function supports(string $attribute, mixed $subject): bool
    {
        return str_starts_with($attribute, self::PREFIX)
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

        $required = $this->roles->find($tenant, substr($attribute, strlen(self::PREFIX)));

        if ($required === null) {
            return false;
        }

        $role = $this->userTenantRepository->findRole($user, $tenant);

        return $role !== null && $this->roles->isAtLeast($tenant, $role, $required);
    }
}
