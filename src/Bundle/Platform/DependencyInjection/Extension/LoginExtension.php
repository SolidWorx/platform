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

namespace SolidWorx\Platform\PlatformBundle\DependencyInjection\Extension;

use SolidWorx\Platform\PlatformBundle\Config\PlatformConfigState;
use SolidWorx\Platform\PlatformBundle\Controller\Security\Register;
use SolidWorx\Platform\PlatformBundle\Controller\Security\ResetPassword\RequestResetPassword;
use SolidWorx\Platform\PlatformBundle\Controller\Security\VerifyEmail;
use SolidWorx\Platform\PlatformBundle\Controller\Tenant\Invitation\AcceptInvitation;
use SolidWorx\Platform\PlatformBundle\Model\UserInterface;
use SolidWorx\Platform\PlatformBundle\Security\ReAuthenticationEntryPoint;
use SolidWorx\Platform\PlatformBundle\Security\SocialLogin\SocialLoginAuthenticator;
use SolidWorx\Platform\PlatformBundle\Util\Time;
use Symfony\Component\RateLimiter\RateLimit;
use function array_is_list;
use function class_exists;
use function is_array;
use function is_string;
use function preg_quote;

final class LoginExtension
{
    /**
     * Returns the platform's complete default `security` configuration, ready to hand straight
     * to the Symfony 7.4 array-shape config format.
     *
     * The common case needs no arguments — the configuration follows `platform.yaml`, including
     * two-factor authentication, which is enabled automatically when
     * `platform.security.two_factor.enabled` is true (read from {@see PlatformConfigState}). Drop
     * it into `config/packages/security.php` as:
     *
     * ```php
     * namespace Symfony\Component\DependencyInjection\Loader\Configurator;
     *
     * use SolidWorx\Platform\PlatformBundle\DependencyInjection\Extension\LoginExtension;
     *
     * return App::config(LoginExtension::defaultFormLoginConfig());
     * ```
     *
     * Provide `$overrides` only for app-specific settings — they are deep-merged onto the
     * platform defaults:
     *
     * ```php
     * return App::config(LoginExtension::defaultFormLoginConfig([
     *     'firewalls' => [
     *         'main' => [
     *             'custom_authenticators' => [OAuthAuthenticator::class],
     *             'form_login' => ['default_target_path' => '_select_company'],
     *         ],
     *         'api' => [...],
     *     ],
     *     'access_control' => [
     *         ['path' => '^/admin', 'roles' => ['ROLE_ADMIN']],
     *     ],
     * ]));
     * ```
     *
     * Firewalls the overrides add are placed before `main`, whose `^/` pattern would otherwise
     * catch their requests first.
     *
     * Merge rules ({@see self::mergeSecurityConfig()}): associative arrays merge by key, scalars
     * are overwritten, and sequential lists are concatenated (defaults first).
     *
     * Every page needs a login. `access_control` is evaluated top-to-bottom and the first match
     * wins: the platform's rules for its own pages come first, then your rules, then a catch-all
     * that requires a signed-in user. Pass a rule only to open a page or to ask for a role.
     *
     * @param array{
     *     password_hashers?: array<class-string, mixed>,
     *     providers?: array<string, mixed>,
     *     firewalls?: array<string, mixed>,
     *     access_control?: list<array<string, mixed>>,
     *     role_hierarchy?: array<string, list<string>|string>,
     * } $overrides
     *
     * @return array{security: array<array-key, mixed>}
     */
    public static function defaultFormLoginConfig(array $overrides = []): array
    {
        $main = [
            'pattern' => '^/',
            'entry_point' => 'form_login',
            // Asked for by IS_AUTHENTICATED_RECENTLY and IS_AUTHENTICATED_VERY_RECENTLY.
            're_authentication_entry_point' => ReAuthenticationEntryPoint::class,
            'provider' => 'platform_user',
            'lazy' => true,
            'remember_me' => [
                'lifetime' => Time::WEEK,
                'path' => '/',
                'domain' => null,
                // A new password and "Sign out everywhere" both end every remembered sign-in.
                'signature_properties' => ['password', 'sessionVersion'],
            ],
            'form_login' => [
                'provider' => 'platform_user',
                'login_path' => '/login',
                'check_path' => '_login_check',
                'enable_csrf' => true,
                // Return to the page that sent the user to sign in.
                'always_use_default_target_path' => false,
            ],
            'logout' => [
                'path' => '/logout',
                'target' => '/',
                'clear_site_data' => ['cookies', 'storage', 'executionContexts'],
                'invalidate_session' => true,
                'enable_csrf' => true,
            ],
        ];

        if (class_exists(RateLimit::class)) {
            $main['login_throttling'] = [
                'max_attempts' => 5,
                'interval' => '15 minutes',
            ];
        }

        $accessControl = [
            // The debug toolbar also shows on the login page. Its routes only exist in dev.
            [
                'path' => '^/_(profiler|wdt)/',
                'roles' => ['PUBLIC_ACCESS'],
            ],
            // Called by the payment provider and authenticated by its signature.
            [
                'path' => '^/webhook/lemon_squeezy$',
                'roles' => ['PUBLIC_ACCESS'],
            ],
        ];

        if (PlatformConfigState::isResetPasswordEnabled()) {
            // Someone who forgot their password is not signed in, whatever the app's own rules say.
            $accessControl[] = [
                'path' => '^' . RequestResetPassword::PATH,
                'roles' => ['PUBLIC_ACCESS'],
            ];
        }

        if (PlatformConfigState::isEmailVerificationEnabled()) {
            // The link is opened from a mail client, usually signed out. Only the link itself:
            // asking for another one stays behind sign-in.
            $accessControl[] = [
                'path' => '^' . VerifyEmail::PATH . '$',
                'roles' => ['PUBLIC_ACCESS'],
            ];
        }

        if (PlatformConfigState::isRegistrationEnabled()) {
            $accessControl[] = [
                'path' => '^' . Register::PATH . '(/|$)',
                'roles' => ['PUBLIC_ACCESS'],
            ];
        }

        if (PlatformConfigState::isSocialLoginEnabled()) {
            $accessControl[] = [
                'path' => '^/social-login/',
                'roles' => ['PUBLIC_ACCESS'],
            ];
            $main['custom_authenticators'] = [SocialLoginAuthenticator::class];
        }

        if (PlatformConfigState::isMultiTenancyEnabled()) {
            // Someone invited to a workspace opens the link signed out, often without an account yet.
            $accessControl[] = [
                'path' => '^' . AcceptInvitation::PATH_PREFIX,
                'roles' => ['PUBLIC_ACCESS'],
            ];
        }

        if (PlatformConfigState::isTwoFactorEnabled()) {
            $twoFactor = TwoFactorExtension::securityConfig();
            $main['two_factor'] = $twoFactor['firewall'];
            $accessControl = [...$accessControl, ...$twoFactor['access_control']];
        }

        // Symfony uses the first firewall whose pattern matches, and `main` matches every path,
        // so any firewall the application adds (an `api` firewall, say) has to come before it.
        $firewalls = self::mergeSecurityConfig([
            'main' => $main,
        ], $overrides['firewalls'] ?? []);
        $mainFirewall = $firewalls['main'];
        unset($firewalls['main'], $overrides['firewalls']);

        $formLogin = is_array($mainFirewall) ? $mainFirewall['form_login'] ?? null : null;
        $loginPath = is_array($formLogin) ? $formLogin['login_path'] ?? null : null;

        if (is_string($loginPath)) {
            $accessControl[] = [
                'path' => '^' . preg_quote($loginPath) . '$',
                'roles' => ['PUBLIC_ACCESS'],
            ];
        }

        $applicationRules = $overrides['access_control'] ?? [];
        unset($overrides['access_control']);

        $security = [
            'password_hashers' => [
                UserInterface::class => [
                    'algorithm' => 'auto',
                ],
            ],
            'firewalls' => [
                ...$firewalls,
                'main' => $mainFirewall,
            ],
            'access_control' => [
                ...$accessControl,
                ...$applicationRules,
                // Last, so the application's own rules are matched first. Unlike IS_AUTHENTICATED,
                // this attribute refuses a user who still has to pass the two-factor challenge.
                [
                    'path' => '^/',
                    'roles' => ['IS_AUTHENTICATED_REMEMBERED'],
                ],
            ],
        ];

        return [
            'security' => self::mergeSecurityConfig($security, $overrides),
        ];
    }

    /**
     * Deep-merges `$overrides` onto `$defaults`:
     *
     * - associative arrays are merged by key (recursively);
     * - sequential lists are concatenated, `$defaults` first then `$overrides`;
     * - scalars, mismatched types and new keys take the `$overrides` value.
     *
     * This differs from {@see array_replace_recursive()}, which merges lists by index and would
     * therefore clobber ordered lists such as `access_control`.
     *
     * @param array<array-key, mixed> $defaults
     * @param array<array-key, mixed> $overrides
     *
     * @return array<array-key, mixed>
     */
    private static function mergeSecurityConfig(array $defaults, array $overrides): array
    {
        foreach ($overrides as $key => $value) {
            $existing = $defaults[$key] ?? null;

            if (is_array($existing) && is_array($value)) {
                $bothLists = array_is_list($existing) && array_is_list($value);

                if ($bothLists) {
                    $defaults[$key] = [...$existing, ...$value];

                    continue;
                }

                if (! array_is_list($existing) && ! array_is_list($value)) {
                    $defaults[$key] = self::mergeSecurityConfig($existing, $value);

                    continue;
                }
            }

            $defaults[$key] = $value;
        }

        return $defaults;
    }
}
