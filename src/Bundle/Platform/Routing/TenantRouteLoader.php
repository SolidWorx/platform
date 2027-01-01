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

use Override;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\Config\Loader\LoaderResolverInterface;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Routing\RouteCollection;
use function in_array;
use function substr_count;

/**
 * Gives a route a second version under `platform.multi_tenancy.route_prefix`, so a page or endpoint
 * the application does not define itself still carries the tenant in its URL.
 *
 * It does so for the endpoints of Live Components and UX Autocomplete, and for every route with the
 * `tenant_prefix` option. The version without the prefix stays, for pages outside a tenant.
 * {@see TenantUrlGenerator} picks between the two.
 *
 * Only registered while `route_prefix` is set.
 */
#[AsDecorator(decorates: 'routing.loader', onInvalid: ContainerInterface::IGNORE_ON_INVALID_REFERENCE)]
final readonly class TenantRouteLoader implements LoaderInterface
{
    public const string OPTION = 'tenant_prefix';

    /**
     * What the name of the version under the prefix ends in.
     */
    public const string SUFFIX = '.tenant';

    /**
     * The request attribute with the number of path segments the prefix has, for {@see TenantPrefixAccessListener}.
     */
    public const string PREFIX_SEGMENTS = '_tenant_prefix_segments';

    /**
     * Routes of packages that do not know the option.
     */
    private const array PACKAGE_ROUTES = ['ux_live_component', 'ux_autocomplete'];

    public function __construct(
        #[AutowireDecorated]
        private LoaderInterface $inner,
        #[Autowire(param: 'solidworx_platform.multi_tenancy.route_prefix')]
        private string $prefix,
    ) {
    }

    #[Override]
    public function load(mixed $resource, ?string $type = null): mixed
    {
        $routes = $this->inner->load($resource, $type);

        if (! $routes instanceof RouteCollection) {
            return $routes;
        }

        foreach ($routes->all() as $name => $route) {
            if ($route->getOption(self::OPTION) !== true && ! in_array($name, self::PACKAGE_ROUTES, strict: true)) {
                continue;
            }

            $prefixed = clone $route;
            $prefixed->setPath($this->prefix . $route->getPath());
            // The router reports this as the name of the matched route, as it does for a localized one.
            $prefixed->setDefault('_canonical_route', $name);
            $prefixed->setDefault(self::PREFIX_SEGMENTS, substr_count($this->prefix, '/'));

            $routes->add($name . self::SUFFIX, $prefixed, $routes->getPriority($name) ?? 0);
        }

        return $routes;
    }

    #[Override]
    public function supports(mixed $resource, ?string $type = null): bool
    {
        return $this->inner->supports($resource, $type);
    }

    #[Override]
    public function getResolver(): LoaderResolverInterface
    {
        return $this->inner->getResolver();
    }

    #[Override]
    public function setResolver(LoaderResolverInterface $resolver): void
    {
        $this->inner->setResolver($resolver);
    }
}
