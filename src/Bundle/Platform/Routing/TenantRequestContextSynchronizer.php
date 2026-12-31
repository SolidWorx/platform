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

namespace SolidWorx\Platform\PlatformBundle\Routing;

use SolidWorx\Platform\PlatformBundle\Tenant\Event\TenantSwitchedEvent;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Uid\Ulid;
use function array_diff_key;

/**
 * Keeps the tenant in scope in the router's context, which fills it in on every URL whose route has
 * the tenant parameter. Links need not pass it, and a link made inside `TenantManager::runAs()`
 * points into that tenant.
 *
 * Like {@see \SolidWorx\Platform\PlatformBundle\Tenant\TenantFilterSynchronizer} it runs after the
 * access check, so a refused switch changes nothing.
 *
 * Only registered while `route_prefix` is set.
 */
#[AsEventListener(event: TenantSwitchedEvent::class, priority: 0)]
final readonly class TenantRequestContextSynchronizer
{
    public function __construct(
        private RouterInterface $router,
        #[Autowire(param: 'solidworx_platform.multi_tenancy.route_param')]
        private string $routeParam,
    ) {
    }

    public function __invoke(TenantSwitchedEvent $event): void
    {
        $context = $this->router->getContext();
        $tenantId = $event->getTenantId();

        if ($tenantId instanceof Ulid) {
            $context->setParameter($this->routeParam, (string) $tenantId);

            return;
        }

        $context->setParameters(array_diff_key($context->getParameters(), [
            $this->routeParam => true,
        ]));
    }
}
