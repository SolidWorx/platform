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

namespace SolidWorx\Platform\PlatformBundle\Tenant;

use Doctrine\ORM\Mapping as ORM;
use SolidWorx\Platform\PlatformBundle\Model\TenantInterface;
use Symfony\Component\Uid\Ulid;

/**
 * Provides the tenant relation and accessors for {@see TenantAwareInterface} entities.
 *
 * The relation targets {@see TenantInterface}, which Doctrine resolves to the configured tenant
 * class, so `getTenant()` returns the app's own tenant entity. The tenant metadata listener names
 * the join column after `platform.multi_tenancy.tenant_column`, indexes it, and makes it lead any
 * composite index it appears in, so consumers only need to `use` this trait.
 */
trait TenantAwareTrait
{
    #[ORM\ManyToOne(targetEntity: TenantInterface::class)]
    #[ORM\JoinColumn(name: 'tenant_id', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
    private ?TenantInterface $tenant = null;

    public function getTenant(): ?TenantInterface
    {
        return $this->tenant;
    }

    public function setTenant(?TenantInterface $tenant): void
    {
        $this->tenant = $tenant;
    }

    public function getTenantId(): ?Ulid
    {
        // A lazy tenant reference already holds its id, so this does not load the tenant.
        return $this->tenant?->getId();
    }
}
