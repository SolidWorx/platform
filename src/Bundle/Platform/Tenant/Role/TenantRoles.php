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

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use function array_filter;
use function array_search;
use function array_values;
use function count;
use function in_array;
use function min;
use function strtolower;

/**
 * The ordered list of roles a member can hold in a tenant, `platform.multi_tenancy.roles`.
 *
 * The order is the ranking: the first role is the highest, the last the lowest. "At least this
 * role" therefore means "this role or any role listed before it". A role stored on a membership
 * that is no longer in the list (the config changed) ranks below every configured role, so it never
 * grants anything.
 */
final readonly class TenantRoles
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
    public function all(): array
    {
        return $this->roles;
    }

    public function has(string $role): bool
    {
        return in_array($role, $this->roles, strict: true);
    }

    /**
     * The role that owns a tenant: the first one, and the only one that can hand ownership on.
     */
    public function highest(): string
    {
        return $this->roles[0];
    }

    /**
     * The role a new member gets when none is chosen: the last one.
     */
    public function lowest(): string
    {
        return $this->roles[count($this->roles) - 1];
    }

    /**
     * The lowest role that may manage members, invitations and roles: the second one, or the only
     * one when a single role is configured.
     */
    public function manager(): string
    {
        return $this->roles[min(1, count($this->roles) - 1)];
    }

    /**
     * The role an owner steps down to when they hand ownership on.
     */
    public function stepDown(): string
    {
        return $this->manager();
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
    public function isAtLeast(string $role, string $minimum): bool
    {
        return $this->has($role) && $this->has($minimum) && $this->rank($role) <= $this->rank($minimum);
    }

    /**
     * The configured role named by a voter attribute suffix or Twig argument, in any case.
     */
    public function find(string $name): ?string
    {
        $name = strtolower($name);

        return array_find($this->roles, static fn (string $role): bool => strtolower($role) === $name);
    }

    /**
     * The roles a member holding `$actorRole` may hand out. Only the highest role can assign the
     * highest role; everyone else gives out roles below their own.
     *
     * @return list<string>
     */
    public function assignableBy(string $actorRole): array
    {
        if (! $this->isAtLeast($actorRole, $this->manager())) {
            return [];
        }

        if ($actorRole === $this->highest()) {
            return $this->roles;
        }

        return array_values(array_filter(
            $this->roles,
            fn (string $role): bool => $role !== $this->highest(),
        ));
    }
}
