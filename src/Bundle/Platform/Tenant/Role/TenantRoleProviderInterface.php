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

use SolidWorx\Platform\PlatformBundle\Model\TenantInterface;
use Symfony\Component\Uid\Ulid;

/**
 * Tells the platform which roles a tenant has and how they rank.
 *
 * The default implementation, {@see TenantRoles}, reads one list from `platform.multi_tenancy.roles`
 * for every tenant. An application that keeps roles per tenant replaces it by aliasing this
 * interface to its own service. Every role list must start with {@see TenantRole::OWNER}.
 */
interface TenantRoleProviderInterface
{
    /**
     * @return list<string> highest role first, starting with {@see TenantRole::OWNER}
     */
    public function all(TenantInterface | Ulid $tenant): array;

    public function has(TenantInterface | Ulid $tenant, string $role): bool;

    /**
     * The configured role named by a voter attribute suffix or Twig argument, in any case.
     */
    public function find(TenantInterface | Ulid $tenant, string $name): ?string;

    /**
     * Whether `$role` is `$minimum` or any role above it. An unknown role is never enough.
     */
    public function isAtLeast(TenantInterface | Ulid $tenant, string $role, string $minimum): bool;

    /**
     * The role a new member gets when none is chosen.
     */
    public function lowest(TenantInterface | Ulid $tenant): string;

    /**
     * The lowest role that may manage members and invitations.
     */
    public function manager(TenantInterface | Ulid $tenant): string;

    /**
     * The role an owner steps down to when they hand ownership on.
     */
    public function stepDown(TenantInterface | Ulid $tenant): string;

    /**
     * The roles a member holding `$actorRole` may hand out, in invitations and role changes.
     *
     * @return list<string>
     */
    public function assignableBy(TenantInterface | Ulid $tenant, string $actorRole): array;
}
