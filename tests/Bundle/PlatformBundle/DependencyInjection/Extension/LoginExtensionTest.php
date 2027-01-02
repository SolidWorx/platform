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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\DependencyInjection\Extension;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\PlatformBundle\Config\PlatformConfigState;
use SolidWorx\Platform\PlatformBundle\DependencyInjection\Extension\LoginExtension;
use SolidWorx\Platform\PlatformBundle\DependencyInjection\Extension\TwoFactorExtension;
use SolidWorx\Platform\PlatformBundle\Model\UserInterface;
use SolidWorx\Platform\PlatformBundle\Security\ReAuthenticationEntryPoint;
use SolidWorx\Platform\PlatformBundle\Util\Time;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestMatcher\PathRequestMatcher;
use Symfony\Component\Security\Http\AccessMap;
use function array_column;

#[CoversClass(LoginExtension::class)]
#[UsesClass(PlatformConfigState::class)]
#[UsesClass(TwoFactorExtension::class)]
final class LoginExtensionTest extends TestCase
{
    protected function setUp(): void
    {
        PlatformConfigState::clear();
    }

    protected function tearDown(): void
    {
        PlatformConfigState::clear();
    }

    public function testReturnsSecurityWrappedDefaultsWithoutTwoFactor(): void
    {
        // Using Time::WEEK in the expectation also proves the helper sources the lifetime
        // from the constant (604800, 7 days) rather than a duplicated literal.
        self::assertSame(
            [
                'password_hashers' => [
                    UserInterface::class => [
                        'algorithm' => 'auto',
                    ],
                ],
                'firewalls' => [
                    'main' => self::defaultMainFirewall(),
                ],
                'access_control' => self::accessControl(),
            ],
            LoginExtension::defaultFormLoginConfig()['security'],
        );
    }

    public function testTwoFactorIsAbsentWhenPlatformConfigDisablesIt(): void
    {
        PlatformConfigState::set([
            'security' => [
                'email_verification' => [
                    'enabled' => false,
                ],
                'two_factor' => [
                    'enabled' => false,
                ],
            ],
        ]);

        self::assertSame(
            [
                'password_hashers' => [
                    UserInterface::class => [
                        'algorithm' => 'auto',
                    ],
                ],
                'firewalls' => [
                    'main' => self::defaultMainFirewall(),
                ],
                'access_control' => self::accessControl(),
            ],
            LoginExtension::defaultFormLoginConfig()['security'],
        );
    }

    /**
     * Someone invited to a workspace opens the link signed out, often before they have an account.
     */
    public function testTheInvitationPageIsPublicWhenMultiTenancyIsEnabled(): void
    {
        PlatformConfigState::set([
            'multi_tenancy' => [
                'enabled' => true,
            ],
        ]);

        $rules = self::rules();

        self::assertContains([
            'path' => '^/invitation/',
            'roles' => ['PUBLIC_ACCESS'],
        ], $rules);

        PlatformConfigState::clear();

        self::assertNotContains([
            'path' => '^/invitation/',
            'roles' => ['PUBLIC_ACCESS'],
        ], self::rules());
    }

    /**
     * @return list<mixed>
     */
    private static function rules(): array
    {
        $rules = LoginExtension::defaultFormLoginConfig()['security']['access_control'];
        self::assertIsArray($rules);

        return array_values($rules);
    }

    /**
     * Someone who forgot their password is signed out, so the reset pages have to stay reachable
     * past an application's catch-all `^/` rule — which lands after this one.
     */
    public function testTheResetPagesArePublicWhenResetPasswordIsEnabled(): void
    {
        PlatformConfigState::set([
            'security' => [
                'reset_password' => [
                    'enabled' => true,
                ],
                'two_factor' => [
                    'enabled' => true,
                ],
            ],
        ]);

        self::assertSame(
            self::accessControl([
                [
                    'path' => '^/reset-password',
                    'roles' => ['PUBLIC_ACCESS'],
                ],
                [
                    'path' => '^/verify$',
                    'roles' => ['PUBLIC_ACCESS'],
                ],
                [
                    'path' => '^/2fa/resend',
                    'roles' => ['IS_AUTHENTICATED_2FA_IN_PROGRESS'],
                ],
                [
                    'path' => '^/2fa',
                    'roles' => ['IS_AUTHENTICATED_2FA_IN_PROGRESS'],
                ],
            ], [
                [
                    'path' => '^/',
                    'roles' => ['ROLE_USER'],
                ],
            ]),
            LoginExtension::defaultFormLoginConfig([
                'access_control' => [
                    [
                        'path' => '^/',
                        'roles' => ['ROLE_USER'],
                    ],
                ],
            ])['security']['access_control'],
        );
    }

    /**
     * The verification link is opened from a mail client, usually signed out, so it has to get
     * past an application's catch-all `^/` rule. Asking for another link stays behind sign-in.
     */
    public function testTheVerificationLinkIsPublicWhileEmailVerificationIsOn(): void
    {
        PlatformConfigState::set([]);

        $overrides = [
            'access_control' => [
                [
                    'path' => '^/',
                    'roles' => ['ROLE_USER'],
                ],
            ],
        ];

        self::assertSame(
            self::accessControl([
                [
                    'path' => '^/verify$',
                    'roles' => ['PUBLIC_ACCESS'],
                ],
            ], [
                [
                    'path' => '^/',
                    'roles' => ['ROLE_USER'],
                ],
            ]),
            LoginExtension::defaultFormLoginConfig($overrides)['security']['access_control'],
        );
        self::assertDoesNotMatchRegularExpression('#^/verify$#', '/verify/resend');

        PlatformConfigState::set([
            'security' => [
                'email_verification' => [
                    'enabled' => false,
                ],
            ],
        ]);

        self::assertSame(
            self::accessControl([], [
                [
                    'path' => '^/',
                    'roles' => ['ROLE_USER'],
                ],
            ]),
            LoginExtension::defaultFormLoginConfig($overrides)['security']['access_control'],
        );
    }

    public function testTwoFactorIsAutoDetectedFromPlatformConfig(): void
    {
        PlatformConfigState::set([
            'security' => [
                'email_verification' => [
                    'enabled' => false,
                ],
                'two_factor' => [
                    'enabled' => true,
                ],
            ],
        ]);

        $main = self::defaultMainFirewall();
        $main['two_factor'] = [
            'auth_form_path' => '2fa_login',
            'check_path' => '2fa_login_check',
            'enable_csrf' => true,
            'always_use_default_target_path' => false,
        ];

        self::assertSame(
            [
                'password_hashers' => [
                    UserInterface::class => [
                        'algorithm' => 'auto',
                    ],
                ],
                'firewalls' => [
                    'main' => $main,
                ],
                'access_control' => self::accessControl([
                    [
                        'path' => '^/2fa/resend',
                        'roles' => ['IS_AUTHENTICATED_2FA_IN_PROGRESS'],
                    ],
                    [
                        'path' => '^/2fa',
                        'roles' => ['IS_AUTHENTICATED_2FA_IN_PROGRESS'],
                    ],
                ]),
            ],
            LoginExtension::defaultFormLoginConfig()['security'],
        );
    }

    public function testOverridesMergeScalarsAndNestedKeysPreservingSiblings(): void
    {
        $main = self::defaultMainFirewall();
        $main['lazy'] = false;
        $main['form_login']['default_target_path'] = '_dashboard';

        self::assertSame(
            [
                'password_hashers' => [
                    UserInterface::class => [
                        'algorithm' => 'auto',
                    ],
                ],
                'firewalls' => [
                    'main' => $main,
                ],
                'access_control' => self::accessControl(),
            ],
            LoginExtension::defaultFormLoginConfig([
                'firewalls' => [
                    'main' => [
                        'lazy' => false,
                        'form_login' => [
                            'default_target_path' => '_dashboard',
                        ],
                    ],
                ],
            ])['security'],
        );
    }

    public function testOverridesAddNewFirewallsProvidersAndAuthenticators(): void
    {
        $main = self::defaultMainFirewall();
        $main['custom_authenticators'] = ['App\\Security\\OAuthAuthenticator'];

        self::assertSame(
            [
                'password_hashers' => [
                    UserInterface::class => [
                        'algorithm' => 'auto',
                    ],
                ],
                'firewalls' => [
                    'api' => [
                        'pattern' => '^/api',
                        'stateless' => true,
                    ],
                    'main' => $main,
                ],
                'access_control' => self::accessControl(),
                'providers' => [
                    'app_users' => [
                        'id' => 'App\\Security\\UserProvider',
                    ],
                ],
            ],
            LoginExtension::defaultFormLoginConfig([
                'firewalls' => [
                    'main' => [
                        'custom_authenticators' => ['App\\Security\\OAuthAuthenticator'],
                    ],
                    'api' => [
                        'pattern' => '^/api',
                        'stateless' => true,
                    ],
                ],
                'providers' => [
                    'app_users' => [
                        'id' => 'App\\Security\\UserProvider',
                    ],
                ],
            ])['security'],
        );
    }

    public function testAccessControlOverridesAppendAfterPlatformRules(): void
    {
        PlatformConfigState::set([
            'security' => [
                'email_verification' => [
                    'enabled' => false,
                ],
                'two_factor' => [
                    'enabled' => true,
                ],
            ],
        ]);

        $main = self::defaultMainFirewall();
        $main['two_factor'] = [
            'auth_form_path' => '2fa_login',
            'check_path' => '2fa_login_check',
            'enable_csrf' => true,
            'always_use_default_target_path' => false,
        ];

        self::assertSame(
            [
                'password_hashers' => [
                    UserInterface::class => [
                        'algorithm' => 'auto',
                    ],
                ],
                'firewalls' => [
                    'main' => $main,
                ],
                'access_control' => self::accessControl([
                    [
                        'path' => '^/2fa/resend',
                        'roles' => ['IS_AUTHENTICATED_2FA_IN_PROGRESS'],
                    ],
                    [
                        'path' => '^/2fa',
                        'roles' => ['IS_AUTHENTICATED_2FA_IN_PROGRESS'],
                    ],
                ], [
                    [
                        'path' => '^/admin',
                        'roles' => ['ROLE_ADMIN'],
                    ],
                    [
                        'path' => '^/',
                        'roles' => ['ROLE_USER'],
                    ],
                ]),
            ],
            LoginExtension::defaultFormLoginConfig([
                'access_control' => [
                    [
                        'path' => '^/admin',
                        'roles' => ['ROLE_ADMIN'],
                    ],
                    [
                        'path' => '^/',
                        'roles' => ['ROLE_USER'],
                    ],
                ],
            ])['security'],
        );
    }

    #[DataProvider('provideFirstMatchingRole')]
    public function testEveryPageNeedsALoginUnlessARuleOpensIt(string $path, string $expectedRole): void
    {
        PlatformConfigState::set([]);

        $rules = LoginExtension::defaultFormLoginConfig([
            'access_control' => [
                [
                    'path' => '^/public$',
                    'roles' => ['PUBLIC_ACCESS'],
                ],
                [
                    'path' => '^/admin',
                    'roles' => ['ROLE_ADMIN'],
                ],
            ],
        ])['security']['access_control'];
        self::assertIsArray($rules);

        $accessMap = new AccessMap();

        foreach ($rules as $rule) {
            self::assertIsArray($rule);
            self::assertIsString($rule['path']);
            self::assertIsArray($rule['roles']);
            $accessMap->add(new PathRequestMatcher($rule['path']), $rule['roles']);
        }

        self::assertSame([$expectedRole], $accessMap->getPatterns(Request::create($path))[0]);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideFirstMatchingRole(): iterable
    {
        yield 'home' => ['/', 'IS_AUTHENTICATED_REMEMBERED'];
        yield 'any app page' => ['/dashboard', 'IS_AUTHENTICATED_REMEMBERED'];
        yield 'resend verification' => ['/verify/resend', 'IS_AUTHENTICATED_REMEMBERED'];
        yield 'path that starts like the login page' => ['/login-history', 'IS_AUTHENTICATED_REMEMBERED'];
        yield 'another webhook' => ['/webhook/other', 'IS_AUTHENTICATED_REMEMBERED'];
        yield 'login page' => ['/login', 'PUBLIC_ACCESS'];
        yield 'verification link' => ['/verify', 'PUBLIC_ACCESS'];
        yield 'debug toolbar' => ['/_wdt/abc123', 'PUBLIC_ACCESS'];
        yield 'profiler' => ['/_profiler/abc123', 'PUBLIC_ACCESS'];
        yield 'signed payment webhook' => ['/webhook/lemon_squeezy', 'PUBLIC_ACCESS'];
        yield 'page the app opens' => ['/public', 'PUBLIC_ACCESS'];
        yield 'page the app restricts' => ['/admin/users', 'ROLE_ADMIN'];
    }

    public function testAMovedLoginPageIsPublic(): void
    {
        $rules = LoginExtension::defaultFormLoginConfig([
            'firewalls' => [
                'main' => [
                    'form_login' => [
                        'login_path' => '/sign-in',
                    ],
                ],
            ],
        ])['security']['access_control'];
        self::assertIsArray($rules);

        $paths = array_column($rules, 'path');
        self::assertContains('^/sign\\-in$', $paths);
        self::assertNotContains('^/login$', $paths);
    }

    /**
     * The complete rule list: the platform's own pages, the application's rules, the catch-all.
     *
     * @param list<array{path: string, roles: list<string>}> $feature
     * @param list<array{path: string, roles: list<string>}> $application
     *
     * @return list<array{path: string, roles: list<string>}>
     */
    private static function accessControl(array $feature = [], array $application = []): array
    {
        return [
            [
                'path' => '^/_(profiler|wdt)/',
                'roles' => ['PUBLIC_ACCESS'],
            ],
            [
                'path' => '^/webhook/lemon_squeezy$',
                'roles' => ['PUBLIC_ACCESS'],
            ],
            ...$feature,
            [
                'path' => '^/login$',
                'roles' => ['PUBLIC_ACCESS'],
            ],
            ...$application,
            [
                'path' => '^/',
                'roles' => ['IS_AUTHENTICATED_REMEMBERED'],
            ],
        ];
    }

    /**
     * The default `main` firewall the helper produces (without two-factor).
     *
     * @return array{
     *     pattern: string,
     *     entry_point: string,
     *     re_authentication_entry_point: class-string,
     *     provider: string,
     *     lazy: bool,
     *     remember_me: array{lifetime: int, path: string, domain: string|null, signature_properties: list<string>},
     *     form_login: array{provider: string, login_path: string, check_path: string, enable_csrf: bool, always_use_default_target_path: bool},
     *     logout: array{path: string, target: string, clear_site_data: list<string>, invalidate_session: bool, enable_csrf: bool},
     *     login_throttling: array{max_attempts: int, interval: string},
     * }
     */
    private static function defaultMainFirewall(): array
    {
        return [
            'pattern' => '^/',
            'entry_point' => 'form_login',
            're_authentication_entry_point' => ReAuthenticationEntryPoint::class,
            'provider' => 'platform_user',
            'lazy' => true,
            'remember_me' => [
                'lifetime' => Time::WEEK,
                'path' => '/',
                'domain' => null,
                'signature_properties' => ['password', 'sessionVersion'],
            ],
            'form_login' => [
                'provider' => 'platform_user',
                'login_path' => '/login',
                'check_path' => '_login_check',
                'enable_csrf' => true,
                'always_use_default_target_path' => false,
            ],
            'logout' => [
                'path' => '/logout',
                'target' => '/',
                'clear_site_data' => ['cookies', 'storage', 'executionContexts'],
                'invalidate_session' => true,
                'enable_csrf' => true,
            ],
            'login_throttling' => [
                'max_attempts' => 5,
                'interval' => '15 minutes',
            ],
        ];
    }
}
