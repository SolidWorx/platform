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
use Psr\Log\LoggerInterface;
use Symfony\Component\Routing\Generator\CompiledUrlGenerator;
use Symfony\Component\Routing\RequestContext;
use function array_all;
use function array_diff;

/**
 * Generates the version of a route under the tenant prefix when the tenant is known: passed as a
 * parameter, or in scope and so in the router's context ({@see TenantRequestContextSynchronizer}).
 *
 * The router creates it itself, from its `generator_class` option.
 */
final class TenantUrlGenerator extends CompiledUrlGenerator
{
    /**
     * @param array<string, array{list<string>, array<string, mixed>, array<mixed>, array<mixed>, array<mixed>, array<mixed>, array<mixed>}> $tenantRoutes The compiled routes: variables, defaults, and the rest of what the dumper wrote
     */
    public function __construct(
        private readonly array $tenantRoutes,
        RequestContext $context,
        ?LoggerInterface $logger = null,
        ?string $defaultLocale = null,
    ) {
        parent::__construct($tenantRoutes, $context, $logger, $defaultLocale);
    }

    /**
     * @param array<mixed> $parameters
     */
    #[Override]
    public function generate(string $name, array $parameters = [], int $referenceType = self::ABSOLUTE_PATH): string
    {
        $prefixed = $name . TenantRouteLoader::SUFFIX;

        if (($this->tenantRoutes[$prefixed][1]['_canonical_route'] ?? null) === $name) {
            $prefixVariables = array_diff($this->tenantRoutes[$prefixed][0], $this->tenantRoutes[$name][0] ?? []);

            if (array_all($prefixVariables, fn (string $variable): bool => isset($parameters[$variable]) || $this->context->hasParameter($variable))) {
                $name = $prefixed;
            }
        }

        return parent::generate($name, $parameters, $referenceType);
    }
}
