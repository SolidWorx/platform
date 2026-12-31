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

namespace SolidWorx\Platform\PlatformBundle\DependencyInjection\CompilerPass;

use Override;
use SolidWorx\Platform\PlatformBundle\Routing\TenantRouteLoader;
use SolidWorx\Platform\PlatformBundle\Routing\TenantUrlGenerator;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Makes the router generate URLs with {@see TenantUrlGenerator} while a tenant route prefix is set.
 */
final class TenantUrlGeneratorPass implements CompilerPassInterface
{
    #[Override]
    public function process(ContainerBuilder $container): void
    {
        if (! $container->hasDefinition(TenantRouteLoader::class) || ! $container->hasDefinition('router.default')) {
            return;
        }

        $container->getDefinition('router.default')
            ->addMethodCall('setOption', ['generator_class', TenantUrlGenerator::class]);
    }
}
