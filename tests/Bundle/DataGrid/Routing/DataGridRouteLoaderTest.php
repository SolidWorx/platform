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

namespace SolidWorx\Platform\Tests\Bundle\DataGrid\Routing;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\DataGridBundle\Controller\SaveGridPreferencesController;
use SolidWorx\Platform\DataGridBundle\Routing\DataGridRouteLoader;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Routing\Loader\ContainerLoader;
use function array_keys;
use function iterator_to_array;

#[CoversClass(DataGridRouteLoader::class)]
final class DataGridRouteLoaderTest extends TestCase
{
    public function testThePreferencesRouteOnlyExistsWhenPreferencesAreEnabled(): void
    {
        $this->assertSame([], array_keys(iterator_to_array(new DataGridRouteLoader(preferences: false)->loadRoutes())));

        $route = new DataGridRouteLoader(preferences: true)->loadRoutes()->get(SaveGridPreferencesController::ROUTE);

        $this->assertNotNull($route);
        $this->assertSame('/datagrid/preferences/{grid}', $route->getPath());
        $this->assertSame(['POST'], $route->getMethods());
        $this->assertSame(SaveGridPreferencesController::class, $route->getDefault('_controller'));
    }

    /**
     * The resource the platform kernel imports, read the way Symfony reads a `service` import.
     */
    public function testTheKernelImportResolvesToTheLoader(): void
    {
        $container = new ContainerBuilder();
        $container->set(DataGridRouteLoader::class, new DataGridRouteLoader(preferences: true));

        $routes = new ContainerLoader($container)->load(DataGridRouteLoader::class . '::loadRoutes', 'service');

        $this->assertSame([SaveGridPreferencesController::ROUTE], array_keys(iterator_to_array($routes)));
    }
}
