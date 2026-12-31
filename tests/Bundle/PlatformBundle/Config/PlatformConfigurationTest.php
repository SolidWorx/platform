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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Config;

use Carbon\CarbonImmutable;
use DateTime;
use DateTimeImmutable;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\PlatformBundle\Config\PlatformConfiguration;
use SolidWorx\Platform\PlatformBundle\Entity\User;
use SolidWorx\Platform\PlatformBundle\Enum\PasswordStrengthLevel;
use SolidWorx\Platform\PlatformBundle\Form\Type\Profile\ProfileType;
use Symfony\Component\Config\Definition\ArrayNode;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\Form\Extension\Core\Type\TextType;

/**
 * @phpstan-type ProfileConfig array{
 *     form_type: string,
 *     templates: array{layout: string, show: string, edit: string, change_password: string},
 *     password: array{min_length: int, strength: string, check_compromised: bool},
 * }
 * @phpstan-type PreferencesConfig array{
 *     enabled: bool,
 *     default_timezone: string,
 *     default_time_format: string,
 *     default_week_start: string,
 *     templates: array{edit: string},
 * }
 */
#[CoversClass(PlatformConfiguration::class)]
final class PlatformConfigurationTest extends TestCase
{
    private PlatformConfiguration $configuration;

    private Processor $processor;

    #[Override]
    protected function setUp(): void
    {
        $this->configuration = new PlatformConfiguration();
        $this->processor = new Processor();
    }

    public function testGetConfigSectionKeyReturnsEmptyString(): void
    {
        self::assertSame('', $this->configuration->getConfigSectionKey());
    }

    public function testTreeBuilderRootNodeIsNamedPlatform(): void
    {
        $tree = $this->configuration->getTreeBuilder()->buildTree();
        self::assertSame('platform', $tree->getName());
    }

    public function testTreeBuilderRootNodeIsArrayNode(): void
    {
        $tree = $this->configuration->getTreeBuilder()->buildTree();
        self::assertInstanceOf(ArrayNode::class, $tree);
    }

    public function testGetTreeBuilderReturnsFreshInstanceEachCall(): void
    {
        self::assertNotSame(
            $this->configuration->getTreeBuilder(),
            $this->configuration->getTreeBuilder(),
        );
    }

    public function testDefaultNameIsSolidWorxPlatform(): void
    {
        $result = $this->process([]);
        self::assertSame('SolidWorx Platform', $result['name']);
    }

    public function testDefaultVersionIs100(): void
    {
        $result = $this->process([]);
        self::assertSame('1.0.0', $result['version']);
    }

    public function testDefaultTwoFactorEnabledIsFalse(): void
    {
        $result = $this->process([]);
        self::assertFalse($result['security']['two_factor']['enabled']);
    }

    public function testEmailedLinksUseTheRequestHostByDefault(): void
    {
        self::assertNull($this->process([])['security']['base_url']);
    }

    public function testResetPasswordIsOffByDefaultWithSafeDefaults(): void
    {
        $resetPassword = $this->process([])['security']['reset_password'];

        self::assertFalse($resetPassword['enabled']);
        self::assertSame(3600, $resetPassword['lifetime']);
        self::assertSame(900, $resetPassword['throttle_limit']);
        self::assertTrue($resetPassword['enable_garbage_collection']);
        self::assertSame('main', $resetPassword['firewall']);
        self::assertSame([
            'enabled' => true,
            'limit' => 5,
            'interval' => '15 minutes',
        ], $resetPassword['rate_limit']);
        self::assertSame([
            'request' => '@SolidWorxPlatform/ResetPassword/request.html.twig',
            'check_email' => '@SolidWorxPlatform/ResetPassword/check_email.html.twig',
            'reset' => '@SolidWorxPlatform/ResetPassword/reset.html.twig',
        ], $resetPassword['templates']);
        self::assertSame([
            'template' => '@SolidWorxPlatform/ResetPassword/email.html.twig',
            'subject' => null,
        ], $resetPassword['email']);
    }

    public function testABaseUrlWithoutASchemeIsRejected(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->process([
            'security' => [
                'base_url' => 'app.example.com',
            ],
        ]);
    }

    public function testABaseUrlFromAnEnvVarIsLeftForRuntime(): void
    {
        self::assertSame('%env(APP_URL)%', $this->process([
            'security' => [
                'base_url' => '%env(APP_URL)%',
            ],
        ])['security']['base_url']);
    }

    /**
     * Opts out of the framework.router.default_uri fallback, so per-tenant domains keep their own host.
     */
    public function testAnEmptyBaseUrlIsAllowed(): void
    {
        self::assertSame('', $this->process([
            'security' => [
                'base_url' => '',
            ],
        ])['security']['base_url']);
    }

    public function testAResetLinkLifetimeUnderAMinuteIsRejected(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->process([
            'security' => [
                'reset_password' => [
                    'lifetime' => 30,
                ],
            ],
        ]);
    }

    public function testDefaultBaseTemplateIsNull(): void
    {
        $result = $this->process([]);
        self::assertNull($result['security']['two_factor']['base_template']);
    }

    public function testDefaultEnableUtcDateIsTrue(): void
    {
        $result = $this->process([]);
        self::assertTrue($result['doctrine']['types']['enable_utc_date']);
        self::assertSame(DateTimeImmutable::class, $result['doctrine']['types']['utc_date_class']);
    }

    public function testUtcDateClassAcceptsADateTimeImmutableSubclass(): void
    {
        $result = $this->process([
            'doctrine' => [
                'types' => [
                    'utc_date_class' => CarbonImmutable::class,
                ],
            ],
        ]);
        self::assertSame(CarbonImmutable::class, $result['doctrine']['types']['utc_date_class']);
    }

    public function testUtcDateClassRejectsAMutableDate(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->process([
            'doctrine' => [
                'types' => [
                    'utc_date_class' => DateTime::class,
                ],
            ],
        ]);
    }

    public function testDefaultUserModelIsUserClass(): void
    {
        $result = $this->process([]);
        self::assertSame(User::class, $result['models']['user']);
    }

    public function testTenantCreationIsDecidedUnanimouslyByDefault(): void
    {
        $result = $this->process([]);

        self::assertSame([
            'TENANT_CREATE' => 'unanimous',
        ], $result['security']['access_decision']['strategies']);
    }

    public function testAnApplicationCanDecideItsOwnAttributes(): void
    {
        $result = $this->process([
            'security' => [
                'access_decision' => [
                    'strategies' => [
                        'INVITE_MEMBER' => 'consensus',
                    ],
                ],
            ],
        ]);

        // The platform's own attributes are merged back in by the extension, not the config tree.
        self::assertSame([
            'INVITE_MEMBER' => 'consensus',
        ], $result['security']['access_decision']['strategies']);
    }

    public function testAnUnknownStrategyIsRejected(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageMatches('/must be one of affirmative, consensus, unanimous, priority/');

        $this->process([
            'security' => [
                'access_decision' => [
                    'strategies' => [
                        'INVITE_MEMBER' => 'democracy',
                    ],
                ],
            ],
        ]);
    }

    public function testTheTenantIsNotKeptInTheUrlByDefault(): void
    {
        $result = $this->process([]);

        self::assertNull($result['multi_tenancy']['route_prefix']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string|null}>
     */
    public static function provideRoutePrefixes(): iterable
    {
        $valid = [
            'route_prefix' => '/workspaces/{tenant}',
            'default_route' => 'app_workspace',
            'resolvers' => [
                'domain' => false,
                'session' => false,
                'route' => true,
            ],
        ];

        yield 'complete' => [$valid, null];
        yield 'resolvers in another order' => [[
            ...$valid,
            'resolvers' => [
                'route' => true,
                'session' => false,
                'domain' => false,
            ],
        ], null];
        yield 'another parameter' => [[
            ...$valid,
            'route_prefix' => '/w/{workspace}',
            'route_param' => 'workspace',
        ], null];
        yield 'without the parameter' => [[
            ...$valid,
            'route_prefix' => '/workspaces/{id}',
        ], 'contain the "route_param"'];
        yield 'relative' => [[
            ...$valid,
            'route_prefix' => 'workspaces/{tenant}',
        ], 'must start with "/"'];
        yield 'with a slash at the end' => [[
            ...$valid,
            'route_prefix' => '/workspaces/{tenant}/',
        ], 'not end with one'];
        yield 'with the session resolver' => [[
            ...$valid,
            'resolvers' => [
                'domain' => false,
                'route' => true,
            ],
        ], 'the URL alone names the tenant'];
        yield 'without the route resolver' => [[
            ...$valid,
            'resolvers' => [
                'domain' => false,
                'session' => false,
            ],
        ], 'the URL alone names the tenant'];
        yield 'without a page to land on' => [[
            ...$valid,
            'default_route' => null,
        ], 'needs a "default_route"'];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('provideRoutePrefixes')]
    public function testTheRoutePrefixNeedsTheUrlToBeTheOnlySourceOfTheTenant(array $config, ?string $error): void
    {
        if ($error !== null) {
            $this->expectException(InvalidConfigurationException::class);
            $this->expectExceptionMessageIsOrContains($error);
        }

        $result = $this->process([
            'multi_tenancy' => $config,
        ]);

        self::assertSame($config['route_prefix'], $result['multi_tenancy']['route_prefix']);
    }

    public function testTheStricterWriteGuardChecksAreOffByDefault(): void
    {
        self::assertSame([
            'check_user_access' => true,
            'check_deletes' => false,
            'check_relations' => false,
            'require_tenant' => false,
        ], $this->process([])['multi_tenancy']['write_guard']);
    }

    public function testTenantRolesDefaultToOwnerAdminMember(): void
    {
        $result = $this->process([]);

        self::assertSame(['owner', 'admin', 'member'], $result['multi_tenancy']['roles']);
        self::assertSame(604800, $result['multi_tenancy']['invitations']['lifetime']);
        self::assertSame('main', $result['multi_tenancy']['invitations']['firewall']);
        self::assertTrue($result['multi_tenancy']['invitations']['expired_email']['enabled']);
    }

    public function testTheTenantRolesAreTheAppsOwnOrderedList(): void
    {
        $result = $this->process([
            'multi_tenancy' => [
                'roles' => ['owner', 'editor', 'billing_admin', 'viewer'],
            ],
        ]);

        self::assertSame(['owner', 'editor', 'billing_admin', 'viewer'], $result['multi_tenancy']['roles']);
    }

    /**
     * @return iterable<string, array{list<mixed>}>
     */
    public static function provideInvalidRoles(): iterable
    {
        yield 'empty' => [[]];
        yield 'duplicate' => [['owner', 'member', 'owner']];
        yield 'upper case' => [['Owner', 'member']];
        yield 'with a space' => [['owner', 'team member']];
        yield 'blank' => [['owner', '']];
        yield 'not starting with the owner' => [['admin', 'member']];
    }

    /**
     * @param list<mixed> $roles
     */
    #[DataProvider('provideInvalidRoles')]
    public function testInvalidTenantRolesAreRejected(array $roles): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->process([
            'multi_tenancy' => [
                'roles' => $roles,
            ],
        ]);
    }

    public function testAnInvitationLifetimeUnderAMinuteIsRejected(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->process([
            'multi_tenancy' => [
                'invitations' => [
                    'lifetime' => 30,
                ],
            ],
        ]);
    }

    public function testCustomNameIsApplied(): void
    {
        $result = $this->process([
            'name' => 'My App',
        ]);
        self::assertSame('My App', $result['name']);
    }

    public function testCustomVersionIsApplied(): void
    {
        $result = $this->process([
            'version' => '2.5.0',
        ]);
        self::assertSame('2.5.0', $result['version']);
    }

    public function testTwoFactorCanBeEnabled(): void
    {
        $result = $this->process([
            'security' => [
                'two_factor' => [
                    'enabled' => true,
                ],
            ],
        ]);
        self::assertTrue($result['security']['two_factor']['enabled']);
    }

    public function testBaseTemplateCanBeSet(): void
    {
        $result = $this->process([
            'security' => [
                'two_factor' => [
                    'base_template' => '@App/layout/base.html.twig',
                ],
            ],
        ]);
        self::assertSame('@App/layout/base.html.twig', $result['security']['two_factor']['base_template']);
    }

    public function testUtcDateCanBeDisabled(): void
    {
        $result = $this->process([
            'doctrine' => [
                'types' => [
                    'enable_utc_date' => false,
                ],
            ],
        ]);
        self::assertFalse($result['doctrine']['types']['enable_utc_date']);
    }

    public function testCustomUserModelIsApplied(): void
    {
        $result = $this->process([
            'models' => [
                'user' => 'App\\Entity\\User',
            ],
        ]);
        self::assertSame('App\\Entity\\User', $result['models']['user']);
    }

    public function testProfileDefaultsToThePlatformFormTypeAndTemplates(): void
    {
        $result = $this->process([]);

        self::assertSame(ProfileType::class, $result['profile']['form_type']);
        self::assertSame('@SolidWorxPlatform/Profile/layout.html.twig', $result['profile']['templates']['layout']);
        self::assertSame('@SolidWorxPlatform/Profile/show.html.twig', $result['profile']['templates']['show']);
        self::assertSame('@SolidWorxPlatform/Profile/edit.html.twig', $result['profile']['templates']['edit']);
        self::assertSame('@SolidWorxPlatform/Profile/change_password.html.twig', $result['profile']['templates']['change_password']);
    }

    public function testPreferencesAreOptInWithUtcAnd24HourDefaults(): void
    {
        $result = $this->process([]);

        self::assertFalse($result['preferences']['enabled']);
        self::assertSame('UTC', $result['preferences']['default_timezone']);
        self::assertSame('24', $result['preferences']['default_time_format']);
        self::assertSame('monday', $result['preferences']['default_week_start']);
        self::assertSame('@SolidWorxPlatform/Profile/preferences.html.twig', $result['preferences']['templates']['edit']);
    }

    public function testProfilePasswordRulesDefaultToTwelveCharactersMediumStrengthAndABreachCheck(): void
    {
        $result = $this->process([]);

        self::assertSame(12, $result['profile']['password']['min_length']);
        self::assertSame(PasswordStrengthLevel::Medium->value, $result['profile']['password']['strength']);
        self::assertTrue($result['profile']['password']['check_compromised']);
    }

    public function testACustomProfileFormTypeIsApplied(): void
    {
        $result = $this->process([
            'profile' => [
                'form_type' => TextType::class,
            ],
        ]);

        self::assertSame(TextType::class, $result['profile']['form_type']);
    }

    /**
     * The controller passes the configured class straight to `createForm()`, so a class that is
     * not a form type has to be rejected while the container is being built rather than on the
     * first request to the page.
     */
    public function testAProfileFormTypeThatIsNotAFormTypeIsRejected(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->process([
            'profile' => [
                'form_type' => User::class,
            ],
        ]);
    }

    public function testAnUnknownPasswordStrengthIsRejected(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->process([
            'profile' => [
                'password' => [
                    'strength' => 'unbreakable',
                ],
            ],
        ]);
    }

    public function testAPasswordMinimumLengthBelowOneIsRejected(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->process([
            'profile' => [
                'password' => [
                    'min_length' => 0,
                ],
            ],
        ]);
    }

    public function testProfilePasswordRulesCanBeTightened(): void
    {
        $result = $this->process([
            'profile' => [
                'password' => [
                    'min_length' => 16,
                    'strength' => PasswordStrengthLevel::VeryStrong->value,
                    'check_compromised' => false,
                ],
            ],
        ]);

        self::assertSame(16, $result['profile']['password']['min_length']);
        self::assertSame('very_strong', $result['profile']['password']['strength']);
        self::assertFalse($result['profile']['password']['check_compromised']);
    }

    public function testUnknownKeysAreRejected(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->process([
            'unknown_key' => 'value',
        ]);
    }

    public function testFullConfigIsProcessed(): void
    {
        $result = $this->process([
            'name' => 'Acme',
            'version' => '3.0.0',
            'security' => [
                'two_factor' => [
                    'enabled' => true,
                    'base_template' => '@App/2fa.html.twig',
                ],
            ],
            'doctrine' => [
                'types' => [
                    'enable_utc_date' => false,
                ],
            ],
            'models' => [
                'user' => 'App\\Entity\\Admin',
            ],
        ]);

        self::assertSame('Acme', $result['name']);
        self::assertSame('3.0.0', $result['version']);
        self::assertTrue($result['security']['two_factor']['enabled']);
        self::assertSame('@App/2fa.html.twig', $result['security']['two_factor']['base_template']);
        self::assertFalse($result['doctrine']['types']['enable_utc_date']);
        self::assertSame('App\\Entity\\Admin', $result['models']['user']);
    }

    public function testBuildDefaults(): void
    {
        $result = $this->process([]);

        self::assertNull($result['build']['name']);
        self::assertSame('8080', $result['build']['default_port']);
        self::assertSame('%kernel.project_dir%/build', $result['build']['output_dir']);
        self::assertSame('%kernel.project_dir%/var/build', $result['build']['work_dir']);
        self::assertNull($result['build']['php']['version']);
        self::assertSame([], $result['build']['php']['extensions']);
        self::assertSame(['libavif', 'nghttp2', 'nghttp3', 'ngtcp2'], $result['build']['php']['extension_libs']);
        self::assertSame(['cache:clear'], $result['build']['hooks']['on_boot']);
        self::assertNull($result['build']['hooks']['install_check']);
        self::assertContains('node_modules/', $result['build']['exclude']);
        self::assertContains('.git/', $result['build']['exclude']);
    }

    public function testBuildExcludeReplacesDefaultsWhenConfigured(): void
    {
        $result = $this->process([
            'build' => [
                'exclude' => ['custom/'],
            ],
        ]);

        self::assertSame(['custom/'], $result['build']['exclude']);
    }

    public function testBuildRejectsNonStringPort(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->process([
            'build' => [
                'default_port' => [],
            ],
        ]);
    }

    /**
     * @param array<string, mixed> $config
     *
     * @return array{name: string, version: string, security: array{base_url: string|null, access_decision: array{strategies: array<string, string>}, two_factor: array{enabled: bool, base_template: string|null}, reset_password: array{enabled: bool, lifetime: int, throttle_limit: int, enable_garbage_collection: bool, firewall: string, rate_limit: array{enabled: bool, limit: int, interval: string}, templates: array<string, string>, email: array<string, string>}}, doctrine: array{types: array{enable_utc_date: bool, utc_date_class: string}}, models: array{user: string}, profile: ProfileConfig, preferences: PreferencesConfig, build: array{name: string|null, description: string, binary_name: string|null, env_prefix: string|null, default_port: string, output_dir: string, work_dir: string, php: array{version: string|null, extensions: list<string>, add: list<string>, remove: list<string>, extension_libs: list<string>}, exclude: list<string>, hooks: array{install_check: string|null, on_boot: list<string>}}, multi_tenancy: array{write_guard: array<string, bool>, route_prefix: string|null, roles: list<string>, invitations: array{lifetime: int, firewall: string, email: array{template: string, subject: string|null}, expired_email: array{enabled: bool, template: string}}}}
     */
    private function process(array $config): array
    {
        /** @var array{name: string, version: string, security: array{base_url: string|null, access_decision: array{strategies: array<string, string>}, two_factor: array{enabled: bool, base_template: string|null}, reset_password: array{enabled: bool, lifetime: int, throttle_limit: int, enable_garbage_collection: bool, firewall: string, rate_limit: array{enabled: bool, limit: int, interval: string}, templates: array<string, string>, email: array<string, string>}}, doctrine: array{types: array{enable_utc_date: bool, utc_date_class: string}}, models: array{user: string}, profile: ProfileConfig, preferences: PreferencesConfig, build: array{name: string|null, description: string, binary_name: string|null, env_prefix: string|null, default_port: string, output_dir: string, work_dir: string, php: array{version: string|null, extensions: list<string>, add: list<string>, remove: list<string>, extension_libs: list<string>}, exclude: list<string>, hooks: array{install_check: string|null, on_boot: list<string>}}, multi_tenancy: array{write_guard: array<string, bool>, route_prefix: string|null, roles: list<string>, invitations: array{lifetime: int, firewall: string, email: array{template: string, subject: string|null}, expired_email: array{enabled: bool, template: string}}}} */
        return $this->processor->process($this->configuration->getTreeBuilder()->buildTree(), [$config]);
    }
}
