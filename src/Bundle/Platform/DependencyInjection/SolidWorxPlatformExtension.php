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

namespace SolidWorx\Platform\PlatformBundle\DependencyInjection;

use DateTimeImmutable;
use Gedmo\SoftDeleteable\Filter\SoftDeleteableFilter;
use Knp\Menu\Provider\MenuProviderInterface;
use LogicException;
use Override;
use ReflectionMethod;
use Reflector;
use SolidWorx\Platform\PlatformBundle\Attributes\Menu\MenuBuilder;
use SolidWorx\Platform\PlatformBundle\Command\ExpireInvitationsCommand;
use SolidWorx\Platform\PlatformBundle\Config\PlatformConfiguration;
use SolidWorx\Platform\PlatformBundle\Controller\Profile\EditPreferences;
use SolidWorx\Platform\PlatformBundle\Controller\Security\Register;
use SolidWorx\Platform\PlatformBundle\Controller\Security\ResendTwoFactorCode;
use SolidWorx\Platform\PlatformBundle\Controller\Security\ResendVerificationEmail;
use SolidWorx\Platform\PlatformBundle\Controller\Security\ResetPassword\CheckResetPasswordEmail;
use SolidWorx\Platform\PlatformBundle\Controller\Security\ResetPassword\RequestResetPassword;
use SolidWorx\Platform\PlatformBundle\Controller\Security\ResetPassword\ResetPassword;
use SolidWorx\Platform\PlatformBundle\Controller\Security\SocialLoginController;
use SolidWorx\Platform\PlatformBundle\Controller\Security\TwoFactorConfiguration;
use SolidWorx\Platform\PlatformBundle\Controller\Security\VerifyEmail;
use SolidWorx\Platform\PlatformBundle\Controller\Tenant\Invitation\AcceptInvitation;
use SolidWorx\Platform\PlatformBundle\Controller\Tenant\Invitation\ManageInvitations;
use SolidWorx\Platform\PlatformBundle\Controller\Tenant\Members\CurrentTenant;
use SolidWorx\Platform\PlatformBundle\Controller\Tenant\Members\ManageMember;
use SolidWorx\Platform\PlatformBundle\Controller\Tenant\Members\ShowMembers;
use SolidWorx\Platform\PlatformBundle\Controller\Tenant\OnboardTenant;
use SolidWorx\Platform\PlatformBundle\Controller\Tenant\SelectTenant;
use SolidWorx\Platform\PlatformBundle\Controller\Tenant\TenantRedirector;
use SolidWorx\Platform\PlatformBundle\DataCollector\TenantDataCollector;
use SolidWorx\Platform\PlatformBundle\DependencyInjection\Extension\TwoFactorExtension;
use SolidWorx\Platform\PlatformBundle\Doctrine\EventListener\ResetLinkRemovalListener;
use SolidWorx\Platform\PlatformBundle\Doctrine\EventListener\TenantAwareListener;
use SolidWorx\Platform\PlatformBundle\Doctrine\EventListener\TenantMetadataListener;
use SolidWorx\Platform\PlatformBundle\Doctrine\EventListener\TenantWriteGuardListener;
use SolidWorx\Platform\PlatformBundle\Doctrine\Filter\TenantFilter;
use SolidWorx\Platform\PlatformBundle\Doctrine\Type\EncryptedStringType;
use SolidWorx\Platform\PlatformBundle\Doctrine\Type\URLType;
use SolidWorx\Platform\PlatformBundle\Enum\PasswordStrengthLevel;
use SolidWorx\Platform\PlatformBundle\Form\Type\Tenant\InvitationRegistrationType;
use SolidWorx\Platform\PlatformBundle\Form\Type\Tenant\TenantOnboardingType;
use SolidWorx\Platform\PlatformBundle\Kms\ColumnEncrypter;
use SolidWorx\Platform\PlatformBundle\Kms\Command\GenerateKeyCommand;
use SolidWorx\Platform\PlatformBundle\Kms\Command\RotateTenantKeyCommand;
use SolidWorx\Platform\PlatformBundle\Kms\KmsCacheWarmer;
use SolidWorx\Platform\PlatformBundle\Kms\KmsSupport;
use SolidWorx\Platform\PlatformBundle\Kms\LocalKeyGuardEnvelopeEncrypter;
use SolidWorx\Platform\PlatformBundle\Kms\LocalKeyManager;
use SolidWorx\Platform\PlatformBundle\Kms\TenantEnvelopeEncrypter;
use SolidWorx\Platform\PlatformBundle\Kms\TenantScopeRegistry;
use SolidWorx\Platform\PlatformBundle\Localization\UserLocaleListener;
use SolidWorx\Platform\PlatformBundle\Logger\Processor\TenantLoggingProcessor;
use SolidWorx\Platform\PlatformBundle\Menu\PreferencesMenuBuilder;
use SolidWorx\Platform\PlatformBundle\Menu\TwoFactorMenuBuilder;
use SolidWorx\Platform\PlatformBundle\Messenger\TenantMiddleware;
use SolidWorx\Platform\PlatformBundle\Model\TenantInterface;
use SolidWorx\Platform\PlatformBundle\Model\UserInterface;
use SolidWorx\Platform\PlatformBundle\Model\UserTenantInterface;
use SolidWorx\Platform\PlatformBundle\Money\Currency;
use SolidWorx\Platform\PlatformBundle\Money\Form\MoneyTransformer;
use SolidWorx\Platform\PlatformBundle\Money\Money;
use SolidWorx\Platform\PlatformBundle\Money\MoneyParseException;
use SolidWorx\Platform\PlatformBundle\Preferences\PreferenceProviderInterface;
use SolidWorx\Platform\PlatformBundle\Repository\InvitationRepository;
use SolidWorx\Platform\PlatformBundle\Repository\ResetPasswordRequestRepository;
use SolidWorx\Platform\PlatformBundle\Repository\TenantRepository;
use SolidWorx\Platform\PlatformBundle\Repository\UserTenantRepository;
use SolidWorx\Platform\PlatformBundle\Routing\TenantPrefixAccessListener;
use SolidWorx\Platform\PlatformBundle\Routing\TenantRequestContextSynchronizer;
use SolidWorx\Platform\PlatformBundle\Routing\TenantRouteLoader;
use SolidWorx\Platform\PlatformBundle\Security\EmailVerification\EmailVerifier;
use SolidWorx\Platform\PlatformBundle\Security\EmailVerification\SendVerificationEmailListener;
use SolidWorx\Platform\PlatformBundle\Security\EventListener\NoStoreListener;
use SolidWorx\Platform\PlatformBundle\Security\EventListener\TenantDomainLoginListener;
use SolidWorx\Platform\PlatformBundle\Security\Registration\RegisterUserHandler;
use SolidWorx\Platform\PlatformBundle\Security\ResetPassword\ResetPasswordMailer;
use SolidWorx\Platform\PlatformBundle\Security\ResetPassword\SendResetLinkHandler;
use SolidWorx\Platform\PlatformBundle\Security\SocialLogin\AccountLinker;
use SolidWorx\Platform\PlatformBundle\Security\SocialLogin\GoogleProvider;
use SolidWorx\Platform\PlatformBundle\Security\SocialLogin\SocialLogin;
use SolidWorx\Platform\PlatformBundle\Security\SocialLogin\SocialLoginAuthenticator;
use SolidWorx\Platform\PlatformBundle\Security\TwoFactor\TwoFactorManager;
use SolidWorx\Platform\PlatformBundle\Security\Voter\TenantCreationVoter;
use SolidWorx\Platform\PlatformBundle\Security\Voter\TenantRoleVoter;
use SolidWorx\Platform\PlatformBundle\Security\Voter\TenantVoter;
use SolidWorx\Platform\PlatformBundle\SoftDelete\SoftDeletableInterface;
use SolidWorx\Platform\PlatformBundle\Tenant\Invitation\DefaultInvitedUserFactory;
use SolidWorx\Platform\PlatformBundle\Tenant\Invitation\InvitationExpirer;
use SolidWorx\Platform\PlatformBundle\Tenant\Invitation\InvitationMailer;
use SolidWorx\Platform\PlatformBundle\Tenant\Invitation\InvitationManager;
use SolidWorx\Platform\PlatformBundle\Tenant\Invitation\InvitationTokens;
use SolidWorx\Platform\PlatformBundle\Tenant\Invitation\InvitedUserFactory;
use SolidWorx\Platform\PlatformBundle\Tenant\Member\MemberManager;
use SolidWorx\Platform\PlatformBundle\Tenant\Member\MemberSeats;
use SolidWorx\Platform\PlatformBundle\Tenant\Onboarding\DefaultTenantOnboarder;
use SolidWorx\Platform\PlatformBundle\Tenant\Onboarding\TenantOnboarder;
use SolidWorx\Platform\PlatformBundle\Tenant\Permission\TenantPermissionChecker;
use SolidWorx\Platform\PlatformBundle\Tenant\Permission\TenantPermissionVoter;
use SolidWorx\Platform\PlatformBundle\Tenant\Resolver\DomainTenantResolver;
use SolidWorx\Platform\PlatformBundle\Tenant\Resolver\RouteTenantResolver;
use SolidWorx\Platform\PlatformBundle\Tenant\Resolver\SessionTenantResolver;
use SolidWorx\Platform\PlatformBundle\Tenant\Role\TenantRoleProviderInterface;
use SolidWorx\Platform\PlatformBundle\Tenant\Role\TenantRoles;
use SolidWorx\Platform\PlatformBundle\Tenant\Scope\TenantScopeGuardListener;
use SolidWorx\Platform\PlatformBundle\Tenant\Scope\TenantScopeResolver;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantAccessValidationListener;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantContext;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantFilterSynchronizer;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantLock;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantManager;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantRequestListener;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantSessionStorage;
use SolidWorx\Platform\PlatformBundle\Twig\Components\Security\TwoFactor;
use SolidWorx\Platform\PlatformBundle\Twig\Components\Tenant\Members;
use SolidWorx\Platform\PlatformBundle\Twig\Components\Tenant\Switcher;
use SolidWorx\Platform\PlatformBundle\Validator\Constraint\TwoFactorCodeValidator;
use Symfony\Component\AssetMapper\AssetMapperInterface;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\Argument\ServiceClosureArgument;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;
use Symfony\Component\DependencyInjection\Parameter;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\KeyManagement\KeyManagementBundle;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Webmozart\Assert\Assert;
use function array_column;
use function array_fill_keys;
use function array_filter;
use function interface_exists;

/**
 * @phpstan-type MultiTenancyConfig array{
 *   enabled: bool,
 *   session_key: string,
 *   route_param: string,
 *   validate_user_access: bool,
 *   require_tenant: bool,
 *   default_route: string|null,
 *   route_prefix: string|null,
 *   roles: list<string>,
 *   invitations: array{lifetime: int, firewall: string, email: array{template: string, subject: string|null}, expired_email: array{enabled: bool, template: string}},
 *   onboarding: array{enabled: bool, form_type: class-string},
 *   models: array{tenant: class-string, user_tenant: class-string},
 *   tenant_column: array{name: string, nullable: bool},
 *   resolvers: array{domain: bool, session: bool, route: bool},
 *   write_guard: array{check_user_access: bool, check_deletes: bool, check_relations: bool, require_tenant: bool}
 * }
 *
 * @phpstan-type ProfileConfig array{
 *   form_type: class-string,
 *   templates: array{layout: string, show: string, edit: string, change_password: string, change_email: string},
 *   password: array{min_length: int, strength: string, check_compromised: bool}
 * }
 *
 * @phpstan-type PreferencesConfig array{
 *   enabled: bool,
 *   default_timezone: string,
 *   default_time_format: string,
 *   default_week_start: string,
 *   templates: array{edit: string}
 * }
 *
 * @phpstan-type SoftDeleteConfig array{
 *   retention_days: int
 * }
 *
 * @phpstan-type EmailVerificationConfig array{
 *   enabled: bool,
 *   lifetime: int,
 *   firewall: string,
 *   confirm_template: string,
 *   banner_template: string,
 *   email: array{template: string, subject: string}
 * }
 *
 * @phpstan-type ResetPasswordConfig array{
 *   enabled: bool,
 *   lifetime: int,
 *   throttle_limit: int,
 *   enable_garbage_collection: bool,
 *   firewall: string,
 *   rate_limit: array{enabled: bool, limit: int, interval: string},
 *   templates: array{request: string, check_email: string, reset: string},
 *   email: array{template: string, subject: string}
 * }
 *
 * @phpstan-type RegistrationConfig array{
 *   enabled: bool,
 *   firewall: string,
 *   form_type: class-string,
 *   templates: array{register: string, check_email: string},
 * }
 * @phpstan-type SocialLoginConfig array{
 *   enabled: bool,
 *   firewall: string,
 *   google: array{client_id: string|null, client_secret: string|null},
 * }
 * @phpstan-type PlatformConfig array{
 *   name: string,
 *   version: string,
 *   security: array{
 *     base_url: string|null,
 *     no_store: bool,
 *     access_decision: array{strategies: array<string, string>},
 *     two_factor: array{enabled: bool, base_template: string|null, configure_template: string, encryption_key: string|null},
 *     notice_email: array{template: string},
 *     registration: RegistrationConfig,
 *     social_login: SocialLoginConfig,
 *     email_verification: EmailVerificationConfig,
 *     reset_password: ResetPasswordConfig
 *   },
 *   doctrine: array{types: array{enable_utc_date: bool, utc_date_class: class-string<DateTimeImmutable>}},
 *   models: array{user: string},
 *   profile: ProfileConfig,
 *   preferences: PreferencesConfig,
 *   soft_delete: SoftDeleteConfig,
 *   kms: array{enabled: bool|null, dsn: string, key_id: string, allow_local_key_in_prod: bool},
 *   build: array{
 *     name: string|null,
 *     description: string,
 *     binary_name: string|null,
 *     env_prefix: string|null,
 *     default_port: string,
 *     output_dir: string,
 *     work_dir: string,
 *     php: array{version: string|null, extensions: list<string>, add: list<string>, remove: list<string>, extension_libs: list<string>},
 *     exclude: list<string>,
 *     hooks: array{install_check: string|null, on_boot: list<string>}
 *   },
 *   multi_tenancy: MultiTenancyConfig
 * }
 */
final class SolidWorxPlatformExtension extends Extension implements PrependExtensionInterface
{
    /**
     * Tenancy service ids removed when multi-tenancy is disabled.
     *
     * @var list<class-string>
     */
    private const array MULTI_TENANCY_SERVICES = [
        TenantContext::class,
        TenantManager::class,
        TenantFilterSynchronizer::class,
        TenantAccessValidationListener::class,
        TenantRequestListener::class,
        TenantMetadataListener::class,
        TenantAwareListener::class,
        TenantWriteGuardListener::class,
        DomainTenantResolver::class,
        SessionTenantResolver::class,
        RouteTenantResolver::class,
        TenantVoter::class,
        TenantRepository::class,
        UserTenantRepository::class,
        SelectTenant::class,
        OnboardTenant::class,
        TenantRedirector::class,
        TenantCreationVoter::class,
        TenantDataCollector::class,
        TenantLoggingProcessor::class,
        TenantLock::class,
        TenantSessionStorage::class,
        TenantScopeResolver::class,
        TenantScopeGuardListener::class,
        TenantDomainLoginListener::class,
        TenantOnboardingType::class,
        DefaultTenantOnboarder::class,
        Switcher::class,
        Members::class,
        TenantRoleVoter::class,
        TenantPermissionVoter::class,
        TenantPermissionChecker::class,
        MemberManager::class,
        MemberSeats::class,
        InvitationManager::class,
        InvitationExpirer::class,
        ExpireInvitationsCommand::class,
        InvitationMailer::class,
        InvitationTokens::class,
        InvitationRepository::class,
        InvitationRegistrationType::class,
        ShowMembers::class,
        ManageMember::class,
        ManageInvitations::class,
        AcceptInvitation::class,
        CurrentTenant::class,
        TenantRouteLoader::class,
        TenantRequestContextSynchronizer::class,
        TenantPrefixAccessListener::class,
    ];

    /**
     * The rate limiter guarding the reset-password request form, per IP address.
     */
    private const string RESET_PASSWORD_LIMITER = 'solidworx_platform_reset_password';

    /**
     * @var PlatformConfig|null
     */
    private ?array $config = null;

    /**
     * Whether prepend() saw KeyManagementBundle; null until it runs.
     */
    private ?bool $keyManagementRegistered = null;

    /**
     * @param array<string, mixed> $rawSection The raw (unvalidated) `platform:` config section.
     * @param bool|null $kmsAvailable Overrides KmsSupport::isAvailable(); a test seam.
     */
    public function __construct(
        private readonly array $rawSection,
        private readonly ?bool $kmsAvailable = null,
    ) {
        Assert::allString(array_keys($rawSection));
    }

    #[Override]
    public function load(array $configs, ContainerBuilder $container): void
    {
        $config = $this->getConfig();

        $loader = new PhpFileLoader($container, new FileLocator(__DIR__ . '/../Resources/config'));
        $loader->import('services.php');

        // Money's value objects, its exception and the form transformer are built by hand, never injected.
        foreach ([Money::class, Currency::class, MoneyParseException::class, MoneyTransformer::class] as $class) {
            $container->removeDefinition($class);
        }

        $container->setParameter('solidworx_platform.app.name', $config['name']);
        $container->setParameter('solidworx_platform.doctrine.types.enable_utc_date', $config['doctrine']['types']['enable_utc_date']);
        $container->setParameter('solidworx_platform.doctrine.types.utc_date_class', $config['doctrine']['types']['utc_date_class']);

        $container->registerForAutoconfiguration(MenuProviderInterface::class)
            ->addTag('knp_menu.provider');

        $container->registerAttributeForAutoconfiguration(MenuBuilder::class, static function (ChildDefinition $definition, MenuBuilder $attribute, Reflector $reflector): void {
            if (! $reflector instanceof ReflectionMethod) {
                return;
            }

            $definition->addTag(Util::tag('menu.builder'), [
                'alias' => $attribute->name,
                'method' => $reflector->getName(),
                'priority' => $attribute->priority,
                'role' => $attribute->role,
            ]);
        });

        $container->setParameter('solidworx_platform.models.user', $config['models']['user']);
        $container->setParameter('solidworx_platform.build', $this->resolveBuildConfig($config));
        // Merged over the application's map rather than replaced by it: an application adding an
        // attribute of its own must not silently drop the platform's, whose whole point is that a
        // refusal counts.
        $container->setParameter(
            'solidworx_platform.security.access_decision.strategies',
            PlatformConfiguration::PLATFORM_ACCESS_DECISION_STRATEGIES + $config['security']['access_decision']['strategies'],
        );

        // Without a URL of its own, the platform uses the one the application already gave the router
        // for console commands. Either may be an %env()%, resolved when the service is first built, so
        // a value from the secrets vault or set after installation works.
        $container->setParameter('solidworx_platform.security.base_url', $config['security']['base_url'] ?? '%router.request_context.base_url%');

        if (! $config['security']['no_store']) {
            $container->removeDefinition(NoStoreListener::class);
        }

        $this->loadProfile($container, $config['profile']);

        $this->loadPreferences($container, $config['preferences']);

        $this->loadSoftDelete($container, $config['soft_delete']);

        $container->setParameter('solidworx_platform.security.two_factor.enabled', $config['security']['two_factor']['enabled']);
        $container->setParameter('solidworx_platform.security.two_factor.configure_template', $config['security']['two_factor']['configure_template']);
        $container->setParameter('solidworx_platform.security.two_factor.encryption_key', $config['security']['two_factor']['encryption_key']);
        $container->setParameter('solidworx_platform.security.notice_email.template', $config['security']['notice_email']['template']);

        if (! $config['security']['two_factor']['enabled']) {
            $container->removeDefinition(ResendTwoFactorCode::class);
            $container->removeDefinition(TwoFactorConfiguration::class);
            // Dropping the builder keeps the "Two-factor authentication" entry — and the link to
            // the route it would generate — out of the user menu entirely.
            $container->removeDefinition(TwoFactorMenuBuilder::class);
            $container->removeDefinition(TwoFactorCodeValidator::class);
            $container->removeDefinition(TwoFactor::class);
            $container->removeDefinition(TwoFactorManager::class);
        }

        $this->loadEmailVerification($container, $config['security']['email_verification']);

        $this->loadResetPassword($container, $config['security']['reset_password']);

        $this->loadRegistration($container, $config['security']['registration']);

        $this->loadSocialLogin($container, $config['security']['social_login']);

        $this->loadMultiTenancy($container, $config['multi_tenancy']);

        $container->setParameter('solidworx_platform.kms.default_dsn', 'sodium+dir://%kernel.project_dir%/config/kms?ext=.key');
        $kmsEnabled = $this->isKmsEnabled();
        $container->setParameter('solidworx_platform.kms.enabled', $kmsEnabled);
        $container->setParameter('solidworx_platform.kms.dsn', $config['kms']['dsn']);
        $container->setParameter('solidworx_platform.kms.key_id', $config['kms']['key_id']);
        $container->setParameter('solidworx_platform.kms.allow_local_key_in_prod', $config['kms']['allow_local_key_in_prod']);

        if ($kmsEnabled && $this->keyManagementRegistered === false) {
            // Without the bundle there is no stored encrypter to guard or scope per tenant; refuse
            // loudly instead of failing later on a missing service, or silently encrypting nothing.
            throw new LogicException('Encrypted columns are enabled, but KeyManagementBundle is not registered: require symfony/framework-bundle ^8.2 (which registers it) or register ' . KeyManagementBundle::class . ' in your kernel, or set platform.kms.enabled: false.');
        }

        if ($kmsEnabled) {
            $container->getDefinition(LocalKeyManager::class)
                ->setArguments([
                    '%solidworx_platform.kms.dsn%',
                    '%solidworx_platform.kms.key_id%',
                    '%kernel.environment%',
                    '%solidworx_platform.kms.allow_local_key_in_prod%',
                    new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE),
                    '%env(default::KMS_STORE_SECRET)%',
                ]);

            // Lazy: building the manager resolves KMS_DSN, which a production warm-up may not have.
            $container->getDefinition(KmsCacheWarmer::class)
                ->setArguments([
                    '%kernel.environment%',
                    new ServiceClosureArgument(new Reference(LocalKeyManager::class)),
                ]);

            // Priority 5: inside the traceable wrapper (0), outside the tenant decorator (10).
            $container->getDefinition(LocalKeyGuardEnvelopeEncrypter::class)
                ->setDecoratedService('key_management.stored_envelope_encrypter', priority: 5)
                ->setArguments([
                    new Reference('.inner'),
                    new Reference(LocalKeyManager::class),
                ]);
        } else {
            $container->removeDefinition(LocalKeyManager::class);
            $container->removeDefinition(KmsCacheWarmer::class);
            $container->removeDefinition(LocalKeyGuardEnvelopeEncrypter::class);
            $container->removeDefinition(GenerateKeyCommand::class);
            $container->removeDefinition(ColumnEncrypter::class);
        }

        if ($kmsEnabled && $config['multi_tenancy']['enabled']) {
            // In debug a newly encrypted column must count at once, not after a cache clear.
            $container->getDefinition(TenantScopeRegistry::class)
                ->setArguments($container->getParameter('kernel.debug') === true ? [new Reference('doctrine'), null] : [
                    new Reference('doctrine'),
                    new Reference('cache.system'),
                    // Set by the dumped container, as for cache.system's own namespace.
                    new Parameter('container.build_id'),
                ]);

            // Priority 10 runs before KeyManagementPass's traceable decorator (priority 0), which
            // therefore wraps this one in debug, so the profiler still sees every call.
            $container->getDefinition(TenantEnvelopeEncrypter::class)
                ->setDecoratedService('key_management.stored_envelope_encrypter', priority: 10)
                ->setArguments([
                    new Reference('.inner'),
                    new Reference(TenantScopeRegistry::class),
                    new Reference(TenantContext::class),
                ]);
        } else {
            $container->removeDefinition(TenantScopeRegistry::class);
            $container->removeDefinition(TenantEnvelopeEncrypter::class);
            $container->removeDefinition(RotateTenantKeyCommand::class);
        }
    }

    private function isKmsEnabled(): bool
    {
        $available = $this->kmsAvailable ?? KmsSupport::isAvailable();
        $enabled = $this->getConfig()['kms']['enabled'];

        if ($enabled === true && ! $available) {
            throw new InvalidConfigurationException('platform.kms.enabled is true, but encrypted columns need symfony/doctrine-orm-key-management installed, doctrine/orm ^3 and doctrine/dbal ^4.6.');
        }

        return $enabled ?? $available;
    }

    /**
     * With verification disabled the kernel does not register SymfonyCastsVerifyEmailBundle, so
     * everything that signs or checks a link is removed. The gate stays and answers "not gated",
     * so application code injecting it keeps working either way.
     *
     * @param EmailVerificationConfig $config
     */
    private function loadEmailVerification(ContainerBuilder $container, array $config): void
    {
        $container->setParameter('solidworx_platform.security.email_verification.enabled', $config['enabled']);
        $container->setParameter('solidworx_platform.security.email_verification.firewall', $config['firewall']);
        $container->setParameter('solidworx_platform.security.email_verification.confirm_template', $config['confirm_template']);
        $container->setParameter('solidworx_platform.security.email_verification.banner_template', $config['banner_template']);
        $container->setParameter('solidworx_platform.security.email_verification.email.template', $config['email']['template']);
        $container->setParameter('solidworx_platform.security.email_verification.email.subject', $config['email']['subject']);

        if (! $config['enabled']) {
            $container->removeDefinition(EmailVerifier::class);
            $container->removeDefinition(SendVerificationEmailListener::class);
            $container->removeDefinition(VerifyEmail::class);
            $container->removeDefinition(ResendVerificationEmail::class);
        }
    }

    /**
     * With reset disabled the kernel does not register SymfonyCastsResetPasswordBundle and the
     * request entity is not mapped, so everything built on them goes too.
     *
     * @param ResetPasswordConfig $config
     */
    private function loadResetPassword(ContainerBuilder $container, array $config): void
    {
        $container->setParameter('solidworx_platform.security.reset_password.enabled', $config['enabled']);
        $container->setParameter('solidworx_platform.security.reset_password.firewall', $config['firewall']);
        $container->setParameter('solidworx_platform.security.reset_password.templates.request', $config['templates']['request']);
        $container->setParameter('solidworx_platform.security.reset_password.templates.check_email', $config['templates']['check_email']);
        $container->setParameter('solidworx_platform.security.reset_password.templates.reset', $config['templates']['reset']);
        $container->setParameter('solidworx_platform.security.reset_password.email.template', $config['email']['template']);
        $container->setParameter('solidworx_platform.security.reset_password.email.subject', $config['email']['subject']);

        if (! $config['enabled']) {
            $container->removeDefinition(RequestResetPassword::class);
            $container->removeDefinition(CheckResetPasswordEmail::class);
            $container->removeDefinition(ResetPassword::class);
            $container->removeDefinition(ResetPasswordRequestRepository::class);
            $container->removeDefinition(ResetLinkRemovalListener::class);

            return;
        }

        // Security/ResetPassword is kept out of the resource loader for its entity, so the mailer
        // is registered here, and only while reset password is enabled.
        $container->register(ResetPasswordMailer::class)
            ->setAutowired(autowired: true)
            ->setAutoconfigured(autoconfigured: true);
        $container->register(SendResetLinkHandler::class)
            ->setAutowired(autowired: true)
            ->setAutoconfigured(autoconfigured: true);

        if ($config['rate_limit']['enabled']) {
            $container->getDefinition(RequestResetPassword::class)
                ->setArgument('$limiter', new Reference('limiter.' . self::RESET_PASSWORD_LIMITER));
        }
    }

    /**
     * @param RegistrationConfig $config
     */
    private function loadRegistration(ContainerBuilder $container, array $config): void
    {
        $container->setParameter('solidworx_platform.security.registration.enabled', $config['enabled']);
        $container->setParameter('solidworx_platform.security.registration.firewall', $config['firewall']);
        $container->setParameter('solidworx_platform.security.registration.form_type', $config['form_type']);
        $container->setParameter('solidworx_platform.security.registration.templates.register', $config['templates']['register']);
        $container->setParameter('solidworx_platform.security.registration.templates.check_email', $config['templates']['check_email']);

        if (! $config['enabled']) {
            $container->removeDefinition(Register::class);
            $container->removeDefinition(RegisterUserHandler::class);
        }
    }

    /**
     * @param SocialLoginConfig $config
     */
    private function loadSocialLogin(ContainerBuilder $container, array $config): void
    {
        $container->setParameter('solidworx_platform.security.social_login.enabled', $config['enabled']);
        $container->setParameter('solidworx_platform.security.social_login.firewall', $config['firewall']);

        if (! $config['enabled']) {
            $container->removeDefinition(SocialLogin::class);
            $container->removeDefinition(AccountLinker::class);
            $container->removeDefinition(SocialLoginAuthenticator::class);
            $container->removeDefinition(SocialLoginController::class);
        }

        if (! $config['enabled'] || $config['google']['client_id'] === null) {
            $container->removeDefinition(GoogleProvider::class);
        }
    }

    /**
     * @param ProfileConfig $config
     */
    private function loadProfile(ContainerBuilder $container, array $config): void
    {
        $container->setParameter('solidworx_platform.profile.form_type', $config['form_type']);
        $container->setParameter('solidworx_platform.profile.templates.layout', $config['templates']['layout']);
        $container->setParameter('solidworx_platform.profile.templates.show', $config['templates']['show']);
        $container->setParameter('solidworx_platform.profile.templates.edit', $config['templates']['edit']);
        $container->setParameter('solidworx_platform.profile.templates.change_password', $config['templates']['change_password']);
        $container->setParameter('solidworx_platform.profile.templates.change_email', $config['templates']['change_email']);
        $container->setParameter('solidworx_platform.profile.password.min_length', $config['password']['min_length']);
        // Stored as the enum rather than its backing value, so PasswordPolicy receives something
        // already validated instead of re-parsing a string it would have to guard against.
        $container->setParameter('solidworx_platform.profile.password.strength', PasswordStrengthLevel::from($config['password']['strength']));
        $container->setParameter('solidworx_platform.profile.password.check_compromised', $config['password']['check_compromised']);
    }

    /**
     * The defaults are always parameters, because the Twig filters and the clock read them whether or
     * not the page is enabled. Only the page, its menu entry and the locale listener are opt-in.
     *
     * @param PreferencesConfig $config
     */
    private function loadPreferences(ContainerBuilder $container, array $config): void
    {
        $container->setParameter('solidworx_platform.preferences.enabled', $config['enabled']);
        $container->setParameter('solidworx_platform.preferences.default_timezone', $config['default_timezone']);
        $container->setParameter('solidworx_platform.preferences.default_time_format', $config['default_time_format']);
        $container->setParameter('solidworx_platform.preferences.default_week_start', $config['default_week_start']);
        $container->setParameter('solidworx_platform.preferences.templates.edit', $config['templates']['edit']);

        $container->registerForAutoconfiguration(PreferenceProviderInterface::class)
            ->addTag('platform.preference_provider');

        if (! $config['enabled']) {
            $container->removeDefinition(EditPreferences::class);
            $container->removeDefinition(PreferencesMenuBuilder::class);
            $container->removeDefinition(UserLocaleListener::class);
        }
    }

    /**
     * @param SoftDeleteConfig $config
     */
    private function loadSoftDelete(ContainerBuilder $container, array $config): void
    {
        $container->setParameter('solidworx_platform.soft_delete.retention_days', $config['retention_days']);
    }

    /**
     * @param MultiTenancyConfig $config
     */
    private function loadMultiTenancy(ContainerBuilder $container, array $config): void
    {
        $container->setParameter('solidworx_platform.multi_tenancy.enabled', $config['enabled']);
        $container->setParameter('solidworx_platform.multi_tenancy.session_key', $config['session_key']);
        $container->setParameter('solidworx_platform.multi_tenancy.route_param', $config['route_param']);
        $container->setParameter('solidworx_platform.multi_tenancy.validate_user_access', $config['validate_user_access']);
        $container->setParameter('solidworx_platform.multi_tenancy.models.tenant', $config['models']['tenant']);
        $container->setParameter('solidworx_platform.multi_tenancy.models.user_tenant', $config['models']['user_tenant']);
        $container->setParameter('solidworx_platform.multi_tenancy.tenant_column.name', $config['tenant_column']['name']);
        $container->setParameter('solidworx_platform.multi_tenancy.tenant_column.nullable', $config['tenant_column']['nullable']);
        $container->setParameter('solidworx_platform.multi_tenancy.write_guard.check_user_access', $config['write_guard']['check_user_access']);
        $container->setParameter('solidworx_platform.multi_tenancy.write_guard.check_deletes', $config['write_guard']['check_deletes']);
        $container->setParameter('solidworx_platform.multi_tenancy.write_guard.check_relations', $config['write_guard']['check_relations']);
        $container->setParameter('solidworx_platform.multi_tenancy.write_guard.require_tenant', $config['write_guard']['require_tenant']);
        $container->setParameter('solidworx_platform.multi_tenancy.require_tenant', $config['require_tenant']);
        $container->setParameter('solidworx_platform.multi_tenancy.default_route', $config['default_route']);
        $container->setParameter('solidworx_platform.multi_tenancy.route_prefix', $config['route_prefix']);
        $container->setParameter('solidworx_platform.multi_tenancy.roles', $config['roles']);
        $container->setParameter('solidworx_platform.multi_tenancy.invitations.lifetime', $config['invitations']['lifetime']);
        $container->setParameter('solidworx_platform.multi_tenancy.invitations.firewall', $config['invitations']['firewall']);
        $container->setParameter('solidworx_platform.multi_tenancy.invitations.email.template', $config['invitations']['email']['template']);
        $container->setParameter('solidworx_platform.multi_tenancy.invitations.email.subject', $config['invitations']['email']['subject']);
        $container->setParameter('solidworx_platform.multi_tenancy.invitations.expired_email.enabled', $config['invitations']['expired_email']['enabled']);
        $container->setParameter('solidworx_platform.multi_tenancy.invitations.expired_email.template', $config['invitations']['expired_email']['template']);
        $container->setParameter('solidworx_platform.multi_tenancy.onboarding.enabled', $config['onboarding']['enabled']);
        $container->setParameter('solidworx_platform.multi_tenancy.onboarding.form_type', $config['onboarding']['form_type']);

        // Signing up needs it too.
        $container->setAlias(InvitedUserFactory::class, DefaultInvitedUserFactory::class);

        if (! $config['enabled']) {
            foreach (self::MULTI_TENANCY_SERVICES as $serviceId) {
                $container->removeDefinition($serviceId);
            }

            return;
        }

        $container->setAlias(TenantOnboarder::class, DefaultTenantOnboarder::class);
        $container->setAlias(TenantRoleProviderInterface::class, TenantRoles::class);

        // The onboarding services stay registered even when onboarding is disabled. Its route is
        // discovered from the controller's #[Route] attribute regardless, so removing the service
        // would turn a request to /tenant/onboarding into a service-resolution failure rather than
        // the 404 the controller already produces.

        if (! $config['require_tenant']) {
            $container->removeDefinition(TenantScopeGuardListener::class);
            $container->removeDefinition(TenantScopeResolver::class);
        }

        if (! $config['resolvers']['domain']) {
            $container->removeDefinition(DomainTenantResolver::class);

            // Without domain resolution there is no custom-domain login to verify.
            $container->removeDefinition(TenantDomainLoginListener::class);
        }

        if (! $config['validate_user_access']) {
            $container->removeDefinition(TenantDomainLoginListener::class);
        }

        if (! $config['resolvers']['session']) {
            $container->removeDefinition(SessionTenantResolver::class);
        }

        if (! $config['resolvers']['route']) {
            $container->removeDefinition(RouteTenantResolver::class);
        }

        if ($config['route_prefix'] === null) {
            $container->removeDefinition(TenantRouteLoader::class);
            $container->removeDefinition(TenantRequestContextSynchronizer::class);
            $container->removeDefinition(TenantPrefixAccessListener::class);
        }

        // The Messenger integration is optional: only register the middleware, and the schedule that
        // needs Messenger to run, when the component is installed. Add it to your bus middleware to propagate the tenant across the bus.
        if (interface_exists(MiddlewareInterface::class)) {
            $container->register(TenantMiddleware::class, TenantMiddleware::class)
                ->setAutowired(autowired: true)
                ->setAutoconfigured(autoconfigured: true);

            $container->getDefinition(ExpireInvitationsCommand::class)->addTag('scheduler.task', [
                'trigger' => 'cron',
                'expression' => '#daily',
                'schedule' => 'invitation_expiry',
            ]);
        }
    }

    /**
     * Identity defaults cascade: the build name falls back to the platform name, the binary name to
     * a slug of it, and the environment prefix to the upper-cased binary name. Resolving here rather
     * than in the tree keeps the fallbacks in one place, where the sibling `name` is visible.
     *
     * @param PlatformConfig $config
     *
     * @return array<string, mixed>
     */
    private function resolveBuildConfig(array $config): array
    {
        $build = $config['build'];

        $name = $build['name'] ?? $config['name'];
        $binaryName = $build['binary_name'] ?? $this->slug($name);
        $envPrefix = $build['env_prefix'] ?? strtoupper(str_replace('-', '_', $binaryName));

        $build['name'] = $name;
        $build['binary_name'] = $binaryName;
        $build['env_prefix'] = $envPrefix;

        return $build;
    }

    private function slug(string $value): string
    {
        $slug = strtolower(trim((string) preg_replace('/[^A-Za-z0-9]+/', '-', $value), '-'));

        return $slug === '' ? 'app' : $slug;
    }

    #[Override]
    public function prepend(ContainerBuilder $container): void
    {
        $config = $this->getConfig();
        $this->keyManagementRegistered = $container->hasExtension('key_management');

        if ($container->hasExtension('doctrine')) {
            $orm = [
                // Gedmo's filter hides soft-deleted rows of SoftDeletableInterface entities; other entities are untouched.
                'filters' => [
                    SoftDeletableInterface::FILTER => [
                        'class' => SoftDeleteableFilter::class,
                        'enabled' => true,
                    ],
                ],
                'mappings' => [
                    'Platform' => [
                        'is_bundle' => false,
                        'type' => 'attribute',
                        'dir' => __DIR__ . '/../Model',
                        'prefix' => 'SolidWorx\Platform\PlatformBundle\Model',
                        'alias' => 'Platform',
                    ],
                    'SolidWorxPlatformMoney' => [
                        'is_bundle' => false,
                        'type' => 'attribute',
                        'dir' => __DIR__ . '/../Money',
                        'prefix' => 'SolidWorx\Platform\PlatformBundle\Money',
                        'alias' => 'PlatformMoney',
                    ],
                    'SolidWorxPlatformBundle' => [
                        'is_bundle' => true,
                        'type' => 'attribute',
                        'dir' => 'Entity',
                        'prefix' => 'SolidWorx\Platform\PlatformBundle\Entity',
                        'alias' => 'PlatformEntity',
                    ],
                ],
                'resolve_target_entities' => [
                    UserInterface::class => $config['models']['user'],
                    TenantInterface::class => $config['multi_tenancy']['models']['tenant'],
                    UserTenantInterface::class => $config['multi_tenancy']['models']['user_tenant'],
                ],
            ];

            if ($config['security']['reset_password']['enabled']) {
                $orm['mappings']['SolidWorxPlatformResetPassword'] = [
                    'is_bundle' => false,
                    'type' => 'attribute',
                    'dir' => __DIR__ . '/../Security/ResetPassword',
                    'prefix' => 'SolidWorx\Platform\PlatformBundle\Security\ResetPassword',
                    'alias' => 'PlatformResetPassword',
                ];
            }

            if ($config['multi_tenancy']['enabled']) {
                $orm['mappings']['SolidWorxPlatformBundle'] = [
                    'is_bundle' => false,
                    'type' => 'attribute',
                    'dir' => __DIR__ . '/../Entity',
                    'prefix' => 'SolidWorx\Platform\PlatformBundle\Entity',
                    'alias' => 'PlatformEntity',
                ];

                $orm['filters'][TenantFilter::NAME] = [
                    'class' => TenantFilter::class,
                    'enabled' => false,
                ];
            }

            $container->prependExtensionConfig(
                'doctrine',
                [
                    'dbal' => [
                        'types' => [
                            URLType::NAME => URLType::class,
                            EncryptedStringType::NAME => EncryptedStringType::class,
                        ],
                    ],
                    'orm' => $orm,
                ]
            );
        }

        if ($container->hasExtension('twig')) {
            $path = __DIR__ . '/../Resources/views';

            $container->prependExtensionConfig(
                'twig',
                [
                    'paths' => [
                        $path => 'Platform',
                    ],
                    'globals' => [
                        // Lets shared layouts reference tenancy-only components without exploding
                        // when multi-tenancy is switched off and those services are gone.
                        'platform_multi_tenancy_enabled' => $config['multi_tenancy']['enabled'],
                        // Lets the login and change-password pages link to the reset form only
                        // when its route exists.
                        'platform_reset_password_enabled' => $config['security']['reset_password']['enabled'],
                        'platform_registration_enabled' => $config['security']['registration']['enabled'],
                    ],
                ]
            );
        }

        if ($this->isAssetMapperAvailable($container)) {
            $container->prependExtensionConfig('framework', [
                'asset_mapper' => [
                    'paths' => [
                        __DIR__ . '/../../../../assets' => '@solidworx/platform',
                    ],
                ],
            ]);
        }

        if ($config['security']['two_factor']['enabled']) {
            TwoFactorExtension::enable(
                $container,
                [
                    'name' => $config['name'],
                    'base_template' => $config['security']['two_factor']['base_template'] ?? '',
                ]
            );
        }

        if ($container->hasExtension('knp_menu')) {
            $container->prependExtensionConfig(
                'knp_menu',
                [
                    'twig' => [
                        'template' => '@SolidWorxPlatform/Menu/menu.html.twig',
                    ],
                    'default_renderer' => 'twig',
                    'providers' => [
                        'builder_alias' => false,
                    ],
                ]
            );
        }

        if ($container->hasExtension('symfonycasts_verify_email')) {
            $container->prependExtensionConfig('symfonycasts_verify_email', [
                'lifetime' => $config['security']['email_verification']['lifetime'],
            ]);
        }

        $container->prependExtensionConfig('framework', [
            'rate_limiter' => [
                // Sign-ups, per IP address. Roomy, because a whole office can share one.
                'solidworx_platform_registration' => [
                    'policy' => 'sliding_window',
                    'limit' => 10,
                    'interval' => '1 hour',
                ],
                // Mails to addresses a user names as their new one, per user.
                'solidworx_platform_email_change' => [
                    'policy' => 'sliding_window',
                    'limit' => 5,
                    'interval' => '1 hour',
                ],
            ],
        ]);

        if ($config['security']['social_login']['enabled']) {
            $this->prependSocialLogin($container, $config['security']['social_login']);
        }

        $resetPassword = $config['security']['reset_password'];

        if ($container->hasExtension('symfonycasts_reset_password')) {
            $container->prependExtensionConfig('symfonycasts_reset_password', [
                'request_password_repository' => ResetPasswordRequestRepository::class,
                'lifetime' => $resetPassword['lifetime'],
                'throttle_limit' => $resetPassword['throttle_limit'],
                'enable_garbage_collection' => $resetPassword['enable_garbage_collection'],
            ]);
        }

        if ($resetPassword['enabled'] && $resetPassword['rate_limit']['enabled']) {
            $container->prependExtensionConfig('framework', [
                'rate_limiter' => [
                    self::RESET_PASSWORD_LIMITER => [
                        'policy' => 'sliding_window',
                        'limit' => $resetPassword['rate_limit']['limit'],
                        'interval' => $resetPassword['rate_limit']['interval'],
                    ],
                ],
            ]);
        }

        if ($container->hasExtension('key_management') && $this->isKmsEnabled()) {
            $container->prependExtensionConfig('key_management', [
                'clients' => [
                    'platform' => $config['kms']['dsn'],
                ],
                'default_client' => 'platform',
                'store' => [
                    'key_id' => $config['kms']['key_id'],
                    'client' => 'platform',
                    'secret' => '%env(default:kernel.secret:KMS_STORE_SECRET)%',
                ],
            ]);
        }

        if ($container->hasExtension('nelmio_security')) {
            $this->prependNelmioSecurity($container);
        }

        $container->prependExtensionConfig(
            'security',
            [
                'providers' => [
                    'platform_user' => [
                        'entity' => [
                            'class' => UserInterface::class,
                        ],
                    ],
                ],
            ],
        );
    }

    /**
     * Lets every redirect to these domains (and their subdomains) through, and lets forms post to
     * them. For a provider that app code redirects to with a plain RedirectResponse, e.g. the Saas
     * checkout. Code that builds the redirect itself should return Nelmio's ExternalRedirectResponse
     * naming the target host instead, which allows that one response only.
     *
     * @param list<string> $domains
     */
    public static function allowExternalRedirects(ContainerBuilder $container, array $domains): void
    {
        if (! $container->hasExtension('nelmio_security')) {
            return;
        }

        $container->prependExtensionConfig('nelmio_security', [
            'external_redirects' => [
                'allow_list' => $domains,
            ],
        ]);

        self::allowFormPosts($container, $domains);
    }

    /**
     * Lets a form post to these domains (and their subdomains), or post to the app and be redirected
     * there: browsers check both against CSP form-action.
     *
     * @param list<string> $domains
     */
    public static function allowFormPosts(ContainerBuilder $container, array $domains): void
    {
        if (! $container->hasExtension('nelmio_security')) {
            return;
        }

        $sources = [];
        foreach ($domains as $domain) {
            $sources[] = 'https://' . $domain;
            $sources[] = 'https://*.' . $domain;
        }

        $container->prependExtensionConfig('nelmio_security', [
            'csp' => [
                self::cspMode($container) => [
                    'form-action' => $sources,
                ],
            ],
        ]);
    }

    private static function cspMode(ContainerBuilder $container): string
    {
        return $container->getParameter('kernel.environment') === 'prod' ? 'enforce' : 'report';
    }

    /**
     * @param SocialLoginConfig $config
     */
    private function prependSocialLogin(ContainerBuilder $container, array $config): void
    {
        if ($config['google']['client_id'] !== null) {
            self::allowExternalRedirects($container, [GoogleProvider::AUTHORIZATION_HOST]);
            $container->prependExtensionConfig('knpu_oauth2_client', [
                'clients' => [
                    GoogleProvider::NAME => [
                        'type' => 'google',
                        'client_id' => $config['google']['client_id'],
                        'client_secret' => $config['google']['client_secret'],
                        'redirect_route' => SocialLogin::CALLBACK_ROUTE,
                        'redirect_params' => [
                            'provider' => GoogleProvider::NAME,
                        ],
                    ],
                ],
            ]);
        }

        // Without it, a provider that does not answer keeps the request open. The bundle refuses the option next to
        // an HTTP client of the application's own.
        if (array_filter(array_column($container->getExtensionConfig('knpu_oauth2_client'), 'http_client'), is_string(...)) === []) {
            $container->prependExtensionConfig('knpu_oauth2_client', [
                'http_client_options' => [
                    'timeout' => 10,
                ],
            ]);
        }
    }

    /**
     * Secure-by-default response headers for every platform app. These are prepended, so an app's
     * own `nelmio_security:` config wins for scalars and adds to lists (e.g. an extra script-src host).
     *
     * Outside prod the CSP is report-only (violations show in the browser console instead of breaking
     * the Encore dev server or the profiler) and HTTPS is not forced, so plain-http dev and functional
     * tests keep working.
     */
    private function prependNelmioSecurity(ContainerBuilder $container): void
    {
        $prod = $container->getParameter('kernel.environment') === 'prod';

        $csp = [
            'default-src' => ["'self'"],
            'script-src' => ["'self'"],
            // Tabler components set inline style attributes (avatars, progress bars).
            'style-src' => ["'self'", "'unsafe-inline'"],
            // Avatars and user content can come from any HTTPS host; images cannot run code.
            'img-src' => ["'self'", 'data:', 'blob:', 'https:'],
            'font-src' => ["'self'", 'data:'],
            'connect-src' => ["'self'"],
            'object-src' => ["'none'"],
            'base-uri' => ["'self'"],
            'form-action' => ["'self'"],
            'frame-ancestors' => ["'none'"],
        ];

        $container->prependExtensionConfig('nelmio_security', [
            'csp' => [
                'enabled' => true,
                // X-Content-Security-Policy is only read by IE.
                'compat_headers' => false,
                self::cspMode($container) => $csp,
            ],
            'clickjacking' => [
                'paths' => [
                    '^/.*' => 'DENY',
                ],
            ],
            'content_type' => [
                'nosniff' => true,
            ],
            'referrer_policy' => [
                'enabled' => true,
                // Browsers use the last policy they understand.
                'policies' => ['no-referrer', 'strict-origin-when-cross-origin'],
            ],
            'external_redirects' => [
                // Stops open redirects; bundles that redirect off-site (checkout) add their hosts.
                'abort' => true,
                'log' => true,
            ],
            // Deny powerful browser features the platform never uses. An app that needs one sets it.
            'permissions_policy' => [
                'enabled' => true,
                'policies' => array_fill_keys([
                    'accelerometer',
                    'ambient_light_sensor',
                    'attribution_reporting',
                    'bluetooth',
                    'browsing_topics',
                    'camera',
                    'display_capture',
                    'geolocation',
                    'gyroscope',
                    'hid',
                    'idle_detection',
                    'interest_cohort',
                    'magnetometer',
                    'microphone',
                    'midi',
                    'payment',
                    'serial',
                    'usb',
                    'xr_spatial_tracking',
                ], []),
            ],
            // Keeps other sites from scripting a window that opened the app; popups we open still work.
            'cross_origin_isolation' => [
                'enabled' => true,
                'paths' => [
                    '^/' => [
                        'coop' => 'same-origin-allow-popups',
                    ],
                ],
            ],
            // Needs framework.trusted_proxies behind a TLS-terminating proxy, or every request redirects.
            'forced_ssl' => [
                'enabled' => $prod,
                'hsts_max_age' => 31536000,
                'redirect_status_code' => 301,
            ],
        ]);
    }

    /**
     * @return PlatformConfig
     */
    private function getConfig(): array
    {
        $this->config ??= $this->processRawSection();

        return $this->config;
    }

    /**
     * @return PlatformConfig
     */
    private function processRawSection(): array
    {
        $treeBuilder = new PlatformConfiguration()->getTreeBuilder();

        $processor = new Processor();

        /** @var PlatformConfig */
        return $processor->process($treeBuilder->buildTree(), [$this->rawSection]);
    }

    private function isAssetMapperAvailable(ContainerBuilder $container): bool
    {
        if (! interface_exists(AssetMapperInterface::class)) {
            return false;
        }

        // check that FrameworkBundle 6.3 or higher is installed
        /** @var array{FrameworkBundle?: array{path: string}} $bundlesMetadata */
        $bundlesMetadata = $container->getParameter('kernel.bundles_metadata');
        if (! isset($bundlesMetadata['FrameworkBundle'])) {
            return false;
        }

        return is_file($bundlesMetadata['FrameworkBundle']['path'] . '/Resources/config/asset_mapper.php');
    }
}
