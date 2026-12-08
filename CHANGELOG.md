# Changelog

## Unreleased

### Added

- `ResetPasswordMailer`: send the password reset email from code other than the form, so
  non-form callers (an API, a console command) send exactly the same email.
- `platform.multi_tenancy.tenant_column` (`name`, `nullable`): the join column of every tenant-aware
  entity, so an app can keep an existing column such as `company_id`.
- `platform.multi_tenancy.tenant_column.lead_indexes`: set it to false to keep the indexes and
  unique constraints of tenant-aware entities as declared, instead of making the tenant column lead
  each of them.
- The tenant filter limits the user entity to the members of the tenant in scope.

### Changed

- `TenantAwareTrait` maps a `ManyToOne` to the tenant: `getTenant()` returns the app's tenant
  entity, and `setTenantId()` is replaced by `setTenant()`. See UPGRADE.md.

### Fixed

- The tenant filter now works on PostgreSQL and SQLite. It bound the tenant id as raw binary,
  which the PostgreSQL driver cannot quote (every filtered query threw a `TypeError`) and SQLite
  truncates at the first NUL byte. Enable it with `TenantFilter::enableFor()`.
- `PlatformConfigBuilder::withSaasConfig()` and `withUiConfig()` now emit root-level `saas` and
  `ui` sections. They used to nest them under `platform`, which failed at boot with
  `Unrecognized option "saas" under "platform"`, so a `platform.php` using them could not load.
- A `saas` or `ui` section nested under `platform:` now fails with an error saying to move it to
  the root, instead of `Unrecognized option`. The configuration docs showed the nested form; they
  now show `saas:` at the root.
- `PlanFeatureManager::setFeature()` and `removeFeature()` now clear the cached value for that
  feature. They used to delete a wildcard key, which cache pools do not support, so the old value
  kept being served from the cache until it was cleared.
