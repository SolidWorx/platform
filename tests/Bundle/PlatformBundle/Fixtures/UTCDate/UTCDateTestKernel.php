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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\UTCDate;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Knp\Bundle\MenuBundle\KnpMenuBundle;
use Override;
use SolidWorx\Platform\PlatformBundle\SolidWorxPlatformBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\Bundle;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\UX\Icons\UXIconsBundle;
use Twig\Extra\TwigExtraBundle\TwigExtraBundle;
use function md5;
use function serialize;
use function sys_get_temp_dir;

/**
 * A real kernel with DoctrineBundle and the platform, so the order in which the date types are
 * registered is the one an application gets.
 */
final class UTCDateTestKernel extends Kernel
{
    use MicroKernelTrait;

    public const string TMP_DIR = '/solidworx_utc_date_kernel_test';

    /**
     * @param array<string, mixed> $platform The raw `platform:` section
     * @param array<string, string> $dbalTypes The application's own `doctrine.dbal.types`
     */
    public function __construct(
        private readonly array $platform,
        private readonly array $dbalTypes = [],
    ) {
        parent::__construct('test', debug: false);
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
        yield new KnpMenuBundle();
        yield new UXIconsBundle();
        yield new DoctrineBundle();

        $platform = new SolidWorxPlatformBundle();
        $platform->setPlatformRawConfig($this->platform + [
            'security' => [
                'email_verification' => [
                    'enabled' => false,
                ],
                'two_factor' => [
                    'enabled' => false,
                ],
            ],
        ]);

        yield $platform;
    }

    #[Override]
    public function getCacheDir(): string
    {
        return sys_get_temp_dir() . self::TMP_DIR . '/' . md5(serialize([$this->platform, $this->dbalTypes])) . '/cache';
    }

    #[Override]
    public function getBuildDir(): string
    {
        return $this->getCacheDir();
    }

    #[Override]
    public function getLogDir(): string
    {
        return sys_get_temp_dir() . self::TMP_DIR . '/log';
    }

    #[Override]
    public function getProjectDir(): string
    {
        return sys_get_temp_dir() . self::TMP_DIR . '/project';
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'utc-date-kernel-test',
            'test' => true,
            'http_method_override' => false,
            'session' => [
                'storage_factory_id' => 'session.storage.factory.mock_file',
            ],
        ]);

        $container->extension('security', [
            'firewalls' => [
                'main' => [
                    'lazy' => true,
                ],
            ],
        ]);

        $container->extension('doctrine', [
            'dbal' => [
                'url' => 'sqlite:///:memory:',
                'types' => $this->dbalTypes,
            ],
            'orm' => [
                'mappings' => [
                    'UTCDateFixtures' => [
                        'type' => 'attribute',
                        'is_bundle' => false,
                        'dir' => __DIR__ . '/Entity',
                        'prefix' => 'SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\UTCDate\Entity',
                    ],
                ],
            ],
        ]);

        // Set by the UiBundle, which this kernel leaves out.
        $parameters = $container->parameters();
        foreach (['login', 'tenant_invitation', 'tenant_members', 'tenant_no_access', 'tenant_onboarding', 'tenant_select'] as $template) {
            $parameters->set('solidworx_platform_ui.template.' . $template, $template . '.html.twig');
        }
    }
}
