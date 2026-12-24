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

use SolidWorx\Platform\DataGridBundle\Controller\CappedBulkActionController;
use SolidWorx\Platform\DataGridBundle\Grid\DataGridRegistry;
use SolidWorx\Platform\DataGridBundle\SolidWorxPlatformDataGridBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $containerConfigurator): void {
    $services = $containerConfigurator->services();

    $services
        ->defaults()
        ->autoconfigure()
        ->autowire()
        ->private()
    ;

    $services
        ->load(SolidWorxPlatformDataGridBundle::NAMESPACE . '\\', dirname(__DIR__, 2))
        ->exclude(dirname(__DIR__, 2) . '/{Attribute,Column/IconColumn.php,Config,DataProvider/KeysetCursor.php,DataProvider/KeysetDataProvider.php,DependencyInjection,Exception,Resources,templates}');

    // The locator argument is supplied by DataGridRegistryPass at compile time,
    // so there is nothing for the autowirer to resolve here.
    $services->set(DataGridRegistry::class)
        ->autowire(autowired: false);

    $services->set(CappedBulkActionController::class)
        ->decorate('datatables.controller.ajax_bulk')
        ->tag('controller.service_arguments')
        ->public();

};
