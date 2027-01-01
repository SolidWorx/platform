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

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Http\Firewall\AccessListener;
use function array_map;
use function array_slice;
use function explode;
use function implode;
use function is_array;
use function is_int;
use function rawurldecode;
use function strlen;
use function substr;

/**
 * Applies the `access_control` rules for a page to its version under the tenant prefix as well.
 *
 * {@see TenantRouteLoader} serves `/add-ons` at `/workspaces/{tenant}/add-ons` too, which a rule for
 * `^/add-ons` does not match. Symfony has already checked the address as it is. This checks the same
 * request again as if it came without the prefix, so a rule for either address keeps people out.
 *
 * Runs right after the firewall (8), which has signed the user in by then.
 *
 * Only registered while `route_prefix` is set.
 */
#[AsEventListener(event: KernelEvents::REQUEST, priority: 7)]
final readonly class TenantPrefixAccessListener
{
    public function __construct(
        #[Autowire(service: 'security.access_listener')]
        private AccessListener $accessListener,
    ) {
    }

    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();
        $segments = $request->attributes->get(TenantRouteLoader::PREFIX_SEGMENTS);

        if (! $event->isMainRequest() || ! is_int($segments)) {
            return;
        }

        $this->forgetSegments($request);

        $withoutPrefix = $this->withoutPrefix($request, $segments);

        if ($this->accessListener->supports($withoutPrefix) !== false) {
            $this->accessListener->authenticate(new RequestEvent($event->getKernel(), $withoutPrefix, $event->getRequestType()));
        }
    }

    private function withoutPrefix(Request $request, int $segments): Request
    {
        $path = $request->getPathInfo();
        [$address, $query] = [...explode('?', $request->getRequestUri(), 2), null];

        // Decoded first, as the router does: "/workspaces%2F{tenant}/reports" is the same page to it.
        $segmentsAfterPrefix = array_slice(explode('/', rawurldecode($path)), $segments + 1);

        // What is before the path, such as "/index.php", stays.
        $address = substr((string) $address, 0, strlen((string) $address) - strlen($path))
            . '/' . implode('/', array_map(rawurlencode(...), $segmentsAfterPrefix));

        return $request->duplicate(server: [
            ...$request->server->all(),
            'REQUEST_URI' => $query === null ? $address : $address . '?' . $query,
        ]);
    }

    /**
     * The route parameters are used to link to the same page again, where this would end up in the URL.
     */
    private function forgetSegments(Request $request): void
    {
        $request->attributes->remove(TenantRouteLoader::PREFIX_SEGMENTS);
        $parameters = $request->attributes->get('_route_params');

        if (is_array($parameters)) {
            unset($parameters[TenantRouteLoader::PREFIX_SEGMENTS]);
            $request->attributes->set('_route_params', $parameters);
        }
    }
}
