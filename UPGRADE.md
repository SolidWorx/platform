# Upgrade Guide

## Unreleased

### Symfony 8.2 for the security components

`symfony/security-bundle`, `security-core` and `security-http` have to be 8.2, and `scheb/2fa-*` 8.9. Run
`composer update "symfony/*" "scheb/*"`. Users who are signed in during the update are asked to sign in again before
they change their address or two-factor authentication.

### `BaseController` has a `trans()` method

`BaseController::trans()` translates a text, by default from the platform's own texts. A controller that extends
`BaseController` and has a `trans()` method of its own has to rename it, or make it `protected` with the same parameters.

### A tenant of someone else is a 404

Opening, selecting or writing to a tenant the user is not a member of answered 403. It now answers 404,
the same as for a tenant that does not exist.

- **Code that catches `AccessDeniedException`** to handle this has to catch `TenantAccessDeniedException`,
  which now extends `NotFoundHttpException`.
- **Tests and API clients** that expect a 403 have to expect a 404.

### New and changed user columns

Create a migration. `pending_email` and `session_version` are new, and `google_id` is longer and **unique**. Remove double values of `google_id` first. Remember-me cookies from before
the update stop working, so those users sign in once more.

`totp_secret` and `auth_code` of the platform user are `#[Encrypted]` columns. Nothing changes without
`symfony/doctrine-orm-key-management`. With it, run a migration that extends `EncryptTwoFactorSecrets` together
with the update, or users with two-factor authentication cannot be loaded. They keep their authenticator app.
See [Encrypt the secrets you already have](docs/src/content/docs/security/two-factor.md#encrypt-the-secrets-you-already-have).
Existing backup codes keep working.

### Email addresses are in lower case

`User::setEmail()` stores lower case. Addresses in the database with capitals still work for signing in. Two
accounts that only differ in capitals have to be merged by hand.

### The verification link asks for a click

`/verify` shows a page on GET and confirms the address on POST, and never signs the user in.

- **Tests** that open the link have to submit the form on the page.
- **Your own access rules or firewalls** for `/verify` have to let POST through.

### The email address has its own page

`ProfileType` no longer has `email` and `currentPassword`. The address is changed on `/profile/email`, needs a
recent sign-in, and waits in `pending_email` until the link to the new address is used.

- **Your own `platform.profile.form_type`** may keep an `email` field. It follows the same rules.
- **Code that reads the address** gets the old one until then.

### Two-factor pages

- `/2fa/resend` only accepts POST with a CSRF token. **A template of your own** for the email challenge needs a
  form in place of the link; copy it from `Security/TwoFactor/email.html.twig`.
- `User::getBackUpCodes()` returns hashes. Show codes from what `TwoFactorManager` returns.

### Changed constructors

`ResetPasswordMailer` takes a `UserLookup` in place of the entity manager, `EmailVerifier` takes one as its last
argument, and the `RequestResetPassword`, `Login` and `TwoFactorConfiguration` controllers and the
`TwoFactor` component changed too. Only classes you build by hand are affected.

### A changed email address is no longer verified

`User::setEmail()` now marks the account as unverified when the address changes, also while email
verification is off. Changing only the case keeps it verified.

- **Code that sets a trusted address** on an existing user, such as an admin page or an import, has to
  call `setVerified(true)` after `setEmail()`.
- **A user class that does not extend the platform's `User`** has to do the same in its own setter.

### Resetting the password of an unverified account

A password reset that verifies the address for the first time now removes the account's Google link and
mobile number. Listen to `UnverifiedAccountRecoveredEvent` to remove the API tokens and other
credentials your application keeps. Your own subclass or factory of the `ResetPassword` controller has
to pass the new `$eventDispatcher` argument.

### The two-factor component needs a full sign-in

The actions of `<twig:Platform:Security:TwoFactor />` now need `IS_AUTHENTICATED_FULLY`, and
those that change something `IS_AUTHENTICATED_VERY_RECENTLY`, like `/profile/two-factor` does. If you render it on a page of your own, require the same there.

### The UTC date type wins over `doctrine.dbal.types`

With `platform.doctrine.types.enable_utc_date` on (the default), the platform now replaces your own
mapping of `datetime_immutable` and `datetimetz_immutable`. If you mapped Carbon's types to get
Carbon objects, remove the mapping and set the class instead:

```yaml
# config/packages/doctrine.yaml: remove
#   datetime_immutable: Carbon\Doctrine\DateTimeImmutableType

# platform.yaml
platform:
  doctrine:
    types:
      utc_date_class: Carbon\CarbonImmutable
```

A `date_default_timezone_set('UTC')` kept only so that stored times read back as UTC is no longer
needed. To keep a type of your own for these columns, set `enable_utc_date: false`.

### Every page needs a login

**Breaking** if your app has pages that work signed out and no `^/` rule of its own.
`LoginExtension::defaultFormLoginConfig()` now ends `access_control` with
`['path' => '^/', 'roles' => ['IS_AUTHENTICATED_REMEMBERED']]`, after your rules. List the exceptions:

```php
return App::config(LoginExtension::defaultFormLoginConfig([
    'access_control' => [
        ['path' => '^/status$', 'roles' => ['PUBLIC_ACCESS']],
    ],
]));
```

- The rules apply to every firewall. Check API endpoints that work without a token, and webhooks.
- The login page, the profiler and `/webhook/lemon_squeezy` are public without a rule of yours.
- Remove your own `^/login` and profiler rules. Remove your `^/` rule too, unless it asks for more
  than being signed in; it is matched first and keeps working.

### Signing in returns to the requested page

`form_login` and `two_factor` on the `main` firewall now set `always_use_default_target_path` to
`false`. To keep sending everyone to `default_target_path`, set it to `true` in your overrides. Set
the `two_factor` one only while two-factor authentication is enabled:

```php
'firewalls' => [
    'main' => [
        'form_login' => ['always_use_default_target_path' => true],
        'two_factor' => ['always_use_default_target_path' => true],
    ],
],
```

### Platform strings moved to the `SolidWorxPlatform` translation domain

**Breaking** if you override or translate the platform's text. It used to be English text in the
`messages` domain (`licensing` for the add-ons page) and is now a key in `SolidWorxPlatform`. Move
your overrides to `translations/SolidWorxPlatform.<locale>.yaml`:

```yaml
# before: translations/messages.de.yaml
'Save changes': 'Änderungen speichern'

# after: translations/SolidWorxPlatform.de.yaml
action:
    save_changes: 'Änderungen speichern'
```

- The keys are in `src/Bundle/{Platform,Ui,Licensing}/Resources/translations/`. The add-ons keys got
  a `licensing.` prefix (`addons.title` is `licensing.addons.title`), and `flash.csrf` became
  `flash.session_expired`.
- Messages of the platform's validation constraints are `solidworx_platform.*` keys in `validators`.
- The platform now ships 20 languages. An application whose locale is one of them shows the platform's
  text in that language instead of English. If you replaced the base layout, set `dir` on `<html>`
  before you enable Arabic, and rebuild your assets.
- Profile menu items keep their names (`$menu->getChild('Change password')`), but `getLabel()` returns
  a key. A custom menu template must translate it with
  `item.label|trans({}, item.extras.translation_domain|default('messages'))`.
- `PasswordStrengthLevel::requirement()` returns a key. `PasswordPolicy::requirements()` still
  returns translated text.
- Services that show text now need a `TranslatorInterface`. Autowiring handles it; code that builds
  `PasswordPolicy`, `ChangePasswordType` or the profile controllers by hand must pass one.

### Tenant roles, deactivation and invitations

With `platform.multi_tenancy.enabled`, `UserTenant` gains a `role` column (`VARCHAR(64)`, default
`member`) and a nullable `deactivated_at`, and a `platform_tenant_invitation` table is mapped.
Generate a migration, then give every existing workspace an owner in the same one, or nobody can
manage its members:

```php
$this->addSql(UserTenantRoleBackfill::sql($this->connection));   // SolidWorx\Platform\PlatformBundle\Doctrine\Migration
```

Put it after the `ALTER TABLE` statements. If you change the `Schema` object instead, put it in a second
migration: Doctrine runs `addSql()` statements before the changes made to `$schema`.

It makes the earliest member of each workspace that has no owner its owner. Everyone else stays a
`member`. Check the result: someone who joined first is not always who you would pick.

- Nothing changes for an app that ignores roles: the default roles are `owner`, `admin` and `member`,
  and no existing check looks at them. New workspaces make their creator the owner.
- A member with `deactivated_at` set fails `TENANT_ACCESS` and is left out of `findTenantsForUser()`,
  `countTenantsForUser()` and `hasAccess()`. Nothing sets it until you use the members page or
  `MemberManager`.
- `UserTenantInterface` has six new methods. A class that extends the `UserTenant` model has them. One
  that implements the interface from scratch must add them.
- `new DefaultTenantOnboarder(...)` takes a `TenantRoles` before the user tenant class, if you build
  it by hand.
- The `^/invitation/` pages are public when multi-tenancy is on. The rule is part of
  `LoginExtension::defaultFormLoginConfig()`; if you build your `access_control` by hand, add it.
- A remember-me session is now put in a workspace, as a fully signed-in one is. The workspace picker
  asks for `IS_AUTHENTICATED_REMEMBERED` instead of `IS_AUTHENTICATED_FULLY`.

### Invitations are marked as expired

`platform_tenant_invitation` gains a nullable `expired_at` column. Generate a migration if you already
have the table. With Messenger installed, `platform:invitations:expire` is in the `invitation_expiry`
schedule: consume `scheduler_invitation_expiry` in a worker (`messenger:consume --all` includes it).
Without Messenger, run the command daily from cron. It emails the person who sent the invitation; set
`platform.multi_tenancy.invitations.expired_email.enabled: false` to stop that.

### New user and tenant columns for timezone, locale and preferences

The mapped `User` gains `timezone`, `locale` and `preferences` columns, and the mapped `Tenant`
gains `timezone`. All are nullable, so the generated migration only adds columns and existing rows
keep working. If your `UserInterface` implementation does not extend the platform `User`, nothing
changes until you implement `UserPreferencesAwareInterface` yourself.

### Every dropdown is searchable

The platform now requires `symfony/ux-autocomplete`, registers its bundle and turns its
`autocomplete` option on for every field built on `ChoiceType`, except expanded ones and `CountryType`.

- Pass `'autocomplete' => false` to keep the browser's select on a field.
- Remove your own form extension that sets the same default.
- In `assets/controllers.json`, enable `@symfony/ux-autocomplete` and set its three `tom-select` stylesheets
  to `false`; the platform ships Tabler's. Without the entry, dropdowns stay plain selects.
- Remove your own tom-select controller from fields that now use `autocomplete`. Two on one select fail.

### Security headers are sent by default

The platform now registers NelmioSecurityBundle and configures it. In `prod` every response gets an
enforced Content Security Policy and http is redirected to https with HSTS. Before you deploy:

- Open the app in `dev` and read the browser console. Every `Content-Security-Policy-Report-Only`
  violation there is blocked in production. Allow the hosts you load scripts, styles, fonts, frames
  or API calls from under `nelmio_security.csp.enforce`, and give inline `<script>` tags a
  `nonce="{{ csp_nonce('script') }}"`.
- Behind a TLS-terminating proxy, set `framework.trusted_proxies`, or every request redirects to itself.
- Redirects to other hosts now fail with a 403 unless allowed: return Nelmio's
  `ExternalRedirectResponse` with the target host, or list the domain in
  `nelmio_security.external_redirects.allow_list`. An app that takes payments (Stripe, PayPal, ...)
  must also allow the gateway in CSP and, for Apple Pay and Google Pay, the `payment` permission.
  The guide's "Payment gateways" section lists each one.
- An app that already lists NelmioSecurityBundle in `config/bundles.php` can keep it; the kernel
  does not register it twice. Its own `nelmio_security` config is merged on top of the platform's.

See [the security headers guide](./docs/src/content/docs/security/headers.md).

### Tenant-aware entities hold a relation to the tenant

`TenantAwareTrait` now maps a `ManyToOne` to `TenantInterface` instead of a plain `tenantId` ULID
column. The column keeps its name (`tenant_id`) and type, so no data moves, but the generated
migration adds a foreign key to the tenant table with `ON DELETE CASCADE`. Before running it,
remove rows whose `tenant_id` names no tenant, or the foreign key cannot be created:

```sql
DELETE FROM invoice WHERE tenant_id IS NOT NULL AND tenant_id NOT IN (SELECT id FROM platform_tenant);
```

In code:

- `TenantAwareInterface::setTenantId()` is gone. Use `setTenant($tenant)`, or
  `setTenant($entityManager->getReference(TenantInterface::class, $tenantId))` when you only have
  the id. `getTenantId()` still works and does not load the tenant.
- An entity implementing the interface without the trait must add `getTenant()` and `setTenant()`.
- DQL that compared the field (`WHERE i.tenantId = :id`) uses the relation instead:
  `WHERE IDENTITY(i.tenant) = :id`.

### Enable the tenant filter with `TenantFilter::enableFor()`

The filter used to bind the tenant id as raw binary. The PostgreSQL driver cannot quote that, so
every filtered query threw a `TypeError`, and SQLite truncates it at the first NUL byte.
It now compares against the id's hex form, decoded per platform. Code that enabled the filter
itself with `enable('tenant')->setParameter('tenant_id', $id->toBinary(), ...)` must call
`TenantFilter::enableFor($entityManager, $id)`; the old parameter no longer matches any row.
`TenantManager` and the tenant switch already do this.

### Users are filtered to the tenant's members

With a tenant in scope, queries on the user entity only return members of that tenant. Pages that
list every user (a staff console) need `#[WithoutTenant]` or `TenantManager::runWithoutFilter()`.
A user removed from the tenant they are signed in to is signed out on their next request.

### SaaS: `trial.user_entity` is required

**Breaking:** add it to `platform.yaml` and implement `TrialUserInterface` on that class. Without
it the `Trial` entity could not be mapped, so schema commands already failed:

```yaml
saas:
    doctrine:
        trial:
            user_entity: App\Entity\User
```

```php
use SolidWorx\Platform\SaasBundle\Trial\TrialUserInterface;

class User extends PlatformUser implements SubscribableInterface, TrialUserInterface
```

### SaaS: plan features follow the subscription status

A subscriber now gets their plan's feature values only while the subscription is `active`,
`trial`, `cancelled` (until the paid period ends) or `past_due`. A `pending`, `expired`, `paused`,
`unpaid` or `inactive` subscription gets the configured defaults, as if there were none. If your
defaults are generous because nobody without a plan could reach the app, make them what a
non-paying subscriber may use.

### SaaS: set the LemonSqueezy webhook secret

An empty `webhook_secret` now rejects every webhook with a 500, because anyone could sign a request
with an empty key. Set `LEMON_SQUEEZY_WEBHOOK_SECRET` to the signing secret of the webhook in
LemonSqueezy.

### SaaS: webhooks sync the plan

`subscription_created` and `subscription_updated` webhooks now switch the local plan to the one
whose plan id equals the webhook's `variant_id`. Remove your own listener that did the same.

## 0.2 → 0.3

### Disabled users

A disabled user (`enabled = false`) used to get "Invalid credentials." at sign-in, and kept any
session already open. They now get a message saying the account is disabled (only after a correct
password), and are logged out of open sessions on their next request.

`UserRepository::loadUserByIdentifier()` now returns disabled users too; the sign-in check moved
to `DisabledUserLoginListener`. If you call it yourself, check `isEnabled()`. `refreshUser()` now
reloads by id instead of by email.

### Emailed links need a trusted host

**Breaking (production only):** password reset and email verification links are built from the
request's host. With nothing checking that host, anyone could trigger one of those emails to a
victim with a forged `Host` header, and the genuine link inside would point at their site. Outside
debug mode the platform now refuses to build such a link unless one of these is set:

- `framework.router.default_uri`: if your app already sets it, you're done. Emailed links start
  with it, whatever the request said.
- `platform.security.base_url` (new, for example `https://app.example.com`): the same, for the
  emailed links only. Takes precedence over `default_uri`. Both accept `%env()%`, resolved at
  runtime.
- `framework.trusted_hosts`: Symfony rejects requests for any other host. Use this with
  domain-based multi-tenancy, so each tenant's links keep their own domain. If you also set
  `default_uri`, set `platform.security.base_url: ''` so the links use the request's host.

Until one is set, verification emails are **not sent**: signing up still works, and a critical
message is logged. The resend button reports that the email could not be sent, and the reset
pages show an error naming both settings. Console commands and workers are unaffected; they use
`framework.router.default_uri`.

### Password reset

The platform now ships a "forgot password" flow, built on `symfonycasts/reset-password-bundle`.
It is **off by default**; nothing changes until you set
`platform.security.reset_password.enabled: true`. Then:

- The platform kernel registers `SymfonyCastsResetPasswordBundle`. If Composer's Flex recipe added
  it to `config/bundles.php`, **remove that line and `config/packages/reset_password.yaml`**; the
  platform registers and configures the bundle itself. (Left in place they are tolerated, but the
  bundle then loads even while the feature is off.)
- Create the new `reset_password_request` table with a migration.
- Make sure your emails have a sender, for example `framework.mailer.headers.from`.
- Set `framework.router.default_uri`, `platform.security.base_url` or `framework.trusted_hosts`; see
  [Emailed links](#emailed-links-need-a-trusted-host). Outside debug mode the reset pages refuse
  to run until one is set.
- The login page and the change-password page link to `/reset-password`, and
  `LoginExtension::defaultFormLoginConfig()` makes `^/reset-password` public ahead of your own
  access-control rules.

See [the password reset guide](./docs/src/content/docs/security/reset-password.md).

`symfony/rate-limiter` moved from `require-dev` to `require`; the reset form is rate limited per IP.

**Changed markup:** the login page is now built on the new `Ui:AuthCard` component, and its
`social_login` block renders inside the card under the form. A template extending
`@Ui/Security/login.html.twig` that overrides `social_login` keeps working. The password rules list
on the change-password page is now the `Ui:PasswordRequirements` component; its
`password_requirements` block still exists.

### Email verification

The platform now owns email verification, built on `symfonycasts/verify-email-bundle`. The platform
kernel registers that bundle while the feature is enabled, so **remove
`SymfonyCasts\Bundle\VerifyEmail\SymfonyCastsVerifyEmailBundle` from your `bundles.php`** — a
bundle cannot be registered twice. It is on by default under `platform.security.email_verification`:

- New, unverified users get a signed link (valid **7 days**, `lifetime`) when they are saved.
- `GET /verify` (`_solidworx_platform_verify_email`) checks the link, marks the user verified and
  signs them in through the `form_login` of `firewall` (default `main`).
- `POST /verify/resend` (`_solidworx_platform_verify_email_resend`) sends a new link, CSRF-checked
  and limited to one a minute. Render the button with
  `@SolidWorxPlatform/EmailVerification/_resend_form.html.twig`.
- Unverified users see a banner, with that button, at the top of every page. Change its wording by
  pointing `banner_template` at a template extending
  `@SolidWorxPlatform/EmailVerification/banner.html.twig`. The profile page shows the button too.
- Gate actions with `EmailVerificationGateInterface::isGated()` (or the `is_email_verification_gated()`
  / `email_verification_message()` Twig functions), and refuse unverified users on a firewall with
  `Security\EmailVerification\VerifiedUserChecker`.

**Breaking:** `Model\UserInterface` now declares `getEmail()`, `isVerified()` and `setVerified()`.
Users extending `Model\User` already have them.

Set `enabled: false` to turn it all off: the bundle, the `/verify` routes and the services behind
them are not registered, and the gate never gates.

### Two-factor routes

The `2fa_login`, `2fa_login_check`, `/2fa/resend` and `/profile/two-factor` routes are now
registered by the platform kernel only when `platform.security.two_factor.enabled` is true. They
are no longer in `Resources/config/routing.php` or on controller attributes, so nothing changes in
your routing config; with 2FA disabled the routes simply no longer exist.

### User profile section

Every signed-in user now gets a profile section — `/profile`, `/profile/edit`, `/profile/password`
and, when 2FA is enabled, `/profile/two-factor` — with a navigation column listing its pages, and
a **Profile** entry leading the user dropdown. See
[the profile guide](./docs/src/content/docs/security/profile.md).

Nothing is required to upgrade, but these changed shape:

- **Two-factor authentication moved out of the user dropdown.** It is now an entry on the new
  `profile_menu`, so it sits with the other account pages instead of behind the avatar. The route
  and the path are unchanged, so existing links keep working. If you linked to it from a menu
  builder of your own, nothing breaks — but the platform no longer puts it in `user_menu`.
- **`UserMenu::PRIORITY_ACCOUNT` no longer has a platform entry at it.** The constant stays, as the
  anchor for registering an account-level entry in the dropdown. Anything you registered relative to
  it still lands where it did.
- **Profile pages extend `profile_layout` rather than `ui_layout_app`.** A template of your own that
  extends a shipped profile page picks the navigation up automatically. One that *replaced* a page
  outright keeps working as it is, and can opt into the section by extending `profile_layout`.
- **`show.html.twig` no longer exports the `security_item()` macro.** Security rows are now
  `<twig:Ui:SettingRow>`, the shared component the two-factor page uses as well, so a setting reads
  the same wherever it appears. Replace `{{ profile.security_item(…) }}` calls with the component —
  see [the profile guide](./docs/src/content/docs/security/profile.md#overriding-blocks). The `detail()` macro is
  unchanged.
- **`show.html.twig` no longer defines `page_title_actions`.** The "Update profile" button lives in
  the details card footer. Override the block yourself if you want a header action back.
- **Every Symfony password field now renders a show/hide toggle**, from the form theme's
  `password_widget`. No markup changes are needed; if you had built your own toggle around a
  `PasswordType`, remove it or you will get two.

- **`SolidWorx\Platform\PlatformBundle\Model\UserInterface` gained `setPassword(string): static`.**
  It is what lets the platform rotate a password on the user's behalf. Classes extending
  `Model\User` already have it; a class implementing the interface directly has to add it.
- **`Model\User::setMobile()` now accepts `null`.** The column has always been nullable, and an
  optional form field submits `null` when it is cleared. Widening a parameter type is
  backwards-compatible for callers; an override in your own user class has to widen with it.
- **`@SolidWorxPlatform/Form/theme.html.twig` now `{% use %}`s `bootstrap_5_layout.html.twig`.**
  The theme decorates blocks with `{{ parent() }}`, which Twig forbids in a template that neither
  extends nor uses another — so the theme could not previously be registered at all. Register it
  on its own now; it carries the Bootstrap layout with it, and there is no need to list
  `bootstrap_5_layout.html.twig` alongside it.

`platform.yaml` gained a `platform.profile` section (the form type, the four templates — including
`templates.layout`, the section's chrome — and the password rules). Every key is optional;
regenerate `platform-schema.json` with `php bin/console platform:generate-schema` to pick them up in
your editor.

The UI bundle also gained three shared Twig components — `Ui:SettingRow`, `Ui:SettingsNav` and
`Ui:PasswordField` — and `Ui:Card` gained `icon` and `iconColor` props. See
[UI Components](./docs/src/content/docs/frontend/components/index.md). `Ui:Card` now wraps its title and subtitle in a
`<div>` so the subtitle sits under the title rather than beside it; a stylesheet targeting
`.card-header > .card-title` directly may need adjusting.

### Tabler page layouts

The UI bundle now ships three layouts — `ui_layout_app` (sidebar + top navbar),
`ui_layout_condensed` (top navbar only) and `ui_layout_clean` (no navigation) — all extending the
existing `@Ui/Layout/base.html.twig`. See [the layouts guide](./docs/src/content/docs/frontend/layouts.md).

Nothing is required to upgrade, but a few things changed shape:

- **`platform.yaml` gained `ui.templates.layouts` and `ui.layout`.** The first swaps a layout for
  your own template, the second sets application-wide layout defaults. Both are optional.
  Regenerate `platform-schema.json` with `php bin/console platform:generate-schema` to pick up the
  new keys in your editor.
- **`@Ui/Layout/security.html.twig` now extends `ui_layout_clean` in centred mode** and renders the
  brand above the card. Pages extending it keep working — the `content` block is unchanged. Remove
  the brand with `{% block clean_brand %}{% endblock %}`.
- **The document title now reads `<page title> · <app name>`.** Override the `head_title` block to
  restore the previous behaviour.
- **Flash messages render as `Ui:Alert` components** rather than hand-written `div.alert` markup,
  and every layout renders them — previously only the security layout did.
- **Two-factor templates fall back to `ui_layout_clean`** when
  `platform.security.two_factor.base_template` is not set, instead of failing to resolve a template.
- **`@SolidWorxPlatform/Menu/menu.html.twig` accepts two new render options**, `root_class` and
  `auto_close`, so the same menu renders in both the vertical sidebar and the horizontal navbar.
  The defaults are unchanged.
- **New `menu_exists(name)` Twig function**, so a template can render a menu only when a builder
  registered it.

### Layout options are validated, and `ui_layout()` is the preferred way to set them

Layout options now go through `SolidWorx\Platform\UiBundle\Layout\LayoutOption`, the single source
of truth behind the `platform.ui.layout` tree, the runtime defaults and the new Twig helpers.

- **New `ui_layout()` Twig function.** It takes the options as named arguments, so an option that
  does not exist is a compile-time error listing every valid name, and an IDE can resolve the whole
  list from the PHP signature:

  ```twig
  {% set layout = ui_layout(navbar_theme: 'dark', navbar_sticky: true) %}
  ```

  The plain hash form keeps working — both go through the same validation.

- **Unknown options and invalid values now throw** instead of being silently ignored. If you had a
  typo such as `{navbar_stick: true}`, it will now fail with
  `Unknown layout option "navbar_stick". Did you mean "navbar_sticky"?`.

- **New `ui_layout_resolve()` Twig function**, which merges the defaults, the application
  configuration and a template's own options. A custom base template should call it once:
  `{% set layout = ui_layout_resolve(layout|default({})) %}`.

- **The `ui_layout_defaults` Twig global has been removed.** It only existed so `base.html.twig`
  could merge the configuration by hand; `ui_layout_resolve()` does that now. Nothing else used it.

- **`twig/twig` now requires `^3.13`** (was `^3.12`) for the `{% types %}` tag the layouts use to
  declare their variables.

### Monolog is an optional dependency

`TenantLoggingProcessor` adds the current tenant to log records. It was registered unconditionally,
so applications without `monolog/monolog` installed failed to compile the container. It is now only
registered when Monolog is present; nothing changes for applications that already have it.

### Security config helpers migrated to Symfony 7.4 array-shape config (BC break)

Symfony 7.4 [deprecated the fluent PHP config-builder format](https://github.com/symfony/symfony/blob/7.4/src/Symfony/Component/DependencyInjection/CHANGELOG.md)
for semantic (bundle/extension) configuration in favour of returning a YAML-like
array-shape, e.g.:

```php
namespace Symfony\Component\DependencyInjection\Loader\Configurator;

return App::config([
    'security' => [
        'firewalls' => [
            'main' => ['pattern' => '^/', 'lazy' => true],
        ],
    ],
]);
```

The platform's reusable security helpers previously required live `Symfony\Config\*`
builder objects, so they could **not** be called from the new array-shape format —
apps migrating to array config were forced to hand-inline (copy/paste) the helpers'
output, which then silently drifted from the platform defaults on every upgrade.

The helpers are now **array-returning**, and the platform standardises on a single
config format — the fluent builders have been **removed** (see below):

- `LoginExtension::defaultFormLoginConfig(array $overrides = []): array` — returns the
  **complete** `security` payload (`['security' => …]`), with 2FA auto-detected.
- `TwoFactorExtension::securityConfig(): array` — the internal 2FA fragment.

#### New usage

The helper returns the whole `security` config, so the common case is one line:

```php
namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use SolidWorx\Platform\PlatformBundle\DependencyInjection\Extension\LoginExtension;

return App::config(LoginExtension::defaultFormLoginConfig());
```

App-specific settings go in `$overrides`, which is **deep-merged** onto the platform
defaults — associative arrays merge by key, scalars are overwritten, and sequential
lists (like `access_control`) are concatenated with the platform's values first. You
only write the keys you want to change:

```php
return App::config(LoginExtension::defaultFormLoginConfig([
    'password_hashers' => [App\Security\ApiUser::class => ['algorithm' => 'auto']],
    'providers' => ['api_users' => ['id' => App\Security\ApiUserProvider::class]],
    'firewalls' => [
        'main' => [
            'custom_authenticators' => [OAuthAuthenticator::class],
            'form_login' => ['default_target_path' => '_select_company'],
        ],
        'api' => ['pattern' => '^/api', 'stateless' => true],
    ],
    'access_control' => [
        ['path' => '^/admin', 'roles' => ['ROLE_ADMIN']],
    ],
]));
```

No more manual `array_replace_recursive()` or `...spread` — the helper does the merge,
and `access_control` ordering (platform rules before yours) is handled automatically.

#### Two-factor authentication is now auto-detected (the `enableTwoFactor` parameter is gone)

Previously you passed `defaultFormLoginConfig(enableTwoFactor: true)`. That parameter
has been **removed**. 2FA is now driven entirely by `platform.yaml`
(`platform.security.two_factor.enabled`): when it is on, the helper automatically folds
the `two_factor` firewall block and the 2FA access-control rules into its output.

This works via a small compile-time bridge: the platform kernel publishes the parsed
platform config to `SolidWorx\Platform\PlatformBundle\Config\PlatformConfigState` at
boot, the helper reads the flag from it while `security.php` is evaluated, and a
compiler pass clears it at the end of the build. Requirement: your application kernel
must extend `SolidWorx\Platform\PlatformBundle\Kernel` (already a prerequisite). If it
does not, 2FA is treated as disabled.

#### BC break — the fluent config builders have been removed

The platform now supports a **single** config format. The fluent helpers that took
live `Symfony\Config\*` builder objects have been **removed** (not just deprecated):

- ~~`LoginExtension::configureDefaultFormLogin(SecurityConfig $config, bool $enableTwoFactor = false): FirewallConfig`~~
- ~~`TwoFactorExtension::configureSecurity(FirewallConfig $config, AccessControlConfig $accessControlConfig): void`~~

Migrate your `config/packages/security.php` to the array-shape format and call the
array helpers above. Concretely, replace:

```php
use Symfony\Config\SecurityConfig;
use SolidWorx\Platform\PlatformBundle\DependencyInjection\Extension\LoginExtension;

return static function (SecurityConfig $config): void {
    $main = LoginExtension::configureDefaultFormLogin($config, true);
    $main->customAuthenticators([OAuthAuthenticator::class]);
    $main->formLogin()->defaultTargetPath('_select_company');
};
```

with the array-shape form shown under **New usage** above. `TwoFactorExtension::enable()`
is unchanged.

#### Bug fix — the resend-code access-control rule is now registered and matches its route

When 2FA is enabled (via `platform.yaml`), the helper now emits **both** 2FA
access-control rules, with the more specific one first:

```php
['path' => '^/2fa/resend', 'roles' => ['IS_AUTHENTICATED_2FA_IN_PROGRESS']],
['path' => '^/2fa',        'roles' => ['IS_AUTHENTICATED_2FA_IN_PROGRESS']],
```

Two things were wrong before. First, the fluent helper called `->path()` twice on the
*same* access-control entry; the second call overwrote the first, so only `^/2fa` ever
materialised. Second, the registered path (`^/2fa/resend-email`) did not match the
actual resend route, which is `/2fa/resend` (`ResendTwoFactorCode`).

Both are fixed: the rules are now distinct array entries, and the resend rule's path is
**derived from `ResendTwoFactorCode::PATH`** — the single source of truth shared with
the route attribute — so it always matches the real route and is ordered **before**
`^/2fa` so the broader prefix does not shadow it (access-control rules are matched
top-to-bottom, first match wins).
