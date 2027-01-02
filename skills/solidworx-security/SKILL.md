---
name: solidworx-security
description: Configures sign-in security in a Symfony app that already runs on SolidWorx Platform - two-factor authentication (TOTP, email codes, backup codes, trusted devices), forgot-password / password reset, email verification and its banner, password rules, access_control rules, extra firewalls (an API firewall, a public area), user checkers, role_hierarchy, per-permission voter strategies and the CSP/HSTS security headers, all through platform.yaml and LoginExtension::defaultFormLoginConfig() in security.php. Use it whenever someone wants to turn on or fix 2FA, "forgot password", "verify your email", password strength, login throttling, remember-me, logout, who can reach which URL, or asks why users are locked out of /2fa, /reset-password or /verify, why reset or verification emails are not sent, why a voter is being ignored, or why the CSP blocks a script. Do not use it to install the platform into an app for the first time (use solidworx-install), and not for tenant access or subscription paywalls.
license: MIT
compatibility: solidworx/platform 0.5+, PHP 8.4+, Symfony 8.1+, Doctrine ORM.
---

# Security and two-factor authentication on SolidWorx Platform

The platform builds the whole `security` config from one helper,
`LoginExtension::defaultFormLoginConfig()`, and switches features on from `platform.yaml`. Almost
every security change in a platform app is therefore one of two edits:

- **A feature flag in `platform.yaml`** (two-factor, password reset, email verification, password
  rules, voter strategies). The kernel registers the matching bundle, routes and access rules itself.
- **An `$overrides` array passed to the helper in `config/packages/security.php`** (access rules,
  extra firewalls, providers, role hierarchy, firewall tweaks).

Hand-written `scheb_2fa`, `reset_password` or `security.yaml` config fights the platform and is the
usual cause of a broken boot or a lock-out. Prefer the two edits above.

## 1. Inspect first

Read before you change anything:

- `composer show solidworx/platform` gives the version. No platform, or a `src/Kernel.php` that does
  not extend `SolidWorx\Platform\PlatformBundle\Kernel`: stop and install it first (the
  `solidworx-install` skill).
- `platform.yaml` (or `.yml`/`.php`, only one exists) at the project root: what is under
  `platform.security` and `platform.profile` already.
- `config/packages/security.php`. If it calls `LoginExtension::defaultFormLoginConfig()`, every flag
  below wires itself into the firewall. If the app still has a `security.yaml`, or builds the array by
  hand, the access rules and the `two_factor` firewall block are not added for it: either move it onto
  the helper (keep every firewall, rule and provider it has) or add those pieces by hand as noted in
  each section.
- `config/bundles.php` and `config/packages/` for leftovers from Flex recipes:
  `SchebTwoFactorBundle`, `SymfonyCastsResetPasswordBundle`, `SymfonyCastsVerifyEmailBundle` lines,
  `config/packages/scheb_2fa.yaml`, `config/routes/scheb_2fa.yaml`, `config/packages/reset_password.yaml`.
  The kernel registers those bundles itself when their flag is on; remove the lines and files unless a
  section below says to keep one. They are clutter, not an outage: the platform swaps the recipe's
  `fake_request_repository` for its own, so do not tell the user reset is broken because of it.
- Mail: `MAILER_DSN` and whether `framework.mailer.headers.from` is set. Reset, verification and 2FA
  email codes all send mail, and Symfony refuses to send one without a `From` address.
- Migrations: is DoctrineMigrationsBundle installed (`migrations/`)? It decides between generating a
  migration and `doctrine:schema:update`.

Then work only on what the user asked for. Each feature below stands alone.

## 2. Two-factor authentication

Turn it on in `platform.yaml`:

```yaml
platform:
  security:
    two_factor:
      enabled: true
      # Optional. The layout the TOTP and email challenge pages extend; it must define a
      # `content` block. Leave it out to use the platform's clean layout.
      # base_template: 'layout/two_factor.html.twig'
```

If `platform.yaml` already sets `base_template`, open that template and confirm it defines
`{% block content %}`. The challenge page renders only that block, so a layout without one (such as
`@Ui/Layout/base.html.twig`, which has only `body`) gives a blank page where the code should be
entered. Remove the setting, or point it at `@Ui/Layout/clean.html.twig` or an app layout with a
`content` block.

That is the whole switch. With the helper in `security.php`, the `main` firewall gains a
`two_factor` block (`/2fa` form, `/2fa_check`) and two access rules that let half-signed-in users
reach `/2fa` and `/2fa/resend`. Do not add a `two_factor` block or `/2fa` rules yourself.

What the user gets:

- TOTP (authenticator apps), email codes, backup codes and 30-day trusted devices.
- `/profile/two-factor`, where each signed-in user turns their own factors on and off,
  regenerates backup codes and forgets trusted devices. It appears in the profile navigation by
  itself. To put the same controls on another page, render `<twig:Platform:Security:TwoFactor />`.
  Its actions need `IS_AUTHENTICATED_FULLY`, so require that on the page too.
- 2FA is per user and off until the user enables a factor. Nothing changes for existing users until
  they do.

The 2FA columns (`totp_secret`, `email_auth_enabled`, `auth_code`, `backup_codes`, `trusted_version`)
come from the platform `User` model and are mapped whether or not the flag is on, so there is usually
no migration. Run `doctrine:schema:validate` to make sure.

`totp_secret` and `auth_code` are `#[Encrypted]`: plain text without `symfony/doctrine-orm-key-management`, so
recommend that package. Installing it in an app that has users needs a migration that extends
`SolidWorx\Platform\PlatformBundle\Doctrine\Migration\EncryptTwoFactorSecrets`, or those users cannot be loaded.
The Two-Factor Authentication docs page has the steps.

Email codes need a sender address. If the app has no `framework.mailer.headers.from`, set one there,
or set it for 2FA only:

```yaml
# config/packages/scheb_2fa.yaml - only while two_factor.enabled is true
scheb_two_factor:
  email:
    sender_email: '%env(MAILER_FROM)%'
```

This file is the one exception to "remove the recipe files": the platform's `scheb_two_factor`
config is prepended, so your keys win. But the bundle only exists while the flag is on, so this file
breaks the boot ("no extension able to load scheb_two_factor") as soon as 2FA is turned off. Tell the
user, or keep the sender in `framework.mailer.headers.from` instead and skip the file.

Enabling a factor from your own code (an onboarding step, an admin action):

```php
$user->setTotpSecret($totpAuthenticator->generateSecret()); // Scheb\TwoFactorBundle\Security\TwoFactor\Provider\Totp\TotpAuthenticatorInterface
$user->enableEmailAuth(true);
$user->is2FaEnabled(); // true when any factor is on
```

The platform has no setting that forces 2FA on a role. If the user wants that, say so and build it
in the app (a listener that sends users with the role and `is2FaEnabled() === false` to
`/profile/two-factor`), rather than inventing a config key.

Read [references/customising-pages.md](references/customising-pages.md) to restyle the challenge pages.

## 3. Password reset ("forgot password")

Off by default. Every step matters; a missed one produces a reset form that silently sends nothing.

1. Turn it on:

   ```yaml
   platform:
     security:
       reset_password:
         enabled: true
   ```

2. Create the `reset_password_request` table. It is only mapped while the flag is on, so clear the
   cache first, then `make:migration` (show the user the migration) or `doctrine:schema:update --force`
   on a database without real data.
3. Make sure mail has a `From` address (`framework.mailer.headers.from`).
4. Pin the host the emailed link points at, or production refuses to send it. The link would
   otherwise use the request's `Host` header, which an attacker can forge. Pick one:
   - `framework.router.default_uri: '%env(APP_URL)%'` (also fixes URLs in console commands), or
   - `platform.security.base_url: '%env(APP_URL)%'` (emailed links only; wins over `default_uri`), or
   - `framework.trusted_hosts` for apps served on several domains (per-tenant domains), with
     `platform.security.base_url: ''` if `default_uri` is also set.
   In debug mode the request host is used as is, so this only bites in production. Never hard-code a
   real domain; read it from the environment. `base_url` and the LemonSqueezy credentials are the only
   `platform.yaml` values whose `%env()%` is read at runtime; every other `%env()%` in
   `platform.yaml` is fixed when the cache is built.
5. `php bin/console cache:clear`.

The login page and the change-password page then show **Forgot password?** by themselves. The helper
adds `^/reset-password` as `PUBLIC_ACCESS` ahead of the app's rules, so a catch-all `^/` rule does not
lock signed-out users out. Without the helper, add that rule yourself, first.

Tunables, all under `platform.security.reset_password`: `lifetime` (seconds, default 3600),
`throttle_limit` (seconds between links to one user, default 900), `rate_limit.limit` /
`rate_limit.interval` (per IP, default 5 per 15 minutes), `enable_garbage_collection`, `firewall`.

The reset form deliberately shows the same "check your email" page for unknown, disabled and
throttled addresses and for mail failures. When the user reports "no email arrives", do not change
that page; check the logs, the sender address, `MAILER_DSN`, the host setting from step 4, and
whether the account is enabled.

To send the same email from an API endpoint or a command, inject
`SolidWorx\Platform\PlatformBundle\Security\ResetPassword\ResetPasswordMailer` and call
`->send($email)`. It returns the token or `null`; answer the caller the same way in both cases, and
add your own rate limit to that endpoint.

## 4. Email verification

**On by default.** Every new user saved unverified gets a signed link by email (valid 7 days); an
unverified signed-in user sees a "verify your email" banner with a resend button on every page.
The link opens a page whose button marks the user verified. It never signs them in.
Unverified users can still sign in;
verification limits only what the app chooses to gate.

Settings under `platform.security.email_verification`: `enabled`, `lifetime` (seconds), `firewall`,
`banner_template`, `email.template`, `email.subject`. It shares the mail sender and the
`platform.security.base_url` / `default_uri` / `trusted_hosts` host rule with password reset (section
3, steps 3 and 4); without them no link is sent and an error is logged.

Users created by an admin, an import or a console command should be saved with `setVerified(true)`
when the address is already trusted, or they get an email and a banner.

The link lands on `/verify`, usually opened signed out from a mail client. The helper makes
`^/verify$` public ahead of the app's rules while verification is on; `/verify/resend` stays behind
sign-in. If `debug:config security` shows no `^/verify$` rule (an older platform version, or a
`security` config built without the helper) and the app has a catch-all such as
`['path' => '^/', 'roles' => ['ROLE_USER']]`, a user who opens the link is sent to the login page
and is never verified. Add the rule before the catch-all, anchored with `$`:

```php
['path' => '^/verify$', 'roles' => ['PUBLIC_ACCESS']],
```

Gate an action on verification:

```php
use SolidWorx\Platform\PlatformBundle\Security\EmailVerification\EmailVerificationGateInterface;

if ($this->verificationGate->isGated()) {           // false for verified users and when the feature is off
    $this->addFlash('error', $this->verificationGate->reason('sending invoices'));
    // "Please verify your email address before sending invoices."
    return $this->redirectToRoute('app_invoices');
}
```

```twig
{% if is_email_verification_gated() %}
    <button class="btn" disabled title="{{ email_verification_message('sending invoices') }}">Send</button>
{% endif %}
```

To refuse unverified users at sign-in on one firewall (usually an API), use the platform's checker:

```php
'firewalls' => [
    'api' => [
        'pattern' => '^/api',
        'stateless' => true,
        'user_checker' => SolidWorx\Platform\PlatformBundle\Security\EmailVerification\VerifiedUserChecker::class,
        // ...
    ],
],
```

Do not put it on `main`: the banner and the resend button are how a user signs in and finishes
verifying. To turn the whole feature off: `email_verification: { enabled: false }`.

## 4b. Sign-up, Google and confirming who you are

Both are off until they are turned on:

```yaml
platform:
  security:
    registration: { enabled: true }          # /register, and its link on the login page
    social_login:
      enabled: true
      google: { client_id: '%env(GOOGLE_CLIENT_ID)%', client_secret: '%env(GOOGLE_CLIENT_SECRET)%' }
```

- Register `https://<app>/social-login/google/callback` at Google, and create the migration (`google_id` is unique).
- Route `RegisterUser`, `SendResetLink` and `SendEmailMessage` to a Messenger transport, with `base_url` or
  `default_uri` set, so that the pages take as long for an unknown address as for a known one.
- Never make the sign-up page say that an address is taken. Its owner is told by email.
- Another provider is a client under `knpu_oauth2_client.clients` with the route
  `_solidworx_platform_social_login_callback`, plus a service that implements `IdentityProvider`. Do not write an
  authenticator for it.
- An unverified account is not joined with Google on purpose. Do not work around it.
- `registration.form_type` names a form that fills in a `Registration`; `templates.register` and
  `templates.check_email` replace the pages.
- Symfony's `#[IsGranted('IS_AUTHENTICATED_VERY_RECENTLY')]` on a controller or action sends a user who signed in
  more than five minutes ago to the login page and back. Put it on the page that shows the form too. Change the
  time with `very_recent_authentication_lifetime` in the overrides. Do not build a page that asks for the password.
- The email address is changed on `/profile/email`, and only once the new address is confirmed.

## 5. Access rules, firewalls and other security config

Pass app-specific config as the `$overrides` argument. It is deep-merged onto the defaults:
associative arrays merge by key, scalars are replaced, lists (`access_control`) are appended after
the platform's own entries.

```php
<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use SolidWorx\Platform\PlatformBundle\DependencyInjection\Extension\LoginExtension;

return App::config(LoginExtension::defaultFormLoginConfig([
    'role_hierarchy' => [
        'ROLE_ADMIN' => ['ROLE_USER'],
    ],
    'firewalls' => [
        'api' => ['pattern' => '^/api', 'stateless' => true, 'access_token' => ['token_handler' => App\Security\ApiTokenHandler::class]],
        'main' => [
            'remember_me' => ['lifetime' => 1209600],
            'login_throttling' => ['max_attempts' => 3],
        ],
    ],
    'access_control' => [
        ['path' => '^/status$', 'roles' => ['PUBLIC_ACCESS']],
        ['path' => '^/admin', 'roles' => ['ROLE_ADMIN']],
    ],
]));
```

Things that go wrong here:

- **Every page needs a login.** The helper ends the list with `^/` as `IS_AUTHENTICATED_REMEMBERED`,
  so list only the exceptions: `PUBLIC_ACCESS` for public pages, a role for restricted ones. The rules
  apply to every firewall, so API endpoints that work without a token need a `PUBLIC_ACCESS` rule too.
- **Order of access rules.** First match wins: the platform's own pages (`/login`, the profiler,
  `/webhook/lemon_squeezy`, `/2fa`, `/reset-password`, `/verify`), then the app's rules, then the
  catch-all. An app that still has its own `^/` rule must keep its exceptions above it. On an older
  platform version `debug:config security` shows no final `^/` rule; the app then has to add it, and
  a public `^/login` rule before it.
- **Extra firewalls.** Add them under `firewalls`; the helper places them before `main`, whose `^/`
  pattern matches everything. Give each its own `pattern`. A firewall that needs to load platform
  users can use the `platform_user` provider.
- **The main firewall.** Change only the leaf keys you need (`remember_me.lifetime`,
  `login_throttling`, `form_login.default_target_path`, `logout.target`, `custom_authenticators`);
  siblings are kept. Changing `login_path` or `check_path` moves the generated login routes too.
  Defaults: remember-me 7 days, 5 login attempts per 15 minutes, logout at `/logout` back to `/`,
  and after login (and the 2FA challenge) back to the page the user asked for, or
  `default_target_path` if they opened `/login` directly. To always land on the default page, set
  `always_use_default_target_path: true` on both `form_login` and `two_factor`.
- **The login page.** The platform renders it; never add a login controller or route. Restyle it
  through `ui.templates.login`, a root-level section of `platform.yaml` (see the references file).
- **Disabled users.** `enabled = false` blocks sign-in on every firewall and logs a signed-in user out
  on their next request. New `User` objects start disabled, so code that creates users must call
  `setEnabled(true)`.
- **Replacing the helper.** Only when the app shares nothing with the defaults. Then it owns the
  `two_factor` block (`TwoFactorExtension::securityConfig()` returns it) and every platform access
  rule listed above.

## 5b. Timezone, locale and preferences

`platform.preferences.enabled: true` adds `/profile/preferences` (timezone, language, 12/24 hour
clock, week start) and applies the user's locale to each request. `default_timezone`, `default_time_format` and
`default_week_start` (monday, sunday or saturday) are the last fallback after the user and the tenant. Store times in UTC (the platform's UTC type does this for `datetime_immutable` columns; set
`platform.doctrine.types.utc_date_class: Carbon\CarbonImmutable` for Carbon, never map Carbon's Doctrine types) and use `UserClock`
(`timezone()`, `now()`, `weekStart()`, `timeFormat()`) for day and week boundaries (never read the raw `week_start` preference), and `|user_datetime`, `|user_date` and
`|user_time` to display them. An app adds its own fields to the page with a service implementing
`PreferenceProviderInterface` that yields `PreferenceDefinition::bool|string|int|choice()`, and reads
them with `UserPreferences::get($user, $key)`. The new columns need a migration. The User Profile docs page (`security/profile`) has the full options.
For date, time and range fields use the platform's `DatePickerType`, `TimePickerType` and
`DateRangePickerType`, which apply all of these settings on their own (see the solidworx-ui skill).

## 6. Password rules

The change-password page and the reset page validate against one policy:

```yaml
platform:
  profile:
    password:
      min_length: 12            # default 12
      strength: medium          # none | weak | medium | strong | very_strong (entropy, not character classes)
      check_compromised: true   # haveibeenpwned range API; skipped when unreachable
```

For a rule the config cannot express, decorate the policy. The requirement strings are shown to the
user as the list of rules, so keep both methods in step:

```php
<?php

declare(strict_types=1);

namespace App\Security;

use SolidWorx\Platform\PlatformBundle\Security\Password\PasswordPolicyInterface;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;
use Symfony\Component\Validator\Constraints\Regex;

#[AsDecorator(PasswordPolicyInterface::class)]
final readonly class CompanyPasswordPolicy implements PasswordPolicyInterface
{
    public function __construct(
        #[AutowireDecorated]
        private PasswordPolicyInterface $inner,
    ) {
    }

    public function constraints(): array
    {
        return [...$this->inner->constraints(), new Regex(pattern: '/\d/', message: 'Use at least one digit.')];
    }

    public function requirements(): array
    {
        return [...$this->inner->requirements(), 'At least one digit'];
    }
}
```

These rules apply where a user chooses a password through the platform's pages. A registration form
or create-user command of the app's own does not use them unless it adds `PasswordPolicyInterface`'s
`constraints()` to its password field.

## 7. A permission every voter must agree on

Symfony's default `affirmative` strategy grants as soon as one voter grants, so a voter that refuses
(a plan limit, a seat count) can be outvoted. Name the permissions that need agreement instead of
changing the strategy for the whole app:

```yaml
platform:
  security:
    access_decision:
      strategies:
        INVITE_MEMBER: unanimous     # affirmative | consensus | unanimous | priority
```

Only single string attributes use these strategies (`#[IsGranted('INVITE_MEMBER')]`,
`is_granted('INVITE_MEMBER', $subject)`); an attribute nobody votes on is refused. A voter can explain
a refusal with `$vote?->addReason('...')`, and the 403 message shows it. Do not also set
`security.access_decision_manager.service`; the platform refuses to compile with both.

The platform's own entries (`TENANT_CREATE: unanimous`) are always merged in and cannot be
overridden, so do not copy them into the map.

## 8. Security headers (CSP, HSTS)

The platform registers NelmioSecurityBundle and configures it; never install or enable it yourself.
In `prod` the Content Security Policy is enforced and http redirects to https; elsewhere the policy
is report-only. Only scripts, styles, fonts, frames and `fetch` calls from the app's own origin are
allowed (images from any https host, inline style attributes too). When the user loads a CDN script,
embeds a video, posts to a payment provider or redirects off-site:

To keep signed-in pages out of the browser cache (nothing to see with the back button after signing out), set
`platform.security.no_store: true` in `platform.yaml` instead of writing a response listener.

```yaml
# config/packages/nelmio_security.yaml - lists add to the platform's, values replace them
when@prod:
  nelmio_security:
    csp:
      enforce:
        script-src: ['https://cdn.example.com']
        frame-src: ['https://www.youtube-nocookie.com']
    external_redirects:
      allow_list: ['example-payments.com']
```

Put the same sources under `csp.report` for dev.

Redirects off-site and payment gateways (Stripe, PayPal, ...):

- Code that builds the redirect itself returns
  `new Nelmio\SecurityBundle\ExternalRedirect\ExternalRedirectResponse($url, [parse_url($url, PHP_URL_HOST)])`
  instead of a `RedirectResponse`. That allows only that response, with no global allow-list.
- A form that posts to the provider, or posts to the app and is then redirected there, also needs
  the provider's hosts in `csp.enforce.form-action`, because the browser checks the page with the form.
- Embedded fields or buttons (Stripe Elements, PayPal buttons) need their hosts in `script-src`,
  `frame-src` and `connect-src`.
- Apple Pay, Google Pay and other wallets need
  `permissions_policy.policies.payment: ['self', '<provider origin>']`. The platform denies
  `payment` by default.
- Gateways only known at runtime: decorate `nelmio_security.directive_set_builder.enforce` and
  `clone` the inner set before adding hosts. The inner set is shared across requests.

Full example: `docs/src/content/docs/security/headers.md`, section "Payment gateways". Give an inline `<script>` a
`nonce="{{ csp_nonce('script') }}"` instead of adding `'unsafe-inline'`. Behind a TLS-terminating
proxy, `framework.trusted_proxies` must be set or every request redirects to itself. Report-only
violations in the dev browser console are exactly what production will block.

## Checks before finishing

Run what applies to the change and fix what fails:

- `php bin/console cache:clear` boots. Flags in `platform.yaml` are baked into the container, so this
  is required after every flag change.
- `php bin/console debug:config security` shows the expected firewall and `access_control` order
  (with 2FA: a `two_factor` block on `main` and the `/2fa` rules first).
- `php bin/console debug:router` lists the feature's routes: `2fa_login` and `/profile/two-factor`,
  `/reset-password`, `/verify`.
- `php bin/console doctrine:schema:validate` passes (the reset table after enabling password reset).
- `php bin/console lint:container` passes.
- After a page or asset change: the browser console in `dev` shows no `Content-Security-Policy`
  violation.
- With 2FA on: `platform.security.two_factor.base_template` is unset or names a template with a
  `content` block.
- No `security.yaml`, unused `reset_password.yaml`, `config/routes/scheb_2fa.yaml` or Scheb/SymfonyCasts
  line in `bundles.php` is left over. If you cannot delete one, empty it and tell the user to delete
  it.
- With the server running: signed out, `GET /login` is 200, and each new public page (`/reset-password`)
  is 200 rather than a redirect to `/login`. For a 2FA change, sign in as a user with a factor enabled
  and confirm you land on `/2fa`.

Tell the user what changed, what they must set in the environment (`MAILER_DSN`, `APP_URL`, a sender
address), any migration you generated but did not run, and how to try the feature.
