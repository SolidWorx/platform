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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Security\Headers;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Knp\Bundle\MenuBundle\KnpMenuBundle;
use Nelmio\SecurityBundle\NelmioSecurityBundle;
use Override;
use RuntimeException;
use SolidWorx\Platform\PlatformBundle\SolidWorxPlatformBundle;
use SolidWorx\Platform\UiBundle\SolidWorxPlatformUiBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Bundle\Bundle;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\UX\Autocomplete\AutocompleteBundle;
use Symfony\UX\Icons\UXIconsBundle;
use Symfony\UX\LiveComponent\LiveComponentBundle;
use Symfony\UX\StimulusBundle\StimulusBundle;
use Symfony\UX\TwigComponent\TwigComponentBundle;
use Symfony\WebpackEncoreBundle\WebpackEncoreBundle;
use Twig\Extra\TwigExtraBundle\TwigExtraBundle;
use function dirname;
use function md5;
use function sys_get_temp_dir;

/**
 * An application in the given environment, with a page, a public page and pages that fail.
 */
final class SecurityHeadersTestKernel extends Kernel
{
    use MicroKernelTrait;

    public function __construct(
        string $environment,
        private readonly bool $noStore,
    ) {
        parent::__construct($environment, debug: false);
    }

    /**
     * @return iterable<Bundle>
     */
    #[Override]
    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new SecurityBundle();
        yield new TwigBundle();
        yield new TwigExtraBundle();
        yield new TwigComponentBundle();
        yield new LiveComponentBundle();
        yield new StimulusBundle();
        yield new UXIconsBundle();
        yield new AutocompleteBundle();
        yield new WebpackEncoreBundle();
        yield new KnpMenuBundle();
        yield new DoctrineBundle();
        yield new NelmioSecurityBundle();

        $platform = new SolidWorxPlatformBundle();
        $platform->setPlatformRawConfig([
            'security' => [
                'no_store' => $this->noStore,
                'email_verification' => [
                    'enabled' => false,
                ],
            ],
        ]);

        yield $platform;
        yield new SolidWorxPlatformUiBundle();
    }

    #[Override]
    public function getProjectDir(): string
    {
        // The checkout is in the key: a container compiled in one worktree loads classes from it.
        return sys_get_temp_dir() . '/solidworx_security_headers_test/' . md5(__DIR__ . $this->noStore);
    }

    public function page(): Response
    {
        return new Response('page');
    }

    public function publicPage(): Response
    {
        return new Response('page')->setPublic()->setMaxAge(60);
    }

    public function forbidden(): never
    {
        throw new AccessDeniedHttpException();
    }

    public function broken(): never
    {
        throw new RuntimeException('Broken');
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $fixtures = dirname(__DIR__, 2) . '/Profile/fixtures';

        $container->extension('framework', [
            'secret' => 'security-headers-test',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'csrf_protection' => true,
            'form' => true,
            'mailer' => [
                'dsn' => 'null://null',
            ],
            'session' => [
                'storage_factory_id' => 'session.storage.factory.mock_file',
            ],
        ]);
        $container->extension('security', [
            'providers' => [
                'test' => [
                    'memory' => [
                        'users' => [
                            'user' => [
                                'password' => 'unused',
                                'roles' => ['ROLE_USER'],
                            ],
                        ],
                    ],
                ],
            ],
            'password_hashers' => [
                InMemoryUser::class => 'plaintext',
            ],
            'firewalls' => [
                'main' => [
                    'lazy' => true,
                    'provider' => 'test',
                    'logout' => [
                        'path' => '/logout',
                    ],
                ],
            ],
        ]);
        $container->extension('doctrine', [
            'dbal' => [
                'url' => 'sqlite:///:memory:',
            ],
        ]);
        $container->extension('twig_component', [
            'defaults' => [],
            'anonymous_template_directory' => 'components',
        ]);
        $container->extension('ux_icons', [
            'icon_dir' => $fixtures,
            'iconify' => [
                'on_demand' => false,
            ],
        ]);
        $container->extension('webpack_encore', [
            'output_path' => $fixtures . '/build',
            'strict_mode' => false,
        ]);
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->add('page', '/page')->controller('kernel::page');
        $routes->add('public', '/public')->controller('kernel::publicPage');
        $routes->add('forbidden', '/forbidden')->controller('kernel::forbidden');
        $routes->add('broken', '/broken')->controller('kernel::broken');
        $routes->add('post_only', '/post-only')->controller('kernel::page')->methods(['POST']);
    }
}
