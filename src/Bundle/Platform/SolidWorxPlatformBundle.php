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

namespace SolidWorx\Platform\PlatformBundle;

use DateTimeImmutable;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Types\Type;
use Doctrine\DBAL\Types\Types;
use Knp\Bundle\MenuBundle\KnpMenuBundle;
use LogicException;
use Override;
use SolidWorx\Platform\PlatformBundle\Config\PlatformConfigSectionInterface;
use SolidWorx\Platform\PlatformBundle\DependencyInjection\CompilerPass\AccessDecisionCompilerPass;
use SolidWorx\Platform\PlatformBundle\DependencyInjection\CompilerPass\AuthenticationCompilerPass;
use SolidWorx\Platform\PlatformBundle\DependencyInjection\CompilerPass\ClearPlatformConfigStatePass;
use SolidWorx\Platform\PlatformBundle\DependencyInjection\CompilerPass\MenuCompilerPass;
use SolidWorx\Platform\PlatformBundle\DependencyInjection\CompilerPass\ResetPasswordRepositoryPass;
use SolidWorx\Platform\PlatformBundle\DependencyInjection\CompilerPass\TenantEncryptionGuardPass;
use SolidWorx\Platform\PlatformBundle\DependencyInjection\CompilerPass\TenantUrlGeneratorPass;
use SolidWorx\Platform\PlatformBundle\DependencyInjection\CompilerPass\TranslationFallbackPass;
use SolidWorx\Platform\PlatformBundle\DependencyInjection\CompilerPass\UTCDateTypePass;
use SolidWorx\Platform\PlatformBundle\Doctrine\Type\EncryptedStringType;
use SolidWorx\Platform\PlatformBundle\Doctrine\Type\UTCDateTimeType;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Kernel\RequiredBundle;
use Symfony\Component\HttpKernel\Bundle\Bundle;
use Symfony\UX\Autocomplete\AutocompleteBundle;
use Symfony\UX\Icons\UXIconsBundle;
use Twig\Extra\TwigExtraBundle\TwigExtraBundle;
use function is_a;
use function is_string;
use function sprintf;

#[RequiredBundle(class: SolidWorxPlatformBundle::class)]
#[RequiredBundle(class: TwigExtraBundle::class)]
#[RequiredBundle(class: KnpMenuBundle::class)]
#[RequiredBundle(class: UXIconsBundle::class)]
#[RequiredBundle(class: AutocompleteBundle::class)]
final class SolidWorxPlatformBundle extends Bundle implements PlatformConfigSectionInterface
{
    public const string NAMESPACE = __NAMESPACE__;

    /**
     * The translation domain of every user-facing string the platform bundles ship.
     *
     * The strings live in each bundle's `Resources/translations/SolidWorxPlatform.<locale>.yaml`.
     */
    public const string TRANSLATION_DOMAIN = 'SolidWorxPlatform';

    /**
     * @var array<string, mixed>
     */
    private array $rawConfig = [];

    #[Override]
    public function getConfigSectionKey(): string
    {
        return '';
    }

    #[Override]
    public function setPlatformRawConfig(array $rawConfig): void
    {
        $this->rawConfig = $rawConfig;
    }

    #[Override]
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        $container->addCompilerPass(new MenuCompilerPass());
        $container->addCompilerPass(new AccessDecisionCompilerPass());
        $container->addCompilerPass(new AuthenticationCompilerPass());
        $container->addCompilerPass(new ResetPasswordRepositoryPass());
        $container->addCompilerPass(new TranslationFallbackPass());
        $container->addCompilerPass(new TenantUrlGeneratorPass());
        // Before DoctrineBundle's RegisterDbalTypePass (priority -10) reads the configured types.
        $container->addCompilerPass(new UTCDateTypePass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, 0);
        $container->addCompilerPass(new ClearPlatformConfigStatePass(), PassConfig::TYPE_AFTER_REMOVING);
        // After KeyManagementBundle's RegisterEncryptedColumnsPass (priority 0), before decorators are applied.
        $container->addCompilerPass(new TenantEncryptionGuardPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, -32);
    }

    /**
     * @throws Exception
     */
    #[Override]
    public function boot(): void
    {
        if (! $this->container instanceof ContainerInterface) {
            return;
        }

        $container = $this->container;

        // Read when it is needed: building the cache must not need the secret.
        EncryptedStringType::setKey(static function () use ($container): string {
            foreach (['solidworx_platform.security.two_factor.encryption_key', 'kernel.secret'] as $parameter) {
                $key = $container->hasParameter($parameter) ? $container->getParameter($parameter) : null;

                if (is_string($key) && $key !== '') {
                    return $key;
                }
            }

            return '';
        });

        if (! $this->container->hasParameter('solidworx_platform.doctrine.types.enable_utc_date')) {
            return;
        }

        $parameter = $this->container->getParameter('solidworx_platform.doctrine.types.enable_utc_date');
        if ($parameter !== true) {
            return;
        }

        $dateClass = $this->container->hasParameter('solidworx_platform.doctrine.types.utc_date_class')
            ? $this->container->getParameter('solidworx_platform.doctrine.types.utc_date_class')
            : DateTimeImmutable::class;

        if (! is_string($dateClass) || ! is_a($dateClass, DateTimeImmutable::class, allow_string: true)) {
            throw new LogicException(sprintf('The UTC date class must be %s or a subclass of it.', DateTimeImmutable::class));
        }

        UTCDateTimeType::setDateClass($dateClass);

        // Code that resolves a type before the first connection is created gets the UTC type too;
        // UTCDateTypePass makes the connection factory register the same class afterwards.
        Type::overrideType(Types::DATETIMETZ_IMMUTABLE, UTCDateTimeType::class);
        Type::overrideType(Types::DATETIME_IMMUTABLE, UTCDateTimeType::class);
    }

    #[Override]
    public function getPath(): string
    {
        return __DIR__;
    }

    #[Override]
    protected function createContainerExtension(): ExtensionInterface
    {
        $extension = new ($this->getContainerExtensionClass())($this->rawConfig);

        if (! $extension instanceof ExtensionInterface) {
            throw new LogicException(sprintf('Extension "%s" must implement "%s".', $extension::class, ExtensionInterface::class));
        }

        return $extension;
    }
}
