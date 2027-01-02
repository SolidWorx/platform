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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\DependencyInjection;

use KnpU\OAuth2ClientBundle\DependencyInjection\KnpUOAuth2ClientExtension;
use League\OAuth2\Client\Provider\Google;
use Nelmio\SecurityBundle\DependencyInjection\Configuration as NelmioConfiguration;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\PlatformBundle\Command\ExpireInvitationsCommand;
use SolidWorx\Platform\PlatformBundle\Config\PlatformConfiguration;
use SolidWorx\Platform\PlatformBundle\Controller\Profile\EditPreferences;
use SolidWorx\Platform\PlatformBundle\Controller\Security\ResetPassword\CheckResetPasswordEmail;
use SolidWorx\Platform\PlatformBundle\Controller\Security\ResetPassword\RequestResetPassword;
use SolidWorx\Platform\PlatformBundle\Controller\Security\ResetPassword\ResetPassword;
use SolidWorx\Platform\PlatformBundle\DependencyInjection\SolidWorxPlatformExtension;
use SolidWorx\Platform\PlatformBundle\Doctrine\EventListener\ResetLinkRemovalListener;
use SolidWorx\Platform\PlatformBundle\Localization\UserClock;
use SolidWorx\Platform\PlatformBundle\Localization\UserLocaleListener;
use SolidWorx\Platform\PlatformBundle\Menu\PreferencesMenuBuilder;
use SolidWorx\Platform\PlatformBundle\Money\Currency;
use SolidWorx\Platform\PlatformBundle\Money\Form\MoneyTransformer;
use SolidWorx\Platform\PlatformBundle\Money\Form\MoneyType;
use SolidWorx\Platform\PlatformBundle\Money\Money;
use SolidWorx\Platform\PlatformBundle\Money\MoneyFormatter;
use SolidWorx\Platform\PlatformBundle\Money\MoneyParser;
use SolidWorx\Platform\PlatformBundle\Money\Serializer\MoneyNormalizer;
use SolidWorx\Platform\PlatformBundle\Money\Twig\MoneyExtension;
use SolidWorx\Platform\PlatformBundle\Money\Twig\MoneyRuntime;
use SolidWorx\Platform\PlatformBundle\Repository\ResetPasswordRequestRepository;
use SolidWorx\Platform\PlatformBundle\Security\ResetPassword\ResetPasswordMailer;
use SolidWorx\Platform\PlatformBundle\Security\SocialLogin\SocialLogin;
use SolidWorx\Platform\PlatformBundle\Security\Voter\TenantCreationVoter;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Reference;
use function array_key_exists;
use function is_array;
use function json_encode;

#[CoversClass(SolidWorxPlatformExtension::class)]
final class SolidWorxPlatformExtensionTest extends TestCase
{
    private const string PARAMETER = 'solidworx_platform.security.access_decision.strategies';

    public function testTheAttributesThePlatformDecidesItselfAreAlwaysSet(): void
    {
        $container = $this->load([]);

        self::assertSame(
            PlatformConfiguration::PLATFORM_ACCESS_DECISION_STRATEGIES,
            $container->getParameter(self::PARAMETER),
        );
    }

    /**
     * An application configuring the map is adding to it, not taking over: losing `TENANT_CREATE`
     * here would quietly stop a refusal from counting.
     */
    public function testAnApplicationsOwnAttributesAreAddedToThePlatformsOwn(): void
    {
        $container = $this->load([
            'security' => [
                'access_decision' => [
                    'strategies' => [
                        'INVITE_MEMBER' => 'consensus',
                    ],
                ],
            ],
        ]);

        self::assertSame(
            PlatformConfiguration::PLATFORM_ACCESS_DECISION_STRATEGIES + [
                'INVITE_MEMBER' => 'consensus',
            ],
            $container->getParameter(self::PARAMETER),
        );
    }

    public function testThePlatformKeepsItsOwnStrategyForItsOwnAttributes(): void
    {
        $container = $this->load([
            'security' => [
                'access_decision' => [
                    'strategies' => [
                        'TENANT_CREATE' => 'affirmative',
                    ],
                ],
            ],
        ]);

        self::assertSame(
            PlatformConfiguration::PLATFORM_ACCESS_DECISION_STRATEGIES,
            $container->getParameter(self::PARAMETER),
        );
    }

    public function testWithResetPasswordDisabledNothingBehindItIsRegistered(): void
    {
        $container = $this->load([]);

        self::assertFalse($container->getParameter('solidworx_platform.security.reset_password.enabled'));
        self::assertFalse($container->hasDefinition(RequestResetPassword::class));
        self::assertFalse($container->hasDefinition(CheckResetPasswordEmail::class));
        self::assertFalse($container->hasDefinition(ResetPassword::class));
        self::assertFalse($container->hasDefinition(ResetPasswordMailer::class));
        self::assertFalse($container->hasDefinition(ResetPasswordRequestRepository::class));
        self::assertFalse($container->hasDefinition(ResetLinkRemovalListener::class));
    }

    public function testExpiringInvitationsIsScheduledDailyWithMultiTenancyOnly(): void
    {
        self::assertFalse($this->load([])->hasDefinition(ExpireInvitationsCommand::class));

        $container = $this->load([
            'multi_tenancy' => [
                'enabled' => true,
            ],
        ]);

        self::assertSame([[
            'trigger' => 'cron',
            'expression' => '#daily',
            'schedule' => 'invitation_expiry',
        ]], $container->getDefinition(ExpireInvitationsCommand::class)->getTag('scheduler.task'));
    }

    public function testPreferencesAreOffByDefaultButTheDefaultsAreAlwaysAvailable(): void
    {
        $container = $this->load([]);

        self::assertFalse($container->getParameter('solidworx_platform.preferences.enabled'));
        self::assertSame('UTC', $container->getParameter('solidworx_platform.preferences.default_timezone'));
        self::assertSame('24', $container->getParameter('solidworx_platform.preferences.default_time_format'));
        self::assertSame('monday', $container->getParameter('solidworx_platform.preferences.default_week_start'));
        self::assertFalse($container->hasDefinition(EditPreferences::class));
        self::assertFalse($container->hasDefinition(UserLocaleListener::class));
        self::assertFalse($container->hasDefinition(PreferencesMenuBuilder::class));
        // The clock and the filters do not depend on the page.
        self::assertTrue($container->hasDefinition(UserClock::class));
    }

    public function testEnablingPreferencesRegistersThePageTheMenuEntryAndTheLocaleListener(): void
    {
        $container = $this->load([
            'preferences' => [
                'enabled' => true,
                'default_timezone' => 'Europe/Amsterdam',
                'default_time_format' => '12',
                'default_week_start' => 'sunday',
            ],
        ]);

        self::assertTrue($container->hasDefinition(EditPreferences::class));
        self::assertTrue($container->hasDefinition(UserLocaleListener::class));
        self::assertTrue($container->hasDefinition(PreferencesMenuBuilder::class));
        self::assertSame('Europe/Amsterdam', $container->getParameter('solidworx_platform.preferences.default_timezone'));
        self::assertSame('12', $container->getParameter('solidworx_platform.preferences.default_time_format'));
        self::assertSame('sunday', $container->getParameter('solidworx_platform.preferences.default_week_start'));
    }

    public function testAnUnknownDefaultTimezoneIsRejected(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load([
            'preferences' => [
                'default_timezone' => 'Mars/Olympus_Mons',
            ],
        ]);
    }

    public function testWithResetPasswordEnabledTheRequestFormIsRateLimited(): void
    {
        $container = $this->load([
            'security' => [
                'reset_password' => [
                    'enabled' => true,
                ],
            ],
        ]);

        self::assertTrue($container->hasDefinition(ResetPassword::class));
        self::assertTrue($container->getDefinition(ResetPasswordMailer::class)->isAutowired());
        self::assertTrue($container->hasDefinition(ResetLinkRemovalListener::class));
        self::assertEquals(
            new Reference('limiter.solidworx_platform_reset_password'),
            $container->getDefinition(RequestResetPassword::class)->getArgument('$limiter'),
        );
    }

    public function testTheRateLimitCanBeTurnedOff(): void
    {
        $container = $this->load([
            'security' => [
                'reset_password' => [
                    'enabled' => true,
                    'rate_limit' => [
                        'enabled' => false,
                    ],
                ],
            ],
        ]);

        self::assertArrayNotHasKey('$limiter', $container->getDefinition(RequestResetPassword::class)->getArguments());
    }

    /**
     * The bundle, the limiter and the entity mapping are configured from the platform section, so
     * an application only has to switch the feature on.
     */
    public function testEnablingResetPasswordConfiguresTheBundleTheLimiterAndTheMapping(): void
    {
        $config = [
            'security' => [
                'reset_password' => [
                    'enabled' => true,
                    'lifetime' => 1800,
                    'throttle_limit' => 600,
                ],
            ],
        ];

        $container = $this->prepend($config, ['symfonycasts_reset_password', 'doctrine', 'framework']);

        self::assertSame([[
            'request_password_repository' => ResetPasswordRequestRepository::class,
            'lifetime' => 1800,
            'throttle_limit' => 600,
            'enable_garbage_collection' => true,
        ]], $container->getExtensionConfig('symfonycasts_reset_password'));

        self::assertSame([
            'policy' => 'sliding_window',
            'limit' => 5,
            'interval' => '15 minutes',
        ], self::limiters($container)['solidworx_platform_reset_password'] ?? null);

        /** @var array{orm: array{mappings: array<string, array<string, mixed>>}} $doctrine */
        $doctrine = $container->getExtensionConfig('doctrine')[0];
        self::assertArrayHasKey('SolidWorxPlatformResetPassword', $doctrine['orm']['mappings']);
    }

    public function testTheMoneyEmbeddableIsAlwaysMapped(): void
    {
        $container = $this->prepend([], ['doctrine', 'framework']);

        /** @var array{orm: array{mappings: array<string, array<string, mixed>>}} $doctrine */
        $doctrine = $container->getExtensionConfig('doctrine')[0];
        self::assertSame('SolidWorx\\Platform\\PlatformBundle\\Money', $doctrine['orm']['mappings']['SolidWorxPlatformMoney']['prefix']);
    }

    public function testTheMoneyIntegrationsAreRegisteredAndTagged(): void
    {
        $container = $this->load([]);

        self::assertTrue($container->getDefinition(MoneyType::class)->isAutoconfigured());
        self::assertTrue($container->getDefinition(MoneyNormalizer::class)->isAutoconfigured());
        self::assertTrue($container->getDefinition(MoneyExtension::class)->isAutoconfigured());
        self::assertTrue($container->hasDefinition(MoneyRuntime::class));
        self::assertTrue($container->hasDefinition(MoneyFormatter::class));
        self::assertTrue($container->hasDefinition(MoneyParser::class));

        // Value objects are never services.
        self::assertFalse($container->hasDefinition(Money::class));
        self::assertFalse($container->hasDefinition(Currency::class));
        self::assertFalse($container->hasDefinition(MoneyTransformer::class));
    }

    public function testWithResetPasswordDisabledTheEntityIsNotMapped(): void
    {
        $container = $this->prepend([], ['doctrine', 'framework']);

        /** @var array{orm: array{mappings: array<string, array<string, mixed>>}} $doctrine */
        $doctrine = $container->getExtensionConfig('doctrine')[0];
        self::assertArrayNotHasKey('SolidWorxPlatformResetPassword', $doctrine['orm']['mappings']);
        self::assertArrayNotHasKey('solidworx_platform_reset_password', self::limiters($container));
    }

    public function testSignInAtAProviderIsAllowedByTheSecurityHeadersOnlyWhenItIsOn(): void
    {
        $google = [
            'client_id' => 'id',
            'client_secret' => 'secret',
        ];

        $config = static fn (bool $enabled): array => [
            'security' => [
                'social_login' => [
                    'enabled' => $enabled,
                    'google' => $google,
                ],
            ],
        ];

        self::assertStringNotContainsString('accounts.google.com', (string) json_encode($this->prepend($config(false), ['nelmio_security'], 'prod')->getExtensionConfig('nelmio_security')));

        $nelmio = (string) json_encode($this->prepend($config(true), ['nelmio_security'], 'prod')->getExtensionConfig('nelmio_security'), JSON_UNESCAPED_SLASHES);
        self::assertStringContainsString('"form-action":["https://accounts.google.com"', $nelmio);
        self::assertStringContainsString('"accounts.google.com"', $nelmio);
    }

    public function testGoogleIsAClientOfTheOauthBundle(): void
    {
        $container = $this->prepend([
            'security' => [
                'social_login' => [
                    'enabled' => true,
                    'google' => [
                        'client_id' => 'id',
                        'client_secret' => '%env(GOOGLE_CLIENT_SECRET)%',
                    ],
                ],
            ],
        ], ['knpu_oauth2_client']);
        $configs = $container->getExtensionConfig('knpu_oauth2_client');
        self::assertContainsOnlyArray($configs);
        new KnpUOAuth2ClientExtension()->load($configs, $container);

        $google = $container->getDefinition('knpu.oauth2.provider.google');
        self::assertSame(Google::class, $google->getClass());
        self::assertSame([
            'clientId' => 'id',
            'clientSecret' => '%env(GOOGLE_CLIENT_SECRET)%',
            'timeout' => 10,
        ], $google->getArgument(1));
        self::assertSame(SocialLogin::CALLBACK_ROUTE, $google->getArgument(2));
        self::assertSame([
            'provider' => 'google',
        ], $google->getArgument(3));
    }

    public function testInProdTheSecurityHeadersAreEnforcedAndHttpsIsForced(): void
    {
        $nelmio = $this->nelmio($this->prepend([], ['nelmio_security'], 'prod'));

        self::assertNull(self::at($nelmio, 'csp', 'report'));
        self::assertSame(["'self'"], self::at($nelmio, 'csp', 'enforce', 'script-src'));
        self::assertSame(["'none'"], self::at($nelmio, 'csp', 'enforce', 'frame-ancestors'));
        self::assertTrue(self::at($nelmio, 'forced_ssl', 'enabled'));
        self::assertSame(31536000, self::at($nelmio, 'forced_ssl', 'hsts_max_age'));
        self::assertTrue(self::at($nelmio, 'content_type', 'nosniff'));
        self::assertTrue(self::at($nelmio, 'external_redirects', 'abort'));
        self::assertSame([], self::at($nelmio, 'permissions_policy', 'policies', 'camera'));
        self::assertSame('DENY', self::at($nelmio, 'clickjacking', 'paths', '^/.*', 'header'));
    }

    /**
     * Dev servers and functional tests speak plain http and load assets from the Encore dev server:
     * the policy only reports there.
     */
    public function testOutsideProdTheCspOnlyReportsAndHttpsIsNotForced(): void
    {
        $nelmio = $this->nelmio($this->prepend([], ['nelmio_security'], 'dev'));

        self::assertNull(self::at($nelmio, 'csp', 'enforce'));
        self::assertSame(["'self'"], self::at($nelmio, 'csp', 'report', 'script-src'));
        self::assertFalse(self::at($nelmio, 'forced_ssl', 'enabled'));
    }

    public function testAnApplicationAddsToThePolicyAndCanSwitchFeaturesOff(): void
    {
        $container = $this->prepend([], ['nelmio_security'], 'prod');
        $container->loadFromExtension('nelmio_security', [
            'csp' => [
                'enforce' => [
                    'script-src' => ['https://cdn.example.com'],
                ],
            ],
            'forced_ssl' => [
                'enabled' => false,
            ],
        ]);

        $nelmio = $this->nelmio($container);

        self::assertSame(["'self'", 'https://cdn.example.com'], self::at($nelmio, 'csp', 'enforce', 'script-src'));
        self::assertFalse(self::at($nelmio, 'forced_ssl', 'enabled'));
    }

    public function testABundleCanAllowRedirectsToAnExternalCheckout(): void
    {
        $container = $this->prepend([], ['nelmio_security'], 'prod');
        SolidWorxPlatformExtension::allowExternalRedirects($container, ['lemonsqueezy.com']);

        $nelmio = $this->nelmio($container);

        self::assertSame(['lemonsqueezy.com'], self::at($nelmio, 'external_redirects', 'allow_list'));
        self::assertEqualsCanonicalizing(
            ["'self'", 'https://lemonsqueezy.com', 'https://*.lemonsqueezy.com'],
            self::at($nelmio, 'csp', 'enforce', 'form-action'),
        );
    }

    /**
     * A bundle that passes the host per response only widens form-action, never the global
     * redirect allow-list.
     */
    public function testABundleCanAllowFormPostsWithoutAllowingRedirects(): void
    {
        $container = $this->prepend([], ['nelmio_security'], 'dev');
        SolidWorxPlatformExtension::allowFormPosts($container, ['lemonsqueezy.com']);

        $nelmio = $this->nelmio($container);

        self::assertSame([], self::at($nelmio, 'external_redirects', 'allow_list'));
        self::assertEqualsCanonicalizing(
            ["'self'", 'https://lemonsqueezy.com', 'https://*.lemonsqueezy.com'],
            self::at($nelmio, 'csp', 'report', 'form-action'),
        );
    }

    /**
     * @return array<mixed>
     */
    private function nelmio(ContainerBuilder $container): array
    {
        return new Processor()->processConfiguration(new NelmioConfiguration(), $container->getExtensionConfig('nelmio_security'));
    }

    /**
     * The value at a path of the processed config, or null when the path does not exist.
     *
     * @param array<mixed> $config
     */
    private static function at(array $config, string ...$path): mixed
    {
        $value = $config;
        foreach ($path as $key) {
            if (! is_array($value) || ! array_key_exists($key, $value)) {
                return null;
            }

            $value = $value[$key];
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $config
     * @param list<string> $extensions
     */
    private function prepend(array $config, array $extensions, string $environment = 'test'): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.bundles_metadata', []);
        $container->setParameter('kernel.environment', $environment);

        foreach ($extensions as $alias) {
            $container->registerExtension(new class($alias) extends Extension {
                public function __construct(
                    private readonly string $alias,
                ) {
                }

                public function load(array $configs, ContainerBuilder $container): void
                {
                }

                public function getAlias(): string
                {
                    return $this->alias;
                }
            });
        }

        new SolidWorxPlatformExtension($config)->prepend($container);

        return $container;
    }

    public function testBuildParameterFallsBackToPlatformName(): void
    {
        $container = $this->load([
            'name' => 'Acme Billing',
        ]);

        $build = $container->getParameter('solidworx_platform.build');

        self::assertIsArray($build);
        self::assertSame('Acme Billing', $build['name']);
        self::assertSame('acme-billing', $build['binary_name']);
        self::assertSame('ACME_BILLING', $build['env_prefix']);
    }

    public function testBuildParameterKeepsExplicitIdentity(): void
    {
        $container = $this->load([
            'name' => 'Acme Billing',
            'build' => [
                'name' => 'Acme',
                'binary_name' => 'acme',
                'env_prefix' => 'ACMEBILL',
            ],
        ]);

        $build = $container->getParameter('solidworx_platform.build');

        self::assertIsArray($build);
        self::assertSame('Acme', $build['name']);
        self::assertSame('acme', $build['binary_name']);
        self::assertSame('ACMEBILL', $build['env_prefix']);
    }

    /**
     * With multi-tenancy off — the default — the container must still compile: nothing tenancy-only
     * may keep a reference to a service that {@see SolidWorxPlatformExtension::MULTI_TENANCY_SERVICES}
     * removed, or every application booting without multi-tenancy would fail to boot at all.
     */
    public function testTheContainerCompilesWithMultiTenancyDisabled(): void
    {
        // KMS needs KeyManagementBundle, which this bare container does not have.
        $container = $this->load([
            'kms' => [
                'enabled' => false,
            ],
        ]);
        // Set by FrameworkBundle in a real application.
        $container->setParameter('router.request_context.base_url', '');

        // SecurityBundle is what normally keeps a voter alive, by collecting every
        // `security.voter`-tagged service into the access decision manager. Nothing in this bare
        // container consumes that tag, so without forcing the voter public here,
        // `RemoveUnusedDefinitionsPass` would quietly drop it — and the dangling constructor
        // argument that broke compilation in a real application — before autowiring's error could
        // surface.
        if ($container->hasDefinition(TenantCreationVoter::class)) {
            $container->getDefinition(TenantCreationVoter::class)->setPublic(true);
        }

        $container->compile();

        self::assertFalse($container->hasDefinition(TenantCreationVoter::class));
    }

    public function testTheVoterIsKeptWhenMultiTenancyIsEnabled(): void
    {
        $container = $this->load([
            'multi_tenancy' => [
                'enabled' => true,
            ],
        ]);

        self::assertTrue($container->hasDefinition(TenantCreationVoter::class));
    }

    /**
     * @param array<string, mixed> $config
     */
    private function load(array $config): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.debug', false);
        $container->setParameter('kernel.environment', 'test');
        $container->setParameter('kernel.project_dir', '/tmp/app');

        new SolidWorxPlatformExtension($config)->load([$config], $container);

        return $container;
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function limiters(ContainerBuilder $container): array
    {
        $limiters = [];

        foreach ($container->getExtensionConfig('framework') as $config) {
            self::assertIsArray($config);
            $configured = $config['rate_limiter'] ?? [];
            self::assertIsArray($configured);
            $limiters = [...$limiters, ...$configured];
        }

        return $limiters;
    }
}
