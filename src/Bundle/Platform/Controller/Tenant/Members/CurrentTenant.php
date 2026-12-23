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

namespace SolidWorx\Platform\PlatformBundle\Controller\Tenant\Members;

use SolidWorx\Platform\PlatformBundle\Model\TenantInterface;
use SolidWorx\Platform\PlatformBundle\Repository\TenantRepository;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantContext;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Uid\Ulid;

/**
 * The tenant in scope, which every members and invitation action works inside. Nothing it acts on is
 * looked up by a bare id: it is always looked up in this tenant.
 */
final readonly class CurrentTenant
{
    public function __construct(
        private TenantContext $tenantContext,
        private TenantRepository $tenantRepository,
    ) {
    }

    public function get(): TenantInterface
    {
        $tenantId = $this->tenantContext->getTenantId();
        $tenant = $tenantId instanceof Ulid ? $this->tenantRepository->find($tenantId) : null;

        if (! $tenant instanceof TenantInterface) {
            throw new NotFoundHttpException('No workspace is selected.');
        }

        return $tenant;
    }
}
