# Moving an app's own tenancy onto the platform

Read this when the app already scopes data by an owner of its own: a `Company`, `Organisation`,
`Account` or `Team` entity that other entities reference, a "current company" kept in the session, a
selector service, a custom Doctrine filter, or repository methods that all add
`WHERE company_id = :current`.

The goal is one tenancy system, the platform's. Do not keep the old one running alongside it and do not
write an adapter that lets the platform read the old "current company": two sources of truth for the
current tenant is how data leaks between customers.

## 1. Map what exists

Write down, before changing code:

| Old piece | Platform replacement |
|---|---|
| The owner entity (`Company`) | The tenant entity: your class extending `Model\Tenant`, set in `models.tenant` |
| The user ↔ owner join (`company_user` table, `Company::$users`, `User::$companies`) | `UserTenant` rows (or your class extending `Model\UserTenant`, set in `models.user_tenant`) |
| `ManyToOne Company` on each owned entity | `TenantAwareInterface` + `TenantAwareTrait` (`tenant_id` ULID) |
| Session key / `CompanySelector::getCompany()` | `TenantContext::getTenantId()` + `TenantRepository::find()` |
| Company picker page and menu | `/tenant/select` and `<twig:Platform:Tenant:Switcher />` |
| "Create company" page | `/tenant/onboarding`, `TenantOnboardingFormEvent`, `TenantCreatedEvent` |
| Custom `SQLFilter`, Doctrine listener that sets `company` on persist | The platform's `tenant` filter and `prePersist` listener; delete the old ones |
| Voter "user belongs to company" | `TenantVoter::TENANT_ACCESS`, checked automatically on every request |
| Commands that loop companies and set the session/filter | `TenantManager::runAs($tenant, fn () => ...)` |

Search for every use of the old pieces (`grep -rn "CompanySelector\|getCompany()\|company_id\|->setCompany("`
and the equivalents for the app's names) so none are left behind.

## 2. Keep the owner table as the tenant table when you can

The platform's tenant id is a ULID (`Ulid`, stored with Symfony's `UlidType`).

- **Owner ids are already ULIDs:** make the owner entity the tenant. Have it extend
  `SolidWorx\Platform\PlatformBundle\Model\Tenant`, keep its table name with `#[ORM\Table(name: 'company')]`,
  move its own columns across, and remove the ones the base already maps (`id`, `name`, `created_at`,
  plus `domain` and `created_by_id`, which the migration adds). Then every existing `company_id` value
  is already the right `tenant_id`. Keep the class name if the app uses it widely.
- **Owner ids are integers or UUIDs of another type:** still extend the base model, add the new ULID
  primary key in a migration, keep the old id in a temporary column, and map through it when you fill
  `tenant_id` and `UserTenant` rows. Drop the old column once nothing reads it.

The base constructor is `__construct(string $name, ?Ulid $createdById = null)`. If the owner entity's
constructor differs, call `parent::__construct($name)` from it.

## 3. Convert the owned entities

For each entity with a `ManyToOne` to the owner:

1. Add `implements TenantAwareInterface` and `use TenantAwareTrait;`.
2. Remove the `company` relation, its getter/setter, and every `setCompany(...)` call: the platform
   fills `tenant_id` on persist.
3. Replace `#[ORM\UniqueConstraint(columns: ['company_id', 'number'])]` with
   `#[ORM\UniqueConstraint(columns: ['number'])]`; `tenant_id` is prepended automatically. Remove
   `unique: true` from single columns (see SKILL.md section 3).
4. Remove `company` conditions from repositories and query builders.

Code that reads `$invoice->getCompany()` for display (the company's name on a PDF) should load the
tenant through `TenantRepository::find($invoice->getTenantId())`.

## 4. One migration, data included

Generate with `doctrine:migrations:diff`, then edit it so that, in order, it:

1. Alters the owner table into the tenant shape (adds `domain`, `created_by_id`, `created_at` if
   missing; new ULID id if needed).
2. Creates `platform_user_tenant` (or your membership table) and copies the old join table into it:
   `INSERT INTO platform_user_tenant (id, user_id, tenant_id, created_at) SELECT ...`. Copy existing
   `user_id` and company id values as they are (same storage format). Each new row also needs its own
   ULID id: generate it in PHP and convert it the way Doctrine stores it, so it matches the other ids
   whatever the database:

   ```php
   use Doctrine\DBAL\Types\Type;
   use Symfony\Bridge\Doctrine\Types\UlidType;
   use Symfony\Component\Uid\Ulid;

   $id = Type::getType(UlidType::NAME)->convertToDatabaseValue(new Ulid(), $connection->getDatabasePlatform());
   ```

   Do not guess between `toBinary()` and `toRfc4122()`: the format depends on the database, and a
   mismatch only shows up later as memberships that never match.
3. Adds `tenant_id` to each owned table and fills it from the old `company_id`
   (`UPDATE invoice SET tenant_id = company_id` when ids are shared, or a join through the mapping
   column otherwise).
4. Drops the old foreign keys, `company_id` columns and the old join table.

Run it on a copy of production data first and count rows per tenant before and after; every row in an
owned table must end with a non-null `tenant_id`:

```sql
SELECT COUNT(*) FROM invoice WHERE tenant_id IS NULL;   -- must be 0
```

## 5. Remove the old system

Delete the selector service, the old filter and listeners, the company picker controller and
templates, the session key handling, and the old voter. Replace links to the old picker with
`path('solidworx_platform_tenant_select')`. Add `#[WithoutTenant]` to signed-in pages that used to work
"before a company is picked" (account settings, billing).

## 6. Check

- `bin/console doctrine:schema:validate` passes and `doctrine:migrations:diff` produces nothing.
- `grep` for the old selector, `getCompany`, `company_id` returns nothing outside migrations.
- Signed in as a user of two companies: the switcher lists both, each shows only its own rows, and a
  URL to the other company's record returns 404.
