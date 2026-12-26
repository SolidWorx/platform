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

use EmailChecker\Adapter\AggregatorAdapter;
use EmailChecker\Adapter\BuiltInAdapter;
use EmailChecker\Adapter\FileAdapter;
use EmailChecker\Constraints\NotThrowawayEmailValidator;
use EmailChecker\EmailChecker;
use Monolog\Processor\ProcessorInterface;
use SolidWorx\Platform\DataGridBundle\Config\DataGridConfiguration;
use SolidWorx\Platform\PlatformBundle\Build\StaticBuilder;
use SolidWorx\Platform\PlatformBundle\Command\BuildCommand;
use SolidWorx\Platform\PlatformBundle\Command\UpdateDisposableDomainsCommand;
use SolidWorx\Platform\PlatformBundle\Controller\Security\Login;
use SolidWorx\Platform\PlatformBundle\Controller\Tenant\OnboardTenant;
use SolidWorx\Platform\PlatformBundle\Controller\Tenant\SelectTenant;
use SolidWorx\Platform\PlatformBundle\Feature\FeatureGate;
use SolidWorx\Platform\PlatformBundle\Feature\NoopFeatureGate;
use SolidWorx\Platform\PlatformBundle\Feature\NullSubscriberResolver;
use SolidWorx\Platform\PlatformBundle\Feature\SubscriberResolver;
use SolidWorx\Platform\PlatformBundle\Security\EmailVerification\EmailVerificationGate;
use SolidWorx\Platform\PlatformBundle\Security\EmailVerification\EmailVerificationGateInterface;
use SolidWorx\Platform\PlatformBundle\Security\Password\PasswordPolicy;
use SolidWorx\Platform\PlatformBundle\Security\Password\PasswordPolicyInterface;
use SolidWorx\Platform\PlatformBundle\SolidWorxPlatformBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\Process\ExecutableFinder;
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

    $exclude = [dirname(__DIR__, 2) . '/{DependencyInjection,Entity,Resources,Tests,Tenant/Event,Doctrine/Filter,Messenger,Security/ResetPassword}'];

    if (! interface_exists(ProcessorInterface::class)) {
        // Monolog is an optional integration. Without it the processor implements an interface that
        // does not exist, which cannot even be reflected — so it has to be kept out of the container
        // rather than registered and removed later.
        $exclude[] = dirname(__DIR__, 2) . '/Logger';
    }

    $services
        ->load(SolidWorxPlatformBundle::NAMESPACE . '\\', dirname(__DIR__, 2))
        ->exclude($exclude);

    // The data grid is off by default, so its bundle is usually not registered. Its section is
    // still described here, so the schema offers `datagrid.enabled` to turn it on.
    $services->set(DataGridConfiguration::class);

    $services->set(Login::class)
        ->tag('controller.service_arguments');

    $services->set(SelectTenant::class)
        ->tag('controller.service_arguments');

    $services->set(OnboardTenant::class)
        ->tag('controller.service_arguments');

    $services->alias(FeatureGate::class, NoopFeatureGate::class);
    $services->alias(SubscriberResolver::class, NullSubscriberResolver::class);
    $services->alias(PasswordPolicyInterface::class, PasswordPolicy::class);
    $services->alias(EmailVerificationGateInterface::class, EmailVerificationGate::class);

    // Disposable / throwaway email detection.
    //
    // The built-in domain list is layered with a supplemental, refreshable file
    // (kept current by the platform:disposable-domains:update command) so that
    // both the vendor baseline and locally tracked domains are matched.
    $blocklistFile = __DIR__ . '/../data/disposable_email_blocklist.conf';

    $services->set(BuiltInAdapter::class);

    $services->set(FileAdapter::class)
        ->args([$blocklistFile]);

    $services->set(AggregatorAdapter::class)
        ->args([[service(BuiltInAdapter::class), service(FileAdapter::class)]]);

    $services->set(EmailChecker::class)
        ->args([service(AggregatorAdapter::class)]);

    // Register the package validator as a service so OUR EmailChecker (with the
    // aggregated list) is injected; otherwise Symfony instantiates it with the
    // built-in list only.
    $services->set(NotThrowawayEmailValidator::class)
        ->args([service(EmailChecker::class)])
        ->tag('validator.constraint_validator');

    $services->set(UpdateDisposableDomainsCommand::class)
        ->arg('$blocklistFile', $blocklistFile);

    // Not in the SolidWorx\Platform namespace tree autoloaded above, so Preflight's own
    // ExecutableFinder dependency needs an explicit registration for autowiring to resolve it.
    $services->set(ExecutableFinder::class);

    $services->set(StaticBuilder::class)
        ->arg('$sourceDir', __DIR__ . '/../build');

    $services->set(BuildCommand::class)
        ->arg('$projectDir', param('kernel.project_dir'))
        ->arg('$buildConfig', param('solidworx_platform.build'));
};
