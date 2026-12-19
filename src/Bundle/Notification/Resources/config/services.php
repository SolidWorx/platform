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

use SolidWorx\Platform\NotificationBundle\Remote\FeedClient;
use SolidWorx\Platform\NotificationBundle\SolidWorxPlatformNotificationBundle;
use SolidWorx\Platform\PlatformBundle\Security\SignedPayloadVerifier;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

return static function (ContainerConfigurator $containerConfigurator): void {
    $services = $containerConfigurator->services();

    $services
        ->defaults()
        ->autoconfigure()
        ->autowire()
        ->private()
    ;

    $services
        ->load(SolidWorxPlatformNotificationBundle::NAMESPACE . '\\', dirname(__DIR__, 2))
        ->exclude(dirname(__DIR__, 2) . '/{DependencyInjection,Resources,Entity,Remote/PublicKeys.php,Remote/FeedException.php,Remote/FeedResponse.php,Remote/SyncResult.php,Scheduler/SyncRemoteNotifications.php,Remote/RemoteNotification.php}');

    $services->set('solidworx_platform.notification.payload_verifier', SignedPayloadVerifier::class)
        // The extension sets $publicKeys from remote.public_keys, falling back to PublicKeys::LIVE.
        ->arg('$publicKeys', []);

    // The remote params are null while remote is disabled; lazy, so building the container never touches them.
    $services->set(FeedClient::class)
        ->lazy()
        ->arg('$verifier', service('solidworx_platform.notification.payload_verifier'))
        ->arg('$url', param('solidworx_platform.notification.remote.url'))
        ->arg('$appId', param('solidworx_platform.notification.remote.app_id'))
        ->arg('$installId', param('solidworx_platform.notification.remote.install_id'));
};
