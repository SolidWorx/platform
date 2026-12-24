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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\Autocomplete;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Override;
use SolidWorx\Platform\PlatformBundle\Form\Extension\AutocompleteTypeExtension;
use SolidWorx\Platform\PlatformBundle\Form\Extension\DependentChoiceTypeExtension;
use SolidWorx\Platform\PlatformBundle\Form\Extension\EntityAutocompleteTypeExtension;
use SolidWorx\Platform\PlatformBundle\Form\Extension\GroupedAutocompleteTypeExtension;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Translation\PlatformTranslator;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\Bundle;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\UX\Autocomplete\AutocompleteBundle;
use function dirname;
use function sys_get_temp_dir;

/**
 * Boots Symfony UX Autocomplete with the platform's autocomplete form extensions and an in-memory
 * SQLite database of {@see Item}s and {@see Category}s, so the tests read the results of the real
 * autocomplete endpoint.
 */
final class AutocompleteTestKernel extends Kernel
{
    use MicroKernelTrait;

    public const string FORM_FACTORY = 'test.autocomplete.form_factory';

    public const string ENTITY_MANAGER = 'test.autocomplete.entity_manager';

    public function __construct()
    {
        parent::__construct('test', debug: false);
    }

    /**
     * @return iterable<Bundle>
     */
    #[Override]
    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new DoctrineBundle();
        yield new AutocompleteBundle();
    }

    #[Override]
    public function getCacheDir(): string
    {
        return sys_get_temp_dir() . '/solidworx_autocomplete_test/cache';
    }

    #[Override]
    public function getBuildDir(): string
    {
        return $this->getCacheDir();
    }

    #[Override]
    public function getLogDir(): string
    {
        return sys_get_temp_dir() . '/solidworx_autocomplete_test/log';
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'autocomplete-test',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => false,
            'csrf_protection' => false,
            'form' => true,
            'default_locale' => 'en',
            'translator' => [
                'paths' => PlatformTranslator::directories(),
                'fallbacks' => ['en'],
            ],
            'router' => [
                'utf8' => true,
            ],
        ]);

        $container->extension('doctrine', [
            'dbal' => [
                'url' => 'sqlite:///:memory:',
            ],
            'orm' => [
                'mappings' => [
                    'AutocompleteFixtures' => [
                        'type' => 'attribute',
                        'is_bundle' => false,
                        'dir' => __DIR__,
                        'prefix' => __NAMESPACE__,
                    ],
                ],
            ],
        ]);

        $services = $container->services()
            ->defaults()
            ->autowire()
            ->autoconfigure();

        $services->set(AutocompleteTypeExtension::class);
        $services->set(GroupedAutocompleteTypeExtension::class);
        $services->set(DependentChoiceTypeExtension::class);
        $services->set(EntityAutocompleteTypeExtension::class);
        $services->set(ItemAutocompleteField::class);
        $services->set(DependentItemAutocompleteField::class);
        $services->set(ItemSections::class)->public();

        $services->alias(self::FORM_FACTORY, 'form.factory')->public();
        $services->alias(self::ENTITY_MANAGER, 'doctrine.orm.entity_manager')->public();
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import(dirname(__DIR__, 5) . '/vendor/symfony/ux-autocomplete/config/routes.php')->prefix('/autocomplete');
    }
}
