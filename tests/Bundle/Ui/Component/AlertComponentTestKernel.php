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

namespace SolidWorx\Platform\Tests\Bundle\Ui\Component;

use Override;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Translation\PlatformTranslator;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\Bundle;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\UX\Icons\UXIconsBundle;
use Symfony\UX\StimulusBundle\StimulusBundle;
use Symfony\UX\TwigComponent\TwigComponentBundle;
use Twig\Extra\TwigExtraBundle\TwigExtraBundle;
use function dirname;
use function md5;
use function sys_get_temp_dir;

/**
 * Minimal, self-contained kernel used to render the shared {@see Ui:Alert} Twig component in isolation.
 *
 * The platform ships an abstract kernel that consuming applications extend; this library has no
 * bootable application of its own, so this kernel wires only the bundles required to render an
 * anonymous Twig component: Twig + the html/cva helpers, the UX component runtime and UX icons.
 */
final class AlertComponentTestKernel extends Kernel
{
    use MicroKernelTrait;

    /**
     * @return iterable<Bundle>
     */
    #[Override]
    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new TwigBundle();
        yield new TwigExtraBundle();
        yield new TwigComponentBundle();
        yield new UXIconsBundle();
        yield new StimulusBundle();
    }

    #[Override]
    public function getCacheDir(): string
    {
        return $this->tempDir() . '/cache/' . $this->environment;
    }

    #[Override]
    public function getBuildDir(): string
    {
        return $this->tempDir() . '/build/' . $this->environment;
    }

    #[Override]
    public function getLogDir(): string
    {
        return $this->tempDir() . '/log';
    }

    /**
     * Per checkout: worktrees share the system temp dir, and a container cached by another checkout looks fresh
     * (its resources are that checkout's files), so it would keep serving that checkout's templates.
     */
    private function tempDir(): string
    {
        return sys_get_temp_dir() . '/solidworx_alert_component_test/' . md5(__DIR__);
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'alert-component-test',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'translator' => [
                'paths' => PlatformTranslator::directories(),
            ],
        ]);

        $container->extension('twig', [
            'paths' => [
                dirname(__DIR__, 4) . '/src/Bundle/Ui/templates' => 'Ui',
            ],
        ]);

        // Anonymous components resolve against the default `components` directory; `Ui:Alert`
        // is then found at `@Ui/components/Alert.html.twig` via the registered `@Ui` namespace.
        $container->extension('twig_component', [
            'defaults' => [],
            'anonymous_template_directory' => 'components',
        ]);

        // Icons are not under test: never fetch them, render nothing for a missing one.
        $container->extension('ux_icons', [
            'ignore_not_found' => true,
            'iconify' => [
                'on_demand' => false,
            ],
        ]);
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        // No routes are required to render the component.
    }
}
