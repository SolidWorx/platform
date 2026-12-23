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

namespace SolidWorx\Platform\PlatformBundle\Tenant\Role;

use Override;
use SolidWorx\Platform\PlatformBundle\Model\TenantInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Uid\Ulid;
use function array_filter;
use function array_search;
use function array_values;
use function count;
use function in_array;
use function min;
use function strtolower;

/**
 * The default {@see TenantRoleProviderInterface}: the ordered list of roles in
 * `platform.multi_tenancy.roles`, the same for every tenant. The list starts with the built-in
 * {@see TenantRole::OWNER}.
 *
 * The order is the ranking: the first role is the highest, the last the lowest. "At least this
 * role" therefore means "this role or any role listed before it". A role stored on a membership
 * that is no longer in the list (the config changed) ranks below every configured role, so it never
 * grants anything.
 */
final readonly class TenantRoles implements TenantRoleProviderInterface
{
    /**
     * @var list<string>
     */
    private array $roles;

    /**
     * @param list<string> $roles
     */
    public function __construct(
        #[Autowire(param: 'solidworx_platform.multi_tenancy.roles')]
        array $roles = ['owner', 'admin', 'member'],
    ) {
        $this->roles = array_values($roles);
    }

    /**
     * @return list<string> highest role first
     */
    #[Override]
    public function all(TenantInterface | Ulid $tenant): array
    {
        return $this->roles;
    }

    #[Override]
    public function has(TenantInterface | Ulid $tenant, string $role): bool
    {
        return in_array($role, $this->roles, strict: true);
    }

    /**
     * The role a new member gets when none is chosen: the last one.
     */
    #[Override]
    public function lowest(TenantInterface | Ulid $tenant): string
    {
        return $this->roles[count($this->roles) - 1];
    }

    /**
     * The lowest role that may manage members, invitations and roles: the second one, or the only
     * one when a single role is configured.
     */
    #[Override]
    public function manager(TenantInterface | Ulid $tenant): string
    {
        return $this->roles[min(1, count($this->roles) - 1)];
    }

    /**
     * The role an owner steps down to when they hand ownership on.
     */
    #[Override]
    public function stepDown(TenantInterface | Ulid $tenant): string
    {
        return $this->manager($tenant);
    }

    /**
     * Position in the ranking, 0 being the highest. Unknown roles rank last of all.
     */
    public function rank(string $role): int
    {
        $position = array_search($role, $this->roles, strict: true);

        return $position === false ? count($this->roles) : $position;
    }

    /**
     * Whether `$role` is `$minimum` or any role above it. An unknown role is never enough.
     */
    #[Override]
    public function isAtLeast(TenantInterface | Ulid $tenant, string $role, string $minimum): bool
    {
        return $this->has($tenant, $role) && $this->has($tenant, $minimum) && $this->rank($role) <= $this->rank($minimum);
    }

    /**
     * The configured role named by a voter attribute suffix or Twig argument, in any case.
     */
    #[Override]
    public function find(TenantInterface | Ulid $tenant, string $name): ?string
    {
        $name = strtolower($name);

        return array_find($this->roles, static fn (string $role): bool => strtolower($role) === $name);
    }

    /**
     * The roles a member holding `$actorRole` may hand out. Only an owner can hand out the owner
     * role; everyone else gives out the roles below it.
     *
     * @return list<string>
     */
    #[Override]
    public function assignableBy(TenantInterface | Ulid $tenant, string $actorRole): array
    {
        if (! $this->isAtLeast($tenant, $actorRole, $this->manager($tenant))) {
            return [];
        }

        if ($actorRole === TenantRole::OWNER) {
            return $this->roles;
        }

        return array_values(array_filter(
            $this->roles,
            fn (string $role): bool => $role !== TenantRole::OWNER,
        ));
    }
}
