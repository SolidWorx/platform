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

use SolidWorx\Platform\LicensingBundle\Client\LicensingClient;
use SolidWorx\Platform\LicensingBundle\Controller\AddonsController;
use SolidWorx\Platform\LicensingBundle\DependencyInjection\LicensingConfiguration;
use SolidWorx\Platform\LicensingBundle\Entitlements;
use SolidWorx\Platform\LicensingBundle\LicenseRefresher;
use SolidWorx\Platform\LicensingBundle\ProductCatalog;
use SolidWorx\Platform\LicensingBundle\ProductRegistry;
use SolidWorx\Platform\LicensingBundle\SolidWorxPlatformLicensingBundle;
use SolidWorx\Platform\LicensingBundle\Store\LicenseStore;
use SolidWorx\Platform\LicensingBundle\SubjectResolver;
use SolidWorx\Platform\LicensingBundle\Token\PublicKeys;
use SolidWorx\Platform\LicensingBundle\Token\TokenVerifier;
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
        ->load(SolidWorxPlatformLicensingBundle::NAMESPACE . '\\', dirname(__DIR__, 2))
        ->exclude(dirname(__DIR__, 2) . '/{DependencyInjection,Resources,Token/Claims.php,Token/PublicKeys.php,Product.php,Client/Exception,Client/CheckoutSession.php,Client/KeyStatus.php,Client/LicenseResponse.php,Client/ProductOffer.php,Store/LicenseState.php,Store/PendingPurchase.php}');

    // Built from config in the extension.
    $services->set(ProductRegistry::class)->arg('$products', []);

    // TokenVerifier, LicensingClient and LicenseStore take %env()% values the app may not be able to resolve yet
    // (e.g. before install). Lazy, so the env resolves on first use, inside Entitlements' try/catch, and building
    // FeatureGate (LicensedFeatureGate -> Entitlements) never throws.
    // An app overrides $publicKeys (e.g. in services_test.php) to use its own test keypair.
    $services->set(TokenVerifier::class)
        ->lazy()
        ->arg('$publicKeys', PublicKeys::LIVE)
        ->arg('$appId', param('solidworx_platform.licensing.app_id'))
        ->arg('$installId', param('solidworx_platform.licensing.install_id'));

    // An app overrides $serviceUrl to point at another licensing service.
    $services->set(LicensingClient::class)
        ->lazy()
        ->arg('$serviceUrl', LicensingConfiguration::SERVICE_URL)
        ->arg('$appId', param('solidworx_platform.licensing.app_id'))
        ->arg('$installId', param('solidworx_platform.licensing.install_id'));

    // Reads the vault directly (FrankenPHP workers resolve %env()% once); memo cleared per request.
    $services->set(LicenseStore::class)
        ->lazy()
        ->arg('$vault', service('secrets.vault'))
        ->arg('$vaultDirectory', param('solidworx_platform.licensing.vault_directory'))
        ->tag('kernel.reset', [
            'method' => 'reset',
        ]);

    $services->set(LicenseRefresher::class)
        ->arg('$requestContext', service('router.request_context'))
        ->arg('$appName', param('solidworx_platform.app.name'))
        ->arg('$subjects', service(SubjectResolver::class)->nullOnInvalid());

    $services->set(AddonsController::class)
        ->arg('$subjects', service(SubjectResolver::class)->nullOnInvalid());

    // ResetInterface is autoconfigured onto kernel.reset (per-request decision memo).
    $services->set(Entitlements::class)
        ->arg('$cacheApp', service('cache.app'));

    $services->set(ProductCatalog::class)
        ->arg('$cacheApp', service('cache.app'));
};
