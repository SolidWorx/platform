# Changelog

## Unreleased

### Added

- `ResetPasswordMailer`: send the password reset email from code other than the form, so
  non-form callers (an API, a console command) send exactly the same email.
- `platform.multi_tenancy.tenant_column` (`name`, `nullable`): the join column of every tenant-aware
  entity, so an app can keep an existing column such as `company_id`.
- The tenant filter limits the user entity to the members of the tenant in scope.

### Changed

- `TenantAwareTrait` maps a `ManyToOne` to the tenant: `getTenant()` returns the app's tenant
  entity, and `setTenantId()` is replaced by `setTenant()`. See UPGRADE.md.

### Fixed

- The tenant filter now works on PostgreSQL and SQLite. It bound the tenant id as raw binary,
  which the PostgreSQL driver cannot quote (every filtered query threw a `TypeError`) and SQLite
  truncates at the first NUL byte. Enable it with `TenantFilter::enableFor()`.
- The email verification link works when it is opened signed out. `LoginExtension::defaultFormLoginConfig()`
  now makes `/verify` public while email verification is on. A catch-all `^/` rule used to send
  the user to the login page, so the address was never verified. `/verify/resend` still needs a
  signed-in user.
- The email verification link signs the user in only once. Opening it again, while it is still
  valid, leads to the login page, so a used link left in a mailbox no longer signs anyone in.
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
