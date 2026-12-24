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

namespace SolidWorx\Platform\DataGridBundle\Routing;

use SolidWorx\Platform\DataGridBundle\Controller\SaveGridPreferencesController;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

/**
 * The data grid's own routes, next to upstream's `/datatables/ajax/*`. The platform kernel imports
 * it when the grid is on; an endpoint only exists while its feature is.
 */
#[AutoconfigureTag(name: 'routing.route_loader')]
final readonly class DataGridRouteLoader
{
    public function __construct(
        #[Autowire(param: 'solidworx_platform_datagrid.preferences.enabled')]
        private bool $preferences,
    ) {
    }

    public function loadRoutes(): RouteCollection
    {
        $routes = new RouteCollection();

        if ($this->preferences) {
            $routes->add(SaveGridPreferencesController::ROUTE, new Route(
                path: SaveGridPreferencesController::PATH,
                defaults: [
                    '_controller' => SaveGridPreferencesController::class,
                ],
                requirements: [
                    'grid' => '[a-z0-9_]+',
                ],
                methods: ['POST'],
            ));
        }

        return $routes;
    }
}
