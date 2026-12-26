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

namespace SolidWorx\Platform\PlatformBundle\Config\Builder;

use DateTimeImmutable;
use Webmozart\Assert\Assert;

/**
 * PHP fluent builder for `platform.yaml` configuration.
 *
 * Usage in platform.php:
 *
 *     return PlatformConfigBuilder::create()
 *         ->name('My App')
 *         ->security()
 *             ->twoFactor()
 *                 ->enabled(true)
 *                 ->baseTemplate('@App/2fa.html.twig')
 *             ->end()
 *         ->end()
 *         ->build();
 */
final class PlatformConfigBuilder
{
    private string $name = 'SolidWorx Platform';

    private string $version = '1.0.0';

    private ?SecurityConfigBuilder $security = null;

    private ?ProfileConfigBuilder $profile = null;

    private ?BuildConfigBuilder $buildConfig = null;

    private ?bool $enableUtcDate = null;

    private ?string $utcDateClass = null;

    /**
     * @var array<string, string>
     */
    private array $models = [];

    /**
     * @var array<string, mixed>|null
     */
    private ?array $saas = null;

    /**
     * @var array<string, mixed>|null
     */
    private ?array $ui = null;

    private function __construct()
    {
    }

    public static function create(): self
    {
        return new self();
    }

    public function name(string $name): self
    {
        $this->name = $name;
        return $this;
    }

    public function version(string $version): self
    {
        $this->version = $version;
        return $this;
    }

    public function security(): SecurityConfigBuilder
    {
        $this->security = SecurityConfigBuilder::create($this);
        return $this->security;
    }

    public function profile(): ProfileConfigBuilder
    {
        $this->profile = ProfileConfigBuilder::create($this);
        return $this->profile;
    }

    /**
     * Opens the `platform.build:` (binary-build) configuration section. Named `binaryBuild()`
     * rather than `build()` because the terminal call that returns the whole configuration array
     * is `build()` — the same name `userModel()` uses for the `models.user` key.
     */
    public function binaryBuild(): BuildConfigBuilder
    {
        $this->buildConfig = BuildConfigBuilder::create($this);
        return $this->buildConfig;
    }

    public function enableUtcDate(bool $enable = true): self
    {
        $this->enableUtcDate = $enable;
        return $this;
    }

    /**
     * @param class-string<DateTimeImmutable> $class DateTimeImmutable or a subclass, such as Carbon\CarbonImmutable
     */
    public function utcDateClass(string $class): self
    {
        $this->utcDateClass = $class;
        return $this;
    }

    public function userModel(string $class): self
    {
        $this->models['user'] = $class;
        return $this;
    }

    /**
     * Allows embedding a raw saas config sub-array (e.g. from SaasConfigBuilder::build()).
     * It is emitted as the root-level `saas` section, next to `platform`.
     *
     * @param array<string, mixed> $saasConfig
     */
    public function withSaasConfig(array $saasConfig): self
    {
        Assert::allString(array_keys($saasConfig));
        $this->saas = $saasConfig;
        return $this;
    }

    /**
     * Allows embedding a raw ui config sub-array (e.g. from UiConfigBuilder::build()).
     * It is emitted as the root-level `ui` section, next to `platform`.
     *
     * @param array<string, mixed> $uiConfig
     */
    public function withUiConfig(array $uiConfig): self
    {
        Assert::allString(array_keys($uiConfig));
        $this->ui = $uiConfig;
        return $this;
    }

    /**
     * Returns the raw config array — no validation is performed at this stage.
     * Validation happens in each bundle's DI Extension.
     *
     * @return array<string, mixed>
     */
    public function build(): array
    {
        $platform = [
            'name' => $this->name,
            'version' => $this->version,
        ];

        if ($this->security instanceof SecurityConfigBuilder) {
            $platform['security'] = $this->security->toArray();
        }

        if ($this->profile instanceof ProfileConfigBuilder) {
            $platform['profile'] = $this->profile->toArray();
        }

        if ($this->buildConfig instanceof BuildConfigBuilder) {
            $platform['build'] = $this->buildConfig->toArray();
        }

        $types = [];
        if ($this->enableUtcDate !== null) {
            $types['enable_utc_date'] = $this->enableUtcDate;
        }

        if ($this->utcDateClass !== null) {
            $types['utc_date_class'] = $this->utcDateClass;
        }

        if ($types !== []) {
            $platform['doctrine'] = [
                'types' => $types,
            ];
        }

        if ($this->models !== []) {
            $platform['models'] = $this->models;
        }

        $config = [
            'platform' => $platform,
        ];

        // Bundles with their own section key own a root-level sibling of `platform`, which is
        // where the kernel reads them from (see PlatformConfigSectionInterface).
        if ($this->saas !== null) {
            $config['saas'] = $this->saas;
        }

        if ($this->ui !== null) {
            $config['ui'] = $this->ui;
        }

        return $config;
    }
}
