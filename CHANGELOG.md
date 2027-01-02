# Changelog

## Unreleased

### Added

- Sign-up. `platform.security.registration.enabled` adds `/register`, which answers the same for a new
  address and one that has an account. Off by default. See the Sign-up, Google and Account Changes docs.
- Sign in with Google. `platform.security.social_login` adds the button to the login, sign-up and profile
  pages. An existing account is only joined when the application confirmed the address and Google hosts it.
  Built on KnpUOAuth2ClientBundle, whose other providers need an `IdentityProvider`. Off by default.
- Symfony's `IS_AUTHENTICATED_RECENTLY` and `IS_AUTHENTICATED_VERY_RECENTLY` work with the login page, providers and
  Live Components. Changing the email address, two-factor authentication or a provider needs the latter.
- `/profile/email` moves an account to another address once the link sent there is used. The old address
  gets a notice.
- **Sign out everywhere else** on the profile, and `User::endSessions()`.
- Emails about changes to an account: a new address, two-factor authentication on or off, a provider
  connected or removed.
- `platform.security.two_factor.configure_template` replaces the page for two-factor authentication.
- The tenant in the URL and nowhere else. `platform.multi_tenancy.route_prefix`, for example
  `/workspaces/{tenant}`, serves Live Components, UX Autocomplete and the platform's workspace pages
  (members, invitations, trash, notifications, add-ons) under that prefix, so two tabs can be in two
  workspaces. Links need not name the tenant: the router fills it in from the tenant in scope. A
  signed-in user on a URL without a tenant is redirected, also when they have only one. Give your own
  or a package's route the `tenant_prefix` option to serve it under the prefix too, and put
  `#[WithoutTenant(onlyWithRoutePrefix: true)]` on a page that needs no tenant only in this mode. An
  `access_control` rule for a page also covers its version under the prefix.
- Three opt-in checks of the tenant write guard, under `platform.multi_tenancy.write_guard`:
  `check_deletes` refuses to delete or soft-delete an entity of another tenant, `check_relations` refuses
  to save a relation to an entity of another tenant, and `require_tenant` refuses to save a tenant-aware
  entity without a tenant when none is in scope. Relations are looked up with one query for each class.
- Date, time and date range pickers. `DatePickerType`, `TimePickerType` and `DateRangePickerType`
  are text inputs typed in the user's locale (`3/9/2026` in `en`, `09.03.2026` in `de`) and on their
  12 or 24 hour clock, with an accessible calendar or time list from the `date-picker` Stimulus
  controller, and keep working without JavaScript. They work in the user's timezone and week start:
  a date is midnight of that day there, a time is a time on its own or, with `reference_date`, a UTC
  instant, and a range is a `DateRange` you query with `startsAt()` and `endsBefore()`. `min` and
  `max` (`'today'`, `'+1 year'` or a date) limit the calendar and are checked on the server. The range
  picker lists `DateRangePreset` presets (today, this week, last month, …) and takes the app's own
  through `CustomDateRangePreset` or `DateRangePresetInterface`. `UserClock::timeFormat()` returns the
  user's 12 or 24 hour clock. The widgets need the platform form theme. See the Date, time and range
  pickers docs.
- Grouped, sectioned and dependent autocomplete. Every choice and entity field, and every
  `#[AsEntityAutocompleteField]` type, takes `recent_choices` and `favourite_choices` (listed as
  "Recent", then "Favourites", then the `group_by` groups, each choice once), `choice_color` (a colour
  dot) and `choice_secondary_label`. `depends_on` and `choice_parent` make a cascading field that only
  offers, and on the server only accepts, the choices of the value picked in another field; over Ajax
  the parent value is sent to the endpoint, which filters on it (`filter_by_parent` for anything but a
  plain field or association). Drawn by the new `autocomplete` Stimulus controller, mounted next to UX
  Autocomplete's. See the Grouped autocomplete docs.
- Soft delete and a trash. An entity using `SoftDeletableInterface` and `SoftDeletableTrait` is
  soft-deleted by `remove()` (`deleted_at`, `deleted_by`), hidden by a Doctrine filter that works
  with the tenant filter, and restored with `restore()`. `EntityRepository` gains `withTrashed()`,
  `onlyTrashed()`, `restore()` and `forceRemove()`. The `#[Trashable]` attribute on an entity registers it
  for the `<twig:Platform:Trash />` component (restore and delete permanently, each checked by a
  voter) and for `platform:trash:purge`, which deletes items older than their retention
  (default 30 days) per tenant and has `--dry-run`. `EntitySoftDeletedEvent`, `EntityRestoredEvent`
  and `EntityPurgedEvent` announce what happened. The soft delete itself is Gedmo's SoftDeleteable
  and Blameable (`gedmo/doctrine-extensions` is now a requirement), registered by the platform for
  every `SoftDeletableInterface` entity.

- `platform.doctrine.types.utc_date_class` picks the class the UTC date type hydrates, such as
  `Carbon\CarbonImmutable` (default `DateTimeImmutable`), and `PlatformConfigBuilder::utcDateClass()`
  sets it.

- Tenant roles, invitations and member management. Every `UserTenant` has a `role` (the ordered
  list `platform.multi_tenancy.roles`, default `[owner, admin, member]`, highest first) and a
  `deactivated_at`; a deactivated member fails `TENANT_ACCESS` and is left out of the workspace
  list. `TENANT_ROLE_<ROLE>` means "at least this role" and the `is_tenant_role()` Twig function
  asks the same. A workspace keeps at least one active owner: the last one cannot be demoted,
  deactivated, removed or leave, and an owner can hand ownership on. `Invitation` entities, a
  signed token stored as a hash, expiring after 7 days, with invite, resend, revoke and an accept
  page: a signed-in user with the matching email joins, a new user signs up and joins, and the
  seat limit is asked of `FeatureGate::canUse('members', …)` first. The
  `<twig:Platform:Tenant:Members />` component and `/tenant/members` page list members, change
  roles, deactivate, reactivate, remove and invite; `MembersTableEvent` adds columns and row
  actions. Events: `InvitationSentEvent`, `InvitationAcceptedEvent`, `MemberRoleChangedEvent`,
  `MemberDeactivatedEvent`, `MemberRemovedEvent`. New workspaces make their creator the owner.
  The platform's own checks are permissions (`TENANT_MEMBERS_VIEW`, `TENANT_MEMBERS_MANAGE`,
  `TENANT_INVITE`, `TENANT_OWNERSHIP_TRANSFER` on `TenantPermission`) that `TenantPermissionVoter`
  maps onto the role order, and the roles come from `TenantRoleProviderInterface` (default
  `TenantRoles`), so an app can swap in per-tenant roles or its own voter. `owner` is a built-in
  role and the roles list must start with it.
  The schema changes (generate a migration, and run `UserTenantRoleBackfill::sql()` so existing
  workspaces get an owner). See the Members, roles and invitations docs.
- Invitations nobody accepted are marked as expired. `platform:invitations:expire`, scheduled daily
  (`invitation_expiry`) when Messenger is installed, sets the new `Invitation::getExpiredAt()`,
  dispatches `InvitationExpiredEvent` and emails the person who sent the invitation. Turn the email
  off or replace it with `platform.multi_tenancy.invitations.expired_email`. Needs a migration for
  the `expired_at` column.
- Inviting, sending an expired invitation again, accepting one and reactivating a member lock the
  tenant while they count the seats, so two requests at once cannot both take the last one.
  `UserTenantRepository::withLockOn()` gives your own code the same lock.
- Shared tooling for applications: importable Rector, ECS, PHPStan, ESLint, Stylelint and CaptainHook
  configs in `src/Tools/config/`, and reusable GitHub workflows (`app-quality`, `app-lint`,
  `app-frontend`, `app-tests`). See the Shared tooling docs.
- User timezone, locale and formatting preferences. Users and tenants get a nullable `timezone`,
  users a `locale` and a JSON `preferences` column (generate a migration). `UserClock::timezone()`
  resolves user, then tenant, then `platform.preferences.default_timezone`; the `|user_datetime`,
  `|user_date` and `|user_time` Twig filters show UTC instants in that timezone, in the user's locale
  and on their 12 or 24 hour clock. `platform.preferences.enabled` adds a profile **Preferences**
  page and applies the user's locale to each request. Apps add fields to the page with a
  `PreferenceProviderInterface` and read them through `UserPreferences`. See the User Profile docs.
- Week start as a user preference. The Preferences page has a **Week starts on** field (Monday,
  Sunday or Saturday), tenants get a nullable `week_start` column (generate a migration), and
  `UserClock::weekStart()` returns a `WeekStart` enum (with `isoDay()` and `carbonDay()`) resolved
  user, then tenant, then `platform.preferences.default_week_start` (default `monday`). Apps that
  registered their own `week_start` preference must rename it, as the key is now built in.
- Searchable dropdowns: `symfony/ux-autocomplete` is now a dependency, and every `ChoiceType`-based
  field uses it by default. Pass `'autocomplete' => false` to opt a field out. See the Form Types docs.
- `Money`: one float-free way to store, enter, format and serialise money. `Money` wraps
  `brick/money` with integer minor units and an ISO 4217 currency, rounds HALF_EVEN, and is a
  Doctrine embeddable (`amount_minor BIGINT`, `currency CHAR(3)`). `MoneyType` parses an amount in
  the user's locale straight into minor units, the `|money` Twig filter formats it, and
  `MoneyNormalizer` serialises it as `{"amount_minor": 1050, "currency": "ZAR"}`. Needs `ext-intl`.
  See the Money docs.
- Encrypted Doctrine columns with per-tenant keys: `#[Encrypted]` columns on tenant-aware entities
  are encrypted with one data key per tenant and can only be read inside that tenant's context.
  Needs Symfony 8.2 and `symfony/doctrine-orm-key-management`. Configure it under `platform.kms`;
  `platform:kms:generate-key` creates the local key and `platform:kms:rotate-tenant` rotates a
  tenant's data key. `--if-missing` makes key generation safe to run on every boot, and refuses
  to replace a lost key while data keys wrapped by it exist. `ColumnEncrypter` encrypts existing
  plaintext in a migration. See the Encrypted columns docs.
- `NotificationBundle`: a per-user, tenant-aware in-app notification center with a navbar bell,
  notice cards, urgent banners and a history page, a `NotificationCenter::send()` API for apps, and
  a pull every 4 hours of a signed remote feed from SolidWorx, targeted by anonymous install facts. The feed
  is a delta (`since`), entries target several tenants at once (`tenant_ids`), and new releases
  arrive as one install-wide notice from `latest_version`, removed once the app is upgraded. See the
  Notifications docs for setup (routes import, scheduler worker, `notification:` config).
  The remote feed will not verify until the SolidWorx public key is published in `PublicKeys::LIVE`;
  set `public_keys` to test against staging.
- NelmioSecurityBundle is registered and configured in every app: Content Security Policy,
  HSTS with forced https, clickjacking protection, `nosniff`, a referrer policy, a Permissions
  Policy denying unused browser features, Cross-Origin-Opener-Policy, and blocked external
  redirects. Outside `prod` the CSP only reports and https is not forced. See UPGRADE.md.
- `platform.security.no_store`: send `Cache-Control: no-store` with every response to a signed-in user, so
  the back button shows nothing after signing out. Off by default.
- `SolidWorxPlatformExtension::allowExternalRedirects()` and `allowFormPosts()` let a bundle allow
  an off-site provider. The Saas bundle allows `lemonsqueezy.com`. Licensing add-on checkout and portal
  redirects allow exactly the host the licensing service returns.
- `ResetPasswordMailer`: send the password reset email from code other than the form, so
  non-form callers (an API, a console command) send exactly the same email.
- `platform.multi_tenancy.tenant_column` (`name`, `nullable`): the join column of every tenant-aware
  entity, so an app can keep an existing column such as `company_id`.
- The tenant filter limits the user entity to the members of the tenant in scope.
- `saas:trial:downgrade-expired` moves lapsed in-app trials onto the free plan and dispatches
  `TrialDowngradedEvent` for each one. Schedule it (hourly is enough). Trials the payment provider
  runs are left to its webhooks. `--dry-run` lists what it would change.

- Every user-facing string of the bundles is in a translation file, under one domain:
  `SolidWorxPlatform`. Add or reword a language with `translations/SolidWorxPlatform.<locale>.yaml`
  in your app. See the Translations docs.
- The platform is translated into 20 languages: Arabic, Bengali, Chinese (Simplified and Traditional),
  Dutch, English, French, German, Hindi, Indonesian, Italian, Japanese, Korean, Polish, Portuguese
  (Brazil), Russian, Spanish, Turkish, Ukrainian and Vietnamese. It also fills in the messages that
  Symfony, 2FA, password reset and email verification packages lack in those languages, where the
  platform's pages show them.
- Right-to-left layout: the base layout sets `dir` on `<html>`, and the stylesheet carries mirrored
  rules for `dir="rtl"`. Rebuild your assets to get them.
- `Options::label()`: a menu item's text and translation domain, separate from its name.

### Changed

- **Breaking:** the link in a verification email opens a page with a button, and only the button confirms the
  address. It no longer signs the user in. See UPGRADE.md.
- **Breaking:** the two-factor secrets of users are `#[Encrypted]` columns, which needs a migration when
  `symfony/doctrine-orm-key-management` is installed. `EncryptTwoFactorSecrets` is ready to extend.
- **Breaking:** backup codes are hashed and only shown when they are made. Codes from an authenticator app work
  once. See UPGRADE.md.
- **Breaking:** `ProfileType` has no email address any more, which has its own page. `/2fa/resend` is a POST.
- Email addresses are stored in lower case, and signing in ignores capitals.
- The password reset page hands the email to a `SendResetLink` message, so it takes as long for an unknown
  address when you route that to a transport.
- Changing the password also ends remember-me cookies and sessions through the new `session_version`.
- **Breaking:** a tenant the user is not a member of answers 404 instead of 403, the same as one that
  does not exist, so nobody can find out which tenants there are. `TenantAccessDeniedException` now
  extends `NotFoundHttpException` instead of `AccessDeniedException`. See UPGRADE.md.
- `UserTenantInterface` gains `getRole()`, `setRole()`, `getDeactivatedAt()`, `isActive()`,
  `deactivate()` and `reactivate()`, and `UserTenant::__construct()` an optional `$role`. A custom
  implementation that extends the `UserTenant` model needs nothing but the migration. See
  UPGRADE.md.
- `UserTenantRepository::hasAccess()`, `findTenantsForUser()` and `countTenantsForUser()` ignore
  deactivated members.
- **Breaking:** `LoginExtension::defaultFormLoginConfig()` requires a login on every page. It ends
  `access_control` with a `^/` rule after your own rules, and makes the login page, the profiler and
  `/webhook/lemon_squeezy` public. Pages that must work signed out need a `PUBLIC_ACCESS` rule. See
  UPGRADE.md.
- After signing in, including the two-factor challenge, users return to the page they asked for.
  They always landed on `default_target_path`, which is now only used when they opened the login page
  directly.
- **Breaking:** the platform's strings are keys in the `SolidWorxPlatform` domain. They were English
  text in `messages`, and `licensing` for the add-ons page. Overrides must move. See UPGRADE.md.
- The two-factor pages use the platform's own "Sign in" text on their button.
- The message for an invalid email address no longer puts the address in double quotes twice.
- `<html lang>` holds the full language tag (`pt-BR`), not only the language.
- Prices on the add-ons page follow the format of the user's language when the `intl` extension is
  installed.
- `platform.security.email_verification.email.subject` and `reset_password.email.subject` default to
  `null`, which uses the platform's translated subject. The English text of both is unchanged.
- The two-factor challenge calls the TOTP provider "Authenticator app" instead of "Totp".

- `TenantAwareTrait` maps a `ManyToOne` to the tenant: `getTenant()` returns the app's tenant
  entity, and `setTenantId()` is replaced by `setTenant()`. See UPGRADE.md.
- Plan features follow the subscription status. A subscriber whose subscription is pending
  checkout, expired, paused, unpaid or inactive now gets the configured defaults, not the plan's
  values. Active, trial, cancelled (until the paid period ends) and past-due subscriptions keep
  the plan. A cancelled subscription or a trial grants it only until its end date, even when the
  expiry webhook or `saas:trial:downgrade-expired` has not run yet. See
  `Subscription::grantsPlanFeatures()`.
- A scheduled downgrade to a paid plan now leaves the subscription `pending` on that plan when the
  period ends, because the provider subscription was cancelled. The subscriber checks out again to
  start paying for it. It used to keep the paid plan's features without anyone paying.
- The LemonSqueezy `subscription_created` and `subscription_updated` webhooks now move the
  subscription to the plan whose plan id matches the webhook's `variant_id`, so a checkout or a
  plan change made in the customer portal shows up locally. An unknown variant leaves the plan
  as it is and logs a warning. Apps that synced the plan in their own listener can remove it.
- `saas.doctrine.trial.user_entity` is now required. Without it the `Trial` entity could not be
  mapped and every Doctrine schema command failed with `Class 'TrialUserInterface' does not
  exist`. Set it to your User and add `TrialUserInterface` to that class.

### Fixed

- Symfony's profiler, debug toolbar and error previews open without a tenant. A signed-in user with
  several workspaces, or any workspace with `route_prefix`, was redirected to the selection page.
- With multi-tenancy off, the `platform_tenant_invitation` table is no longer mapped. Its foreign key
  pointed at the tenant table, which does not exist then, so `doctrine:schema:validate` reported an
  invalid mapping and creating the schema failed on databases that check foreign keys.
- The check mark in the workspace switcher and the arrows on the workspace selection page have the same
  size as other icons. They filled the free space in their row.
- `TenantLoggingProcessor` no longer queries the database for every log record written inside a tenant.
  Encrypting tenant data in a migration failed with "Unknown column" when the tenants table did not have
  every mapped column yet. Log records now hold the tenant's `id` only, not its `name`.
- The actions of the two-factor component need a full sign-in, like the page around it.
- An invitation can only be accepted once sign-in is complete, including two-factor authentication.
- Changing the email address invalidates the password reset links sent to the old one.
- `User::setEmail()` marks the account as unverified when the address changes, also while email
  verification is off. See UPGRADE.md.
- Resetting the password of an account whose address was never verified removes its Google link and mobile
  number, and dispatches `UnverifiedAccountRecoveredEvent` so an application can remove its own
  credentials. See UPGRADE.md.
- With `platform.doctrine.types.enable_utc_date` on, an application mapping of `datetime_immutable`
  or `datetimetz_immutable` in `doctrine.dbal.types` no longer replaces the platform's UTC type.
  DoctrineBundle registered those mappings after the bundle booted, so a mapping such as Carbon's
  `DateTimeImmutableType` read stored times in PHP's default timezone. The UTC type also returns
  values in UTC when the database gives back an offset.

- The `members` seat limit now also applies when a deactivated member is reactivated and when an expired
  invitation is sent again. Both could take a workspace over its plan. `MemberManager`,
  `InvitationManager` and the members component take a `MemberSeats` service for it.
- Signing up from an invitation no longer ends in an error on a firewall with more than one
  authenticator (remember me, two-factor). The account and membership were created, but the person was
  not signed in.
- The Preferences page saves for a user whose profile is incomplete. It validated the whole user, so
  one without a first or last name, or with a blocked email address, got errors about fields that are
  not on the page. It now validates its own fields and the `preferences` validation group only.
- A session restored from the remember-me cookie ran with no tenant in scope: the tenant guard only
  acted on fully authenticated sessions, and a remember-me session starts with an empty session. It
  now picks the user's only workspace, or sends them to the workspace picker, like any other
  session.
- A tenant remembered in the session that the user can no longer enter (their membership was
  removed, or the app hides that tenant) is forgotten and the user is asked to pick again. Every
  request used to fail with a 403 until they logged out.
- `platform-schema.json` accepts a `%env(...)%` or `%parameter%` placeholder for boolean, integer,
  float and enum options, as Symfony does. `lint:yaml` and editors rejected
  `enabled: '%env(bool:FEATURE_ENABLED)%'` as a string where a boolean was expected.
- Tenant-aware entities that extend a mapped superclass no longer each inherit a tenant column
  index named after the superclass. Only the entities' own tables get one.
- The tenant filter now works on PostgreSQL and SQLite. It bound the tenant id as raw binary,
  which the PostgreSQL driver cannot quote (every filtered query threw a `TypeError`) and SQLite
  truncates at the first NUL byte. Enable it with `TenantFilter::enableFor()`.
- `bin/console debug:config` works with the SaaS bundle enabled on Symfony 8.2. Symfony 8.2 creates
  some bundles only when asked for one, and those never received their section of `platform.yaml`,
  so the command failed with `The child config "doctrine" under "saas" must be configured`.
- Webhooks the parser rejects (bad signature, malformed payload) are logged in
  `webhook_event_log` as `failed` with the HTTP status, not `processed`.
- An empty `saas.integration.lemon_squeezy.webhook_secret` rejects every webhook with a 500. Any
  request signed with the empty key used to pass the signature check.
- LemonSqueezy `subscription_updated` and `subscription_expired` webhooks for a provider
  subscription that is no longer linked are ignored. A late `expired` for the old subscription used
  to expire the free plan a subscriber had just been moved to, or a newer paid subscription.
- The SaaS bundle boots with `saas.integration.lemon_squeezy.enabled: false`. The container used
  to fail on the LemonSqueezy service's unset `$apiKey`. Without a provider, checkout, plan changes
  and the customer portal throw `PaymentIntegrationException`.
- The email verification link works when it is opened signed out. `LoginExtension::defaultFormLoginConfig()`
  now makes `/verify` public while email verification is on. A catch-all `^/` rule used to send
  the user to the login page, so the address was never verified. `/verify/resend` still needs a
  signed-in user.
- `%env()%` values for `saas.integration.lemon_squeezy.api_key`, `webhook_secret` and `store_id`
  in `platform.yaml` are now resolved at runtime. The kernel used to resolve them while building
  the container and wrote the secrets in plain text to `var/cache`. Run `cache:clear` after
  upgrading to remove them from an existing cache, and rotate them if the cache directory may have
  been exposed.
- `platform.security.base_url: '%env(APP_URL)%'` is now resolved when a link is built, as the
  configuration reference says. The kernel used to resolve it while building the container, so
  the value in the cache was whatever the variable held at build time, or empty with
  `default::`.
- `LoginExtension::defaultFormLoginConfig()` now places firewalls passed in `$overrides` (an `api`
  firewall, say) before `main`. They used to come after it, and `main` matches every path, so they
  never ran.
- `doctrine:schema:validate` no longer reports the platform's `UserTenant` mappings as invalid
  while multi-tenancy is off.
- The frontend package pins TypeScript 5.9 and declares it and `@symfony/stimulus-bridge` as peer
  dependencies, so an application's build no longer fails in ts-loader on TypeScript 7 or on the
  missing Stimulus bridge.
- The platform's Encore config runs ESLint only when the application has an ESLint config. An app
  with JavaScript of its own and no config used to fail every build.
- `PlatformConfigBuilder::withSaasConfig()` and `withUiConfig()` now emit root-level `saas` and
  `ui` sections. They used to nest them under `platform`, which failed at boot with
  `Unrecognized option "saas" under "platform"`, so a `platform.php` using them could not load.
- A `saas` or `ui` section nested under `platform:` now fails with an error saying to move it to
  the root, instead of `Unrecognized option`. The configuration docs showed the nested form; they
  now show `saas:` at the root.
- `PlanFeatureManager::setFeature()` and `removeFeature()` now clear the cached value for that
  feature. They used to delete a wildcard key, which cache pools do not support, so the old value
  kept being served from the cache until it was cleared.
