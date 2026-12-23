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

use SolidWorx\Platform\PlatformBundle\Model\TenantInterface;
use SolidWorx\Platform\PlatformBundle\Tenant\Role\TenantRoleProviderInterface;
use SolidWorx\Platform\PlatformBundle\Tenant\Role\TenantRoles;
use Symfony\Component\Uid\Ulid;

/**
 * A role provider an application could write: the same roles as the default, but every role
 * is a manager. Used to show that swapping the provider changes the platform's decisions.
 */
final readonly class EveryMemberManagesProvider implements TenantRoleProviderInterface
{
    private TenantRoles $inner;

    public function __construct()
    {
        $this->inner = new TenantRoles();
    }

    public function all(TenantInterface | Ulid $tenant): array
    {
        return $this->inner->all($tenant);
    }

    public function has(TenantInterface | Ulid $tenant, string $role): bool
    {
        return $this->inner->has($tenant, $role);
    }

    public function find(TenantInterface | Ulid $tenant, string $name): ?string
    {
        return $this->inner->find($tenant, $name);
    }

    public function isAtLeast(TenantInterface | Ulid $tenant, string $role, string $minimum): bool
    {
        return $this->inner->isAtLeast($tenant, $role, $minimum);
    }

    public function lowest(TenantInterface | Ulid $tenant): string
    {
        return $this->inner->lowest($tenant);
    }

    public function manager(TenantInterface | Ulid $tenant): string
    {
        return $this->inner->lowest($tenant);
    }

    public function stepDown(TenantInterface | Ulid $tenant): string
    {
        return $this->inner->stepDown($tenant);
    }

    public function assignableBy(TenantInterface | Ulid $tenant, string $actorRole): array
    {
        return $this->inner->has($tenant, $actorRole) ? array_values(array_filter($this->inner->all($tenant), static fn (string $role): bool => $role !== 'owner' || $actorRole === 'owner')) : [];
    }
}
