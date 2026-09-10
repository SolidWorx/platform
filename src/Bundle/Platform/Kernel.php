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

use const FILTER_NULL_ON_FAILURE;
use const FILTER_VALIDATE_BOOL;
use const GLOB_BRACE;
use const PATHINFO_EXTENSION;
use Override;
use RuntimeException;
use Scheb\TwoFactorBundle\SchebTwoFactorBundle;
use SolidWorx\Platform\DataGridBundle\SolidWorxPlatformDataGridBundle;
use SolidWorx\Platform\PlatformBundle\Config\PlatformConfigSectionInterface;
use SolidWorx\Platform\PlatformBundle\Config\PlatformConfigState;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\Config\ConfigCache;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\EnvNotFoundException;
use Symfony\Component\DependencyInjection\Kernel\BundleInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Bundle\BundleInterface as HttpKernelBundleInterface;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\Yaml\Yaml;
use SymfonyCasts\Bundle\ResetPassword\SymfonyCastsResetPasswordBundle;
use SymfonyCasts\Bundle\VerifyEmail\SymfonyCastsVerifyEmailBundle;
use function array_key_exists;
use function defined;
use function file_exists;
use function filter_var;
use function glob;
use function implode;
use function is_array;
use function is_file;
use function is_string;
use function pathinfo;
use function sprintf;

abstract class Kernel extends BaseKernel
{
    use MicroKernelTrait {
        configureRoutes as private configureRoutesTrait;
    }

    private const string DEFAULT_CONFIG_GLOB = 'platform.{yml,yaml,json,php}';

    /**
     * Keys of `platform.yaml` whose `%env()%` values are resolved at runtime instead of when the
     * container is built. A value resolved at build time is written in plain text to the cache,
     * so every secret belongs here.
     */
    private const array RUNTIME_ENV_PATHS = [
        'platform.security.base_url',
        'notification.remote.deployment',
        'saas.integration.lemon_squeezy.api_key',
        'saas.integration.lemon_squeezy.webhook_secret',
        'saas.integration.lemon_squeezy.store_id',
    ];

    /**
     * @var array<string, mixed>|null
     */
    private ?array $rawConfig = null;

    #[Override]
    public function handle(Request $request, int $type = HttpKernelInterface::MAIN_REQUEST, bool $catch = true): Response
    {
        $this->processPlatformConfig();

        return parent::handle($request, $type, $catch);
    }

    #[Override]
    public function boot(): void
    {
        if (! $this->booted) {
            $this->processPlatformConfig();
        }

        parent::boot();
    }

    /**
     * @return iterable<BundleInterface>
     */
    #[Override]
    public function registerBundles(): iterable
    {
        $registered = [];
        $bundles = [];

        foreach (parent::registerBundles() as $bundle) {
            $registered[get_debug_type($bundle)] = true;

            yield $bundle;
        }

        // Signs and checks the email verification links.
        if ($this->isSecurityFeatureEnabled('email_verification', default: true)) {
            $bundles[] = SymfonyCastsVerifyEmailBundle::class;
        }

        // Issues and checks the password reset tokens.
        if ($this->isSecurityFeatureEnabled('reset_password', default: false)) {
            $bundles[] = SymfonyCastsResetPasswordBundle::class;
        }

        if ($this->isSecurityFeatureEnabled('two_factor', default: false)) {
            $bundles[] = SchebTwoFactorBundle::class;
        }

        if ($this->isDataGridEnabled()) {
            $bundles[] = SolidWorxPlatformDataGridBundle::class;
        }

        $bundles[] = SolidWorxPlatformBundle::class;

        // Symfony Flex adds a bundle to bundles.php when its recipe runs, even for a bundle that
        // only came in as a platform dependency; registering it a second time would fail.
        foreach ($bundles as $class) {
            if (! isset($registered[$class])) {
                yield new $class();
            }
        }
    }

    #[Override]
    protected function initializeBundles(): void
    {
        parent::initializeBundles();

        foreach ($this->bundles as $bundle) {
            if ($bundle instanceof PlatformConfigSectionInterface) {
                $key = $bundle->getConfigSectionKey();

                // The docs once showed `platform: saas:`; name the fix instead of letting the
                // platform tree fail with a bare "Unrecognized option".
                $platform = $this->rawConfig['platform'] ?? null;
                if ($key !== '' && is_array($platform) && array_key_exists($key, $platform)) {
                    throw new RuntimeException(sprintf(
                        'The "%1$s" section in %2$s must be a root-level key next to "platform", not nested inside it. Move "platform.%1$s" to "%1$s".',
                        $key,
                        $this->resolveConfigFile() ?? 'the platform configuration',
                    ));
                }

                $this->applyPlatformConfig($bundle);
            }
        }
    }

    /**
     * Symfony 8.2 creates a bundle with nothing to run at boot only when something asks for it,
     * after initializeBundles(). debug:config does that when it builds a fresh container, so such
     * a bundle needs its section of platform.yaml here too. Symfony 8.1 never calls this.
     *
     * @param class-string<BundleInterface> $class
     */
    protected function instantiateBundle(string $class): HttpKernelBundleInterface
    {
        $bundle = parent::instantiateBundle($class);
        $this->applyPlatformConfig($bundle);

        return $bundle;
    }

    private function applyPlatformConfig(object $bundle): void
    {
        if (! $bundle instanceof PlatformConfigSectionInterface) {
            return;
        }

        $key = $bundle->getConfigSectionKey();
        $section = $key !== ''
            ? ($this->rawConfig[$key] ?? [])
            : ($this->rawConfig['platform'] ?? []);
        $bundle->setPlatformRawConfig($this->toConfigArray($section));
    }

    #[Override]
    protected function prepareContainer(ContainerBuilder $container): void
    {
        parent::prepareContainer($container);

        $configFile = $this->resolveConfigFile();
        if ($configFile !== null) {
            $container->fileExists($configFile);
        }
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $this->configureRoutesTrait($routes);

        $routes->import('.', '_solidworx_platform_auth_routes');

        if ($this->isDataGridEnabled()) {
            $routes->import('datatables.route_loader::loadRoutes', 'service');
        }
    }

    private function isSecurityFeatureEnabled(string $feature, bool $default): bool
    {
        $platformConfig = $this->rawConfig['platform'] ?? [];
        if (! is_array($platformConfig)) {
            return $default;
        }

        $security = $platformConfig['security'] ?? [];
        if (! is_array($security)) {
            return $default;
        }

        $config = $security[$feature] ?? [];
        if (! is_array($config)) {
            return $default;
        }

        return ($config['enabled'] ?? $default) === true;
    }

    private function isDataGridEnabled(): bool
    {
        $dataGridConfig = $this->rawConfig['datagrid'] ?? [];
        if (! is_array($dataGridConfig)) {
            return true;
        }

        // Unlike two-factor (default off, so a type mismatch safely degrades to off), the grid
        // defaults on: a strict `=== true` would silently disable it for `"true"`, `1`, or an
        // unresolved `%env(...)%`. Coerce recognisable boolean-ish scalars and fall back to
        // enabled for anything else, since that is the safe direction for a default-on feature.
        return filter_var($dataGridConfig['enabled'] ?? true, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true;
    }

    private function processPlatformConfig(): void
    {
        if ($this->rawConfig !== null) {
            return;
        }

        $cache = new ConfigCache($this->getCacheDir() . '/' . $this->getContainerClass() . '_platform_config.php', $this->debug);

        if ($cache->isFresh()) {
            // @phpstan-ignore-next-line
            $this->rawConfig = require $cache->getPath();
            $this->publishPlatformConfigState();

            return;
        }

        $this->rawConfig = [];

        $configFile = $this->resolveConfigFile();

        if ($configFile !== null) {
            $ext = pathinfo($configFile, PATHINFO_EXTENSION);

            $this->rawConfig = $this->toConfigArray(static::resolveEnvValues(match ($ext) {
                'yaml', 'yml' => Yaml::parseFile($configFile, Yaml::PARSE_CONSTANT),
                'json' => json_decode((string) file_get_contents($configFile), associative: true, depth: 512, flags: JSON_THROW_ON_ERROR),
                'php' => require $configFile,
                default => throw new RuntimeException(sprintf('Unsupported platform configuration file format: .%s', $ext)),
            }));
        }

        $content = "<?php\n\n return " . var_export($this->rawConfig, return: true) . ";\n";

        $cache->write($content);
        $this->publishPlatformConfigState();
    }

    /**
     * Normalises a decoded configuration value into a string-keyed map.
     *
     * The root of a configuration file is always an associative map, so any non-array
     * value is treated as empty and the keys are normalised to strings.
     *
     * @return array<string, mixed>
     */
    private function toConfigArray(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $config = [];

        foreach ($value as $key => $item) {
            $config[(string) $key] = $item;
        }

        return $config;
    }

    /**
     * Resolves `%env()%` values while the file is parsed, using Symfony's built-in env var
     * processors (`bool:`, `int:`, `json:`, `default::`, `file:`, ...).
     *
     * The platform configuration decides which bundles, routes and services exist, so it cannot
     * use the container's runtime env placeholders: the value is baked into the cache, and
     * changing the variable requires a `cache:clear`. Custom application env var processors are
     * not available this early, and only strings containing `%env(` are resolved.
     *
     * Values that only reach a service, never the shape of the container, are left as runtime
     * placeholders ({@see self::RUNTIME_ENV_PATHS}), so they can change without a rebuild.
     *
     * @param list<string> $path the keys leading to `$value`, from the root of the file
     */
    public static function resolveEnvValues(mixed $value, ContainerBuilder $container = new ContainerBuilder(), array $path = []): mixed
    {
        if (is_array($value)) {
            $resolved = [];

            foreach ($value as $key => $item) {
                $resolved[$key] = self::resolveEnvValues($item, $container, [...$path, (string) $key]);
            }

            return $resolved;
        }

        if (in_array(implode('.', $path), self::RUNTIME_ENV_PATHS, strict: true)) {
            return $value;
        }

        if (! is_string($value) || ! str_contains($value, '%env(')) {
            return $value;
        }

        try {
            return $container->resolveEnvPlaceholders($container->getParameterBag()->resolveValue($value), format: true);
        } catch (EnvNotFoundException) {
            // If the env var is not defined, return the original value. This allows for optional
            // env vars in the platform config.
            return $value;
        }
    }

    /**
     * Publishes the parsed `platform:` section so compile-time helpers (e.g. the security
     * config helpers) can read it while the container is being built.
     */
    private function publishPlatformConfigState(): void
    {
        $platformConfig = $this->rawConfig['platform'] ?? [];

        PlatformConfigState::set(is_array($platformConfig) ? $platformConfig : []);
    }

    private function resolveConfigFile(): ?string
    {
        // Allow an explicit path override via environment variable
        $envOverride = $_ENV['PLATFORM_CONFIG_FILE'] ?? $_SERVER['PLATFORM_CONFIG_FILE'] ?? null;
        if (is_string($envOverride) && is_file($envOverride)) {
            return $envOverride;
        }

        $glob = $this->getProjectDir() . '/' . self::DEFAULT_CONFIG_GLOB;

        $configFiles = [];

        if (defined('GLOB_BRACE')) {
            $globResult = glob($glob, GLOB_BRACE);
            $configFiles = $globResult !== false ? $globResult : [];
        } else {
            foreach (['yml', 'yaml', 'json', 'php'] as $ext) {
                $candidate = $this->getProjectDir() . '/platform.' . $ext;
                if (file_exists($candidate)) {
                    $configFiles[] = $candidate;
                }
            }
        }

        if ($configFiles === []) {
            return null;
        }

        if (count($configFiles) > 1) {
            throw new RuntimeException(sprintf(
                'Multiple platform configuration files found: %s. Please ensure there is only one configuration file.',
                implode(', ', $configFiles)
            ));
        }

        return $configFiles[0];
    }
}
