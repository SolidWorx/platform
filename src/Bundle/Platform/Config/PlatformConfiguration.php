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

namespace SolidWorx\Platform\PlatformBundle\Config;

use const SORT_REGULAR;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Override;
use SolidWorx\Platform\PlatformBundle\Entity\Tenant;
use SolidWorx\Platform\PlatformBundle\Entity\User;
use SolidWorx\Platform\PlatformBundle\Entity\UserTenant;
use SolidWorx\Platform\PlatformBundle\Enum\PasswordStrengthLevel;
use SolidWorx\Platform\PlatformBundle\Form\Type\Profile\ProfileType;
use SolidWorx\Platform\PlatformBundle\Form\Type\Tenant\TenantOnboardingType;
use SolidWorx\Platform\PlatformBundle\Model\TenantInterface;
use SolidWorx\Platform\PlatformBundle\Model\UserTenantInterface;
use SolidWorx\Platform\PlatformBundle\Security\EmailLinkContext;
use SolidWorx\Platform\PlatformBundle\Security\Voter\TenantCreationVoter;
use SolidWorx\Platform\PlatformBundle\Tenant\Role\TenantRole;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Form\FormTypeInterface;
use function array_any;
use function array_unique;
use function array_values;
use function count;
use function implode;
use function in_array;
use function is_a;
use function is_string;
use function is_subclass_of;
use function preg_match;
use function sprintf;
use function timezone_identifiers_list;

final class PlatformConfiguration implements PlatformConfigurationInterface
{
    /**
     * The attributes the platform decides with a strategy of its own, always merged over whatever
     * the application configures: dropping one would quietly stop a refusal from counting.
     *
     * @var array<string, string>
     */
    public const array PLATFORM_ACCESS_DECISION_STRATEGIES = [
        TenantCreationVoter::TENANT_CREATE => 'unanimous',
    ];

    /**
     * The strategies Symfony ships, as named in `security.access_decision_manager.strategy`.
     *
     * @var list<string>
     */
    private const array ACCESS_DECISION_STRATEGIES = ['affirmative', 'consensus', 'unanimous', 'priority'];

    #[Override]
    public function getConfigSectionKey(): string
    {
        return '';
    }

    #[Override]
    public function getTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder('platform');
        $root = $treeBuilder->getRootNode();

        // @formatter:off
        $root
            ->addDefaultsIfNotSet()
            ->children()
                ->scalarNode('name')
                    ->defaultValue('SolidWorx Platform')
                    ->info('The name of the platform.')
                ->end()
                ->scalarNode('version')
                    ->defaultValue('1.0.0')
                    ->info('The version of the platform.')
                ->end()
                ->arrayNode('security')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->arrayNode('access_decision')
                            ->addDefaultsIfNotSet()
                            ->children()
                                ->arrayNode('strategies')
                                    ->info('Security attributes decided with their own strategy, instead of the one Symfony uses for everything else. Keyed by attribute; one of: ' . implode(', ', self::ACCESS_DECISION_STRATEGIES))
                                    ->useAttributeAsKey('attribute')
                                    ->defaultValue([
                                        TenantCreationVoter::TENANT_CREATE => 'unanimous',
                                    ])
                                    ->scalarPrototype()
                                        ->validate()
                                            ->ifTrue(static fn ($v): bool => ! in_array($v, self::ACCESS_DECISION_STRATEGIES, strict: true))
                                            ->thenInvalid(sprintf('The access decision strategy must be one of %s, got %%s', implode(', ', self::ACCESS_DECISION_STRATEGIES)))
                                        ->end()
                                    ->end()
                                ->end()
                            ->end()
                        ->end()
                        ->scalarNode('base_url')
                            ->defaultNull()
                            ->info('The URL emailed links (password reset, email verification) start with, e.g. https://app.example.com. Accepts %env()%, resolved at runtime. Leave null to use framework.router.default_uri. Set to "" (or leave both empty) to use the host of the request instead, e.g. for per-tenant domains; that host then has to be restricted with framework.trusted_hosts outside debug mode.')
                            ->validate()
                                // An %env()% value is only known at runtime, where EmailLinkContext checks it.
                                ->ifTrue(static fn (mixed $v): bool => $v !== null && (! is_string($v) || ($v !== '' && ! str_contains($v, '%env(') && ! EmailLinkContext::isValidBaseUrl($v))))
                                ->thenInvalid('The base URL must start with http:// or https:// and a host, got %s.')
                            ->end()
                        ->end()
                        ->booleanNode('no_store')
                            ->defaultFalse()
                            ->info('Send "Cache-Control: no-store" with every response to a signed-in user, except one marked public.')
                        ->end()
                        ->arrayNode('two_factor')
                            ->addDefaultsIfNotSet()
                            ->children()
                                ->booleanNode('enabled')
                                    ->defaultFalse()
                                    ->info('Enable two-factor authentication.')
                                ->end()
                                ->scalarNode('base_template')
                                    ->defaultNull()
                                    ->info('The base layout template for 2FA pages.')
                                ->end()
                            ->end()
                        ->end()
                        ->arrayNode('email_verification')
                            ->addDefaultsIfNotSet()
                            ->children()
                                ->booleanNode('enabled')
                                    ->defaultTrue()
                                    ->info('Send new users a verification link, show unverified users a banner, and gate actions through EmailVerificationGateInterface.')
                                ->end()
                                ->integerNode('lifetime')
                                    ->defaultValue(604800)
                                    ->min(1)
                                    ->info('How long, in seconds, a verification link stays valid. Defaults to 7 days.')
                                ->end()
                                ->scalarNode('firewall')
                                    ->defaultValue('main')
                                    ->info('The firewall whose form login signs the user in once they verify, and whose login page they land on when a link is invalid.')
                                ->end()
                                ->scalarNode('banner_template')
                                    ->defaultValue('@SolidWorxPlatform/EmailVerification/banner.html.twig')
                                    ->info('The banner shown to unverified users. Extend the default and override its blocks to change the message.')
                                ->end()
                                ->arrayNode('email')
                                    ->addDefaultsIfNotSet()
                                    ->children()
                                        ->scalarNode('template')
                                            ->defaultValue('@SolidWorxPlatform/EmailVerification/email.html.twig')
                                            ->info('The HTML template of the verification email.')
                                        ->end()
                                        ->scalarNode('subject')
                                            ->defaultNull()
                                            ->info('The subject of the verification email, translated in the "messages" domain. The platform\'s own subject is used when it is not set.')
                                        ->end()
                                    ->end()
                                ->end()
                            ->end()
                        ->end()
                        ->arrayNode('reset_password')
                            ->addDefaultsIfNotSet()
                            ->children()
                                ->booleanNode('enabled')
                                    ->defaultFalse()
                                    ->info('Let users who forgot their password reset it through a link sent to their email address. Needs the reset_password_request table.')
                                ->end()
                                ->integerNode('lifetime')
                                    ->defaultValue(3600)
                                    ->min(60)
                                    ->info('How long, in seconds, a reset link stays valid. Defaults to 1 hour.')
                                ->end()
                                ->integerNode('throttle_limit')
                                    ->defaultValue(900)
                                    ->min(0)
                                    ->info('How long, in seconds, a user has to wait before another reset link is sent to them. Defaults to 15 minutes.')
                                ->end()
                                ->booleanNode('enable_garbage_collection')
                                    ->defaultTrue()
                                    ->info('Delete expired reset requests whenever a new one is made. Turn off to clean up with the reset-password:remove-expired command instead.')
                                ->end()
                                ->scalarNode('firewall')
                                    ->defaultValue('main')
                                    ->info('The firewall whose login page links to the reset form, and where the user lands after choosing a new password.')
                                ->end()
                                ->arrayNode('rate_limit')
                                    ->addDefaultsIfNotSet()
                                    ->info('Limits how many reset links one IP address can ask for, whichever accounts they are for.')
                                    ->children()
                                        ->booleanNode('enabled')
                                            ->defaultTrue()
                                        ->end()
                                        ->integerNode('limit')
                                            ->defaultValue(5)
                                            ->min(1)
                                            ->info('Requests allowed per interval.')
                                        ->end()
                                        ->scalarNode('interval')
                                            ->defaultValue('15 minutes')
                                            ->cannotBeEmpty()
                                            ->info('The window the limit applies to, as a relative date string.')
                                        ->end()
                                    ->end()
                                ->end()
                                ->arrayNode('templates')
                                    ->addDefaultsIfNotSet()
                                    ->info('Extend the defaults and override their blocks, or replace them outright.')
                                    ->children()
                                        ->scalarNode('request')
                                            ->defaultValue('@SolidWorxPlatform/ResetPassword/request.html.twig')
                                            ->info('The page asking for the email address.')
                                        ->end()
                                        ->scalarNode('check_email')
                                            ->defaultValue('@SolidWorxPlatform/ResetPassword/check_email.html.twig')
                                            ->info('The page shown once the form is sent, whether or not the account exists.')
                                        ->end()
                                        ->scalarNode('reset')
                                            ->defaultValue('@SolidWorxPlatform/ResetPassword/reset.html.twig')
                                            ->info('The page the link opens, where the new password is chosen.')
                                        ->end()
                                    ->end()
                                ->end()
                                ->arrayNode('email')
                                    ->addDefaultsIfNotSet()
                                    ->children()
                                        ->scalarNode('template')
                                            ->defaultValue('@SolidWorxPlatform/ResetPassword/email.html.twig')
                                            ->info('The HTML template of the reset email.')
                                        ->end()
                                        ->scalarNode('subject')
                                            ->defaultNull()
                                            ->info('The subject of the reset email, translated in the "messages" domain. The platform\'s own subject is used when it is not set.')
                                        ->end()
                                    ->end()
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('doctrine')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->arrayNode('types')
                            ->addDefaultsIfNotSet()
                            ->children()
                                ->booleanNode('enable_utc_date')
                                    ->defaultTrue()
                                    ->info("Store datetime_immutable and datetimetz_immutable columns in UTC, and read them back in UTC, whatever PHP's default timezone is. Replaces any application mapping of these two types.")
                                ->end()
                                ->scalarNode('utc_date_class')
                                    ->defaultValue(DateTimeImmutable::class)
                                    ->info('The class the UTC date type hydrates: DateTimeImmutable or a subclass, such as ' . CarbonImmutable::class . '.')
                                    ->validate()
                                        ->ifTrue(static fn (mixed $v): bool => ! is_string($v) || ! is_a($v, DateTimeImmutable::class, allow_string: true))
                                        ->thenInvalid(sprintf('The UTC date class must be %s or a subclass of it, got %%s', DateTimeImmutable::class))
                                    ->end()
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('models')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('user')
                            ->defaultValue(User::class)
                            ->info('The User model class.')
                        ->end()
                    ->end()
                ->end()
                ->append($this->profileNode())
                ->append($this->preferencesNode())
                ->append($this->softDeleteNode())
                ->arrayNode('kms')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('enabled')
                            ->defaultNull()
                            ->info('Encrypt #[Encrypted] Doctrine columns with Symfony KeyManagement. Null enables it when symfony/doctrine-orm-key-management is installed; true without it is an error.')
                        ->end()
                        ->scalarNode('dsn')
                            ->defaultValue('%env(default:solidworx_platform.kms.default_dsn:KMS_DSN)%')
                            ->info('The KMS client DSN. Defaults to a local key file in config/kms/.')
                        ->end()
                        ->scalarNode('key_id')
                            ->defaultValue('platform')
                            ->info('The id of the key the platform stores its data keys under.')
                        ->end()
                        ->booleanNode('allow_local_key_in_prod')
                            ->defaultFalse()
                            ->info('Allow the local key file client outside the dev and test environments.')
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('build')
                    ->addDefaultsIfNotSet()
                    ->info('Static single-executable binary build (platform:build).')
                    ->children()
                        ->scalarNode('name')
                            ->defaultNull()
                            ->info('Display name of the built application. Defaults to platform.name.')
                        ->end()
                        ->scalarNode('description')
                            ->defaultValue('')
                            ->info('One-line description shown by the binary on startup.')
                        ->end()
                        ->scalarNode('binary_name')
                            ->defaultNull()
                            ->info('File name of the produced binary. Defaults to a slug of the build name.')
                        ->end()
                        ->scalarNode('env_prefix')
                            ->defaultNull()
                            ->info("Prefix for the binary's environment variables (e.g. ACME gives ACME_PORT). Defaults to the upper-cased binary name.")
                        ->end()
                        ->scalarNode('default_port')
                            ->defaultValue('8080')
                            ->info('Port the binary listens on when none is given.')
                        ->end()
                        ->scalarNode('output_dir')
                            ->defaultValue('%kernel.project_dir%/build')
                            ->info('Directory the finished binary is written to.')
                        ->end()
                        ->scalarNode('work_dir')
                            ->defaultValue('%kernel.project_dir%/var/build')
                            ->info('Persistent build cache. Keeping it between builds turns an hour into minutes.')
                        ->end()
                        ->arrayNode('php')
                            ->addDefaultsIfNotSet()
                            ->children()
                                ->scalarNode('version')
                                    ->defaultNull()
                                    ->info('PHP version to compile. Null uses the version pinned in the vendored craft.yml.')
                                ->end()
                                ->arrayNode('extensions')
                                    ->info('Explicit extension list. Empty uses the ~70 extensions in the vendored craft.yml — see the build documentation.')
                                    ->scalarPrototype()->end()
                                ->end()
                                ->arrayNode('add')
                                    ->info("Extensions appended to the resolved set (the explicit list above, or craft.yml's default list) — see the build documentation.")
                                    ->scalarPrototype()->end()
                                ->end()
                                ->arrayNode('remove')
                                    ->info("Extensions subtracted from the resolved set (the explicit list above, or craft.yml's default list) — see the build documentation.")
                                    ->scalarPrototype()->end()
                                ->end()
                                ->arrayNode('extension_libs')
                                    ->defaultValue(['libavif', 'nghttp2', 'nghttp3', 'ngtcp2'])
                                    ->scalarPrototype()->end()
                                ->end()
                            ->end()
                        ->end()
                        ->arrayNode('exclude')
                            ->info('Paths kept out of the embedded application archive, relative to the project root. Replaces the defaults rather than adding to them; .git, var/cache, var/log and node_modules are always excluded regardless of this setting.')
                            ->defaultValue(['node_modules/', 'var/cache/', 'var/log/', '.git/', 'tests/'])
                            ->scalarPrototype()->end()
                        ->end()
                        ->arrayNode('hooks')
                            ->addDefaultsIfNotSet()
                            ->children()
                                ->scalarNode('install_check')
                                    ->defaultNull()
                                    ->info('Console command that exits 0 when the app is installed. Workers wait for it before consuming.')
                                ->end()
                                ->arrayNode('on_boot')
                                    ->info('Console commands run each time the binary starts.')
                                    ->defaultValue(['cache:clear'])
                                    ->scalarPrototype()->end()
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('multi_tenancy')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('enabled')
                            ->defaultFalse()
                            ->info('Enable multi-tenancy (data isolation per tenant).')
                        ->end()
                        ->scalarNode('session_key')
                            ->defaultValue('_tenant_id')
                            ->info('The session key holding the selected tenant id.')
                        ->end()
                        ->scalarNode('route_param')
                            ->defaultValue('tenant')
                            ->info('The route parameter holding the tenant id (route resolver).')
                        ->end()
                        ->booleanNode('validate_user_access')
                            ->defaultTrue()
                            ->info('Deny entering a tenant the authenticated user is not a member of.')
                        ->end()
                        ->booleanNode('require_tenant')
                            ->defaultTrue()
                            ->info('Require an authenticated user to always have a tenant in scope, redirecting to selection or onboarding otherwise.')
                        ->end()
                        ->scalarNode('default_route')
                            ->defaultNull()
                            ->info('Route to land on after selecting or creating a tenant, when no page was interrupted. Defaults to "/".')
                        ->end()
                        ->scalarNode('route_prefix')
                            ->defaultNull()
                            ->info('Keep the tenant in the URL and nowhere else, for example "/workspaces/{tenant}". Live Component, autocomplete and platform workspace URLs are then served under this prefix. Needs the route resolver on, the session and domain resolvers off, and a default_route.')
                        ->end()
                        ->arrayNode('onboarding')
                            ->addDefaultsIfNotSet()
                            ->children()
                                ->booleanNode('enabled')
                                    ->defaultTrue()
                                    ->info('Let users create workspaces, both their first and any after it. Disable for invite-only apps, where tenants are provisioned out of band.')
                                ->end()
                                ->scalarNode('form_type')
                                    ->defaultValue(TenantOnboardingType::class)
                                    ->info(sprintf('The form type used on the onboarding page. Must implement %s', FormTypeInterface::class))
                                    ->validate()
                                        ->ifTrue(static fn ($v): bool => ! is_string($v) || ! is_subclass_of($v, FormTypeInterface::class))
                                        ->thenInvalid(sprintf('The onboarding form type must implement %s', FormTypeInterface::class))
                                    ->end()
                                ->end()
                            ->end()
                        ->end()
                        ->arrayNode('roles')
                            ->info('The roles a member can hold in a tenant, highest first, starting with the built-in "owner": with the default, an owner outranks an admin, who outranks a member. TENANT_ROLE_<ROLE> means "this role or above". Members and invitations are managed by the second role and above (see the TENANT_MEMBERS_MANAGE and TENANT_INVITE permissions), and only an owner can hand out the owner role.')
                            ->defaultValue(['owner', 'admin', 'member'])
                            ->requiresAtLeastOneElement()
                            ->scalarPrototype()
                                ->cannotBeEmpty()
                            ->end()
                            ->beforeNormalization()
                                ->ifArray()
                                ->then(static fn (array $roles): array => array_values($roles))
                            ->end()
                            ->validate()
                                ->ifTrue(static fn (array $roles): bool => count($roles) !== count(array_unique($roles, SORT_REGULAR)))
                                ->thenInvalid('The roles must be unique.')
                            ->end()
                            ->validate()
                                ->ifTrue(static fn (array $roles): bool => $roles[0] !== TenantRole::OWNER)
                                ->thenInvalid('The first role must be "owner": it is the built-in role that owns a tenant.')
                            ->end()
                            ->validate()
                                ->ifTrue(static fn (array $roles): bool => array_any($roles, static fn (mixed $role): bool => ! is_string($role) || preg_match('/^[a-z][a-z0-9_]*$/', $role) !== 1))
                                ->thenInvalid('A role is lower case letters, digits and underscores, starting with a letter, such as "owner" or "billing_admin".')
                            ->end()
                        ->end()
                        ->arrayNode('invitations')
                            ->info('Inviting people to a tenant by email.')
                            ->addDefaultsIfNotSet()
                            ->children()
                                ->integerNode('lifetime')
                                    ->defaultValue(604800)
                                    ->min(60)
                                    ->info('How long an invitation link works, in seconds. Defaults to 7 days.')
                                ->end()
                                ->scalarNode('firewall')
                                    ->defaultValue('main')
                                    ->cannotBeEmpty()
                                    ->info('The firewall a person who signs up through an invitation is signed in on.')
                                ->end()
                                ->arrayNode('email')
                                    ->addDefaultsIfNotSet()
                                    ->children()
                                        ->scalarNode('template')
                                            ->defaultValue('@SolidWorxPlatform/Invitation/email.html.twig')
                                            ->info('The template of the invitation email. Receives invitation, tenant, inviter, role, acceptUrl and expiresAt.')
                                        ->end()
                                        ->scalarNode('subject')
                                            ->defaultNull()
                                            ->info('A translation key, or text, for the subject. Defaults to the platform\'s own, which names the workspace. "%tenant%" is replaced by its name.')
                                        ->end()
                                    ->end()
                                ->end()
                                ->arrayNode('expired_email')
                                    ->info('The email that tells the person who sent an invitation that nobody accepted it in time.')
                                    ->addDefaultsIfNotSet()
                                    ->children()
                                        ->booleanNode('enabled')
                                            ->defaultTrue()
                                            ->info('Send it. Invitations are marked as expired either way.')
                                        ->end()
                                        ->scalarNode('template')
                                            ->defaultValue('@SolidWorxPlatform/Invitation/expired.html.twig')
                                            ->cannotBeEmpty()
                                            ->info('The template of the email. Receives invitation, tenant, inviter and membersUrl.')
                                        ->end()
                                    ->end()
                                ->end()
                            ->end()
                        ->end()
                        ->arrayNode('models')
                            ->addDefaultsIfNotSet()
                            ->children()
                                ->scalarNode('tenant')
                                    ->defaultValue(Tenant::class)
                                    ->info(sprintf('The Tenant entity class. Must implement %s', TenantInterface::class))
                                    ->validate()
                                        ->ifTrue(static fn ($v): bool => ! is_string($v) || ! is_subclass_of($v, TenantInterface::class))
                                        ->thenInvalid(sprintf('The tenant entity must implement %s', TenantInterface::class))
                                    ->end()
                                ->end()
                                ->scalarNode('user_tenant')
                                    ->defaultValue(UserTenant::class)
                                    ->info(sprintf('The UserTenant (membership) entity class. Must implement %s', UserTenantInterface::class))
                                    ->validate()
                                        ->ifTrue(static fn ($v): bool => ! is_string($v) || ! is_subclass_of($v, UserTenantInterface::class))
                                        ->thenInvalid(sprintf('The user tenant entity must implement %s', UserTenantInterface::class))
                                    ->end()
                                ->end()
                            ->end()
                        ->end()
                        ->arrayNode('tenant_column')
                            ->addDefaultsIfNotSet()
                            ->info('The join column that tenant-aware entities use to point at their tenant.')
                            ->children()
                                ->scalarNode('name')
                                    ->defaultValue('tenant_id')
                                    ->cannotBeEmpty()
                                    ->info('The column name, for example "company_id" to keep an existing schema.')
                                ->end()
                                ->booleanNode('nullable')
                                    ->defaultTrue()
                                    ->info('Allow rows without a tenant. With false, inserting a tenant-aware row with no tenant in scope fails instead of creating a row no tenant can see.')
                                ->end()
                            ->end()
                        ->end()
                        ->arrayNode('resolvers')
                            ->addDefaultsIfNotSet()
                            ->children()
                                ->booleanNode('domain')
                                    ->defaultTrue()
                                    ->info('Resolve the tenant from a custom request host.')
                                ->end()
                                ->booleanNode('session')
                                    ->defaultTrue()
                                    ->info('Resolve the tenant from the session.')
                                ->end()
                                ->booleanNode('route')
                                    ->defaultFalse()
                                    ->info('Resolve the tenant from a route parameter.')
                                ->end()
                            ->end()
                        ->end()
                        ->arrayNode('write_guard')
                            ->addDefaultsIfNotSet()
                            ->children()
                                ->booleanNode('check_user_access')
                                    ->defaultTrue()
                                    ->info('Also verify the current user is a member of the tenant on write.')
                                ->end()
                                ->booleanNode('check_deletes')
                                    ->defaultFalse()
                                    ->info('Also refuse to delete an entity of another tenant.')
                                ->end()
                                ->booleanNode('check_relations')
                                    ->defaultFalse()
                                    ->info('Also refuse to save a relation to an entity of another tenant.')
                                ->end()
                                ->booleanNode('require_tenant')
                                    ->defaultFalse()
                                    ->info('Also refuse to save a tenant-aware entity without a tenant while no tenant is in scope.')
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                    ->validate()
                        ->ifTrue(static fn (array $config): bool => $config['route_prefix'] !== null && ! self::isTenantPrefix($config['route_prefix'], $config['route_param']))
                        ->thenInvalid('"route_prefix" must start with "/", not end with one, and contain the "route_param" in braces, such as "/workspaces/{tenant}".')
                    ->end()
                    ->validate()
                        ->ifTrue(static function (array $config): bool {
                            $expected = [
                                'route' => true,
                                'session' => false,
                                'domain' => false,
                            ];

                            // The keys come in the order the application wrote them.
                            return $config['route_prefix'] !== null
                                && (! is_array($config['resolvers']) || array_replace($expected, $config['resolvers']) !== $expected);
                        })
                        ->thenInvalid('With "route_prefix" the URL alone names the tenant: set "resolvers.route" to true, and "resolvers.session" and "resolvers.domain" to false.')
                    ->end()
                    ->validate()
                        ->ifTrue(static fn (array $config): bool => $config['route_prefix'] !== null && $config['default_route'] === null)
                        ->thenInvalid('"route_prefix" needs a "default_route" that takes the tenant: the page of a workspace people land on.')
                    ->end()
                ->end()
            ->end();
        // @formatter:on

        return $treeBuilder;
    }

    private static function isTenantPrefix(mixed $prefix, mixed $param): bool
    {
        return is_string($prefix) && is_string($param)
            && str_starts_with($prefix, '/')
            && ! str_ends_with($prefix, '/')
            && str_contains($prefix, '{' . $param . '}');
    }

    /**
     * The `platform.profile` section: the pages where a user maintains their own account.
     *
     * Both extension points live here. `form_type` swaps the edit form out for one that knows
     * about a custom user class, and `templates` swaps any of the three pages out for a template
     * of your own — although overriding a block of the shipped template is usually enough, and
     * survives platform upgrades better.
     */
    private function profileNode(): ArrayNodeDefinition
    {
        $node = new ArrayNodeDefinition('profile');

        // @formatter:off
        $node
            ->info('The user profile pages: details, edit, and change password.')
            ->addDefaultsIfNotSet()
            ->children()
                ->scalarNode('form_type')
                    ->defaultValue(ProfileType::class)
                    ->info(sprintf('The form type used to edit the profile. Must implement %s', FormTypeInterface::class))
                    ->validate()
                        ->ifTrue(static fn ($v): bool => ! is_string($v) || ! is_subclass_of($v, FormTypeInterface::class))
                        ->thenInvalid(sprintf('The profile form type must implement %s', FormTypeInterface::class))
                    ->end()
                ->end()
                ->arrayNode('templates')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('layout')
                            ->defaultValue('@SolidWorxPlatform/Profile/layout.html.twig')
                            ->info('The layout every profile page extends, exposed to Twig as the "profile_layout" global. It renders the profile navigation beside a "profile_content" block.')
                        ->end()
                        ->scalarNode('show')
                            ->defaultValue('@SolidWorxPlatform/Profile/show.html.twig')
                            ->info('The template showing the profile details.')
                        ->end()
                        ->scalarNode('edit')
                            ->defaultValue('@SolidWorxPlatform/Profile/edit.html.twig')
                            ->info('The template rendering the edit-profile form.')
                        ->end()
                        ->scalarNode('change_password')
                            ->defaultValue('@SolidWorxPlatform/Profile/change_password.html.twig')
                            ->info('The template rendering the change-password form.')
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('password')
                    ->info('The rules a user-chosen password has to satisfy.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->integerNode('min_length')
                            ->defaultValue(12)
                            ->min(1)
                            ->info('The minimum number of characters a password must have.')
                        ->end()
                        ->enumNode('strength')
                            ->values(PasswordStrengthLevel::values())
                            ->defaultValue(PasswordStrengthLevel::Medium->value)
                            ->info('The estimated strength a password must reach; "none" disables the check.')
                        ->end()
                        ->booleanNode('check_compromised')
                            ->defaultTrue()
                            ->info('Reject passwords that appear in a known data breach (calls the haveibeenpwned range API).')
                        ->end()
                    ->end()
                ->end()
            ->end();
        // @formatter:on

        return $node;
    }

    /**
     * The `platform.preferences` section: the user's timezone, locale and the preferences page.
     *
     * The defaults here are the last step of the fallback (user, then tenant, then these). The
     * Twig filters and `UserClock` work whether or not the page is enabled; `enabled` adds the
     * page, its menu entry and the listener that applies the user's locale to each request.
     */
    private function preferencesNode(): ArrayNodeDefinition
    {
        $node = new ArrayNodeDefinition('preferences');

        // @formatter:off
        $node
            ->info('User timezone, locale and formatting preferences.')
            ->addDefaultsIfNotSet()
            ->children()
                ->booleanNode('enabled')
                    ->defaultFalse()
                    ->info('Add the profile "Preferences" page and apply the signed-in user\'s locale to each request. Needs a user class that implements UserPreferencesAwareInterface (the platform User model does).')
                ->end()
                ->scalarNode('default_timezone')
                    ->defaultValue('UTC')
                    ->info('The IANA timezone used when neither the user nor the tenant has one, such as "Europe/Amsterdam".')
                    ->validate()
                        ->ifTrue(static fn ($v): bool => ! is_string($v) || ! in_array($v, timezone_identifiers_list(), strict: true))
                        ->thenInvalid('The default timezone must be an IANA timezone identifier, such as "Europe/Amsterdam".')
                    ->end()
                ->end()
                ->enumNode('default_time_format')
                    ->values(['12', '24'])
                    ->defaultValue('24')
                    ->info('The clock shown to users who have not chosen one: "12" (3:30 PM) or "24" (15:30).')
                ->end()
                ->enumNode('default_week_start')
                    ->values(['monday', 'sunday', 'saturday'])
                    ->defaultValue('monday')
                    ->info('The day the week starts on for users and tenants who have not chosen one: "monday", "sunday" or "saturday".')
                ->end()
                ->arrayNode('templates')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('edit')
                            ->defaultValue('@SolidWorxPlatform/Profile/preferences.html.twig')
                            ->info('The template rendering the preferences form.')
                        ->end()
                    ->end()
                ->end()
            ->end();
        // @formatter:on

        return $node;
    }

    /**
     * The `platform.soft_delete` section: the trash and the purge command.
     *
     * Soft deletion itself needs no configuration: an entity that implements SoftDeletableInterface
     * is soft-deleted and hidden from queries. The Trashable attribute lists it in the trash; this section sets the default retention.
     */
    private function softDeleteNode(): ArrayNodeDefinition
    {
        $node = new ArrayNodeDefinition('soft_delete');

        // @formatter:off
        $node
            ->info('Soft delete and the trash: how long items stay in the trash.')
            ->addDefaultsIfNotSet()
            ->children()
                ->integerNode('retention_days')
                    ->defaultValue(30)
                    ->min(0)
                    ->info('Days an item stays in the trash before platform:trash:purge deletes it for good. A type can set its own with the Trashable attribute.')
                ->end()
            ->end();
        // @formatter:on

        return $node;
    }
}
