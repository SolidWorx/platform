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

use SolidWorx\Platform\PlatformBundle\Exception\TenantAccessDeniedException;
use SolidWorx\Platform\PlatformBundle\Tenant\Resolver\LockingTenantResolverInterface;
use SolidWorx\Platform\PlatformBundle\Tenant\Resolver\SessionTenantResolver;
use SolidWorx\Platform\PlatformBundle\Tenant\Resolver\TenantResolverInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Establishes the tenant in scope for the main request by walking the resolver chain.
 *
 * Runs after the firewall (default priority) so an authenticated user is available to the
 * access-validation listener. Only the main request is resolved; sub-requests inherit the context.
 *
 * When the winning resolver is a {@see LockingTenantResolverInterface}, the tenant is additionally
 * locked for the request and can no longer be switched.
 *
 * A tenant remembered in the session that the user can no longer enter (their membership was
 * removed, or the app hides the tenant) is forgotten and the next resolver is asked, so the scope
 * guard can offer the user their remaining tenants. Any other refused tenant is a 403, or a 404 with
 * `platform.multi_tenancy.hide_from_non_members`.
 *
 * @see TenantResolverInterface
 */
#[AsEventListener(event: KernelEvents::REQUEST)]
final readonly class TenantRequestListener
{
    /**
     * @param iterable<TenantResolverInterface> $resolvers
     */
    public function __construct(
        #[AutowireIterator(tag: 'platform.tenant_resolver')]
        private iterable $resolvers,
        private TenantContext $tenantContext,
        private TenantLock $tenantLock,
        private TenantSessionStorage $sessionStorage,
        #[Autowire(param: 'solidworx_platform.multi_tenancy.hide_from_non_members')]
        private bool $hideFromNonMembers = false,
    ) {
    }

    public function __invoke(RequestEvent $event): void
    {
        if (! $event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();

        foreach ($this->resolvers as $resolver) {
            $tenantId = $resolver->resolve($request);

            if ($tenantId !== null) {
                try {
                    $this->tenantContext->setTenant($tenantId);
                } catch (TenantAccessDeniedException $exception) {
                    if (! $resolver instanceof SessionTenantResolver) {
                        // Without the refusal as its previous exception: the firewall looks for one there, and
                        // would answer 403 after all.
                        throw $this->hideFromNonMembers ? new NotFoundHttpException() : $exception;
                    }

                    // The veto came before the context committed, so nothing is scoped yet.
                    $this->sessionStorage->clearTenantId();

                    continue;
                }

                // Locked only after the context has committed: the access-validation listener may
                // veto the switch by throwing, and a vetoed tenant must not leave a lock behind.
                if ($resolver instanceof LockingTenantResolverInterface) {
                    $this->tenantLock->lock($tenantId);
                }

                return;
            }
        }
    }
}
