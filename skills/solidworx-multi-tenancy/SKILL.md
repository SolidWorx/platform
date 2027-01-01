---
name: solidworx-multi-tenancy
description: Adds and fixes multi-tenancy in a Symfony app on SolidWorx Platform - enabling platform.multi_tenancy, tenant-aware Doctrine entities (TenantAwareInterface, tenant_id, the automatic filter), adding users to a tenant, the workspace switcher and /tenant/select, onboarding and workspace limits (TENANT_CREATE), #[WithoutTenant] pages, custom domains, commands, Messenger workers and cross-tenant reports (TenantManager::runAs), and moving an app's own "current company" or account scoping onto the platform. Use it whenever someone says tenant, multi-tenant, workspace, organisation, team or company scoping, "each customer only sees their own data", data leaking between accounts, rows vanishing after enabling tenancy, a redirect loop to /tenant/select, or a tenant_id that stays null. Do not use it to install the platform (solidworx-install) or for login, 2FA and access_control rules (solidworx-security).
license: MIT
compatibility: solidworx/platform 0.5+, PHP 8.4+, Symfony 8.1+, Doctrine ORM.
---

# Multi-tenancy on SolidWorx Platform

The platform ships the whole tenancy layer. An app switches it on in `platform.yaml` and marks which
entities belong to a tenant; the platform does the rest:

- `Tenant` (table `platform_tenant`) is the workspace. `UserTenant` (`platform_user_tenant`) says which
  users belong to which tenant. Membership is the only thing that grants access to a tenant.
- On every request a resolver chain (custom domain, then session, then an optional route parameter)
  picks the tenant and puts its id in `TenantContext`. The membership check runs before it is applied.
- A Doctrine SQL filter adds `tenant_id = <current>` to every DQL / QueryBuilder query on a
  tenant-aware entity. A `prePersist` listener fills `tenant_id` on new rows. An `onFlush` guard throws
  `CrossTenantOperationException` if a write targets a different tenant.
- A scope guard makes sure a signed-in user always has a tenant: one membership is entered
  automatically, several go to `/tenant/select`, none go to `/tenant/onboarding`.

So the app's job is small: enable it, add `TenantAwareInterface` to the right entities, migrate the
data, and mark the pages that must work outside a tenant. Hand-written `WHERE company_id = :current`
clauses, a home-made "current company" service or a custom Doctrine filter duplicate the platform and
fight it. Prefer the platform's pieces.

## 1. Inspect first

- `composer show solidworx/platform`. No platform, or `src/Kernel.php` does not extend
  `SolidWorx\Platform\PlatformBundle\Kernel`: install it first (the `solidworx-install` skill).
- `platform.yaml` (or `.yml` / `.php`, only one exists) at the project root: is
  `platform.multi_tenancy.enabled` already true? Which `models` are set?
- Does the app already scope data by something tenant-like? Look for an entity named `Company`,
  `Organisation`, `Account`, `Team` or `Workspace` that other entities point to with a `ManyToOne`,
  a session key such as `company_id`, a service like `CompanySelector` / `CurrentAccount`, or a custom
  `SQLFilter`. If so, the job is a migration: read
  [references/migrating-existing-tenancy.md](references/migrating-existing-tenancy.md) before
  changing anything, and keep reading this file for the pieces it points back to.
- `config/packages/doctrine.yaml` for `second_level_cache` (see "Caveats") and
  `config/packages/messenger.yaml` for buses (see section 7).
- The database state: `bin/console doctrine:migrations:status` and whether tables that will become
  tenant-aware already hold rows. Existing rows need a tenant before the filter is turned on, or they
  vanish (section 3).

## 2. Turn it on

```yaml
# platform.yaml
platform:
    multi_tenancy:
        enabled: true
```

Everything else has a working default. The keys worth knowing:

| Key | Default | Change it when |
|---|---|---|
| `require_tenant` | `true` | Rarely. With `false`, a signed-in user can browse with no tenant in scope, and then queries are **not filtered at all**. |
| `validate_user_access` | `true` | Never in a real app. It is the membership check. |
| `default_route` | `null` (`/`) | You want users to land somewhere specific after picking or creating a workspace. |
| `onboarding.enabled` | `true` | Users must not create workspaces themselves (invite-only, provisioned by staff). |
| `onboarding.form_type` | platform form | The creation page needs a different form (section 6). |
| `models.tenant` / `models.user_tenant` | platform entities | You need extra columns on the tenant or the membership (section 8). |
| `resolvers.domain` / `session` / `route` | `true` / `true` / `false` | Turn `route` on to also read the tenant from a route parameter (`route_param`, default `tenant`). For URLs like `/{tenant}/invoices` prefer `route_prefix`. |
| `route_prefix` | `null` | The tenant must be in every URL, so two tabs can be in two workspaces (section 6). |
| `write_guard.check_user_access` | `true` | Rarely. It rejects writes when the signed-in user is not a member of the row's tenant. |
| `write_guard.check_deletes` / `check_relations` | `false` | Turn both on in a new app: also refuse to delete another tenant's row, or to save a relation to one (a forged id in a form). |
| `write_guard.require_tenant` | `false` | Turn on in a new app: a save outside any tenant fails instead of creating a row nobody can see. |

Then create the tables and check the mapping:

```bash
bin/console doctrine:migrations:diff        # adds platform_tenant, platform_user_tenant
bin/console doctrine:migrations:migrate -n
bin/console doctrine:schema:validate
```

What the user gets with no further code: `/tenant/select` (route `solidworx_platform_tenant_select`),
`/tenant/onboarding` (`solidworx_platform_tenant_onboarding`) and a workspace switcher in the navbar.
To place the switcher elsewhere, use `<twig:Platform:Tenant:Switcher />`; it hides itself when there is
nothing to show.

Existing users have no membership yet. With `require_tenant: true` they are sent to onboarding at their
next request, which creates a workspace and the membership. If the app must not ask them, create the
tenants and memberships in a migration or a command (section 5) before deploying.

## 3. Make entities tenant-aware

Add the interface and the trait to every entity that belongs to one tenant: invoices, clients,
projects, settings rows. Leave out the user, the tenant itself, and global reference data
(currencies, countries, plans).

```php
use Doctrine\ORM\Mapping as ORM;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantAwareInterface;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantAwareTrait;

#[ORM\Entity]
class Invoice implements TenantAwareInterface
{
    use TenantAwareTrait; // nullable ManyToOne to the tenant (`tenant_id`), getTenant() / setTenant(), getTenantId()
}
```

Rules that keep it working:

- **Do not set `tenantId` by hand** in normal request code. It is filled on persist from the tenant in
  scope. Setting it to another tenant's id makes the write guard throw.
- **Do not add a `ManyToOne` to the tenant** on each entity. `tenant_id` is a plain ULID column so the
  filter and the guard can work on any entity; a relation duplicates it.
- **Unique columns.** `#[ORM\Column(unique: true)]` on a tenant-aware entity throws a `LogicException`
  at metadata load, because it would be unique across *all* tenants. Use a class-level constraint
  instead; the platform prepends `tenant_id` to it, so it becomes unique per tenant:

  ```php
  #[ORM\Entity]
  #[ORM\UniqueConstraint(columns: ['number'])]   // becomes (tenant_id, number)
  class Invoice implements TenantAwareInterface
  ```

  Only when a value really must be unique across every tenant, keep `unique: true` and add
  `options: ['forceUnique' => true]` to that column.
- **Indexes.** `tenant_id` is put first in every index and unique constraint on the entity, and gets its
  own index. Do not add one yourself.
- **Existing rows.** The filter compares `tenant_id = <current>`, so a row with `tenant_id` NULL is
  invisible to every tenant. Generate the migration that adds the column, then fill it in the same
  migration before anyone logs in. For an app that had one customer per database, give every row the
  id of a single new tenant. For an app that already had companies or accounts, map each row through
  its old owner column (see the migration reference).

After the change: `doctrine:migrations:diff`, read the generated SQL (it should only add `tenant_id`
columns and indexes), add the backfill, migrate, `doctrine:schema:validate`.

## 4. Use the current tenant in app code

The context holds an id. Load the entity through the platform's repository when you need its fields:

```php
use SolidWorx\Platform\PlatformBundle\Repository\TenantRepository;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantContext;

public function __construct(
    private readonly TenantContext $tenantContext,
    private readonly TenantRepository $tenants,
) {}

$tenantId = $this->tenantContext->getTenantId();          // ?Ulid
$tenant = $tenantId !== null ? $this->tenants->find($tenantId) : null;
```

`TenantRepository` already targets the class in `models.tenant`, so it returns your own entity when you
replaced it. Repositories of tenant-aware entities need no tenant condition: `findAll()`, `findBy()`
and QueryBuilder queries are already scoped. Remove any `andWhere('x.company = :current')` the app
had.

To change tenant in code, use `TenantManager` (`switchTo($tenantOrId)`, `clear()`), not
`TenantContext::setTenant()`: the manager runs the membership check and respects a custom-domain lock.

## 5. Members, roles and invitations

A user is in a tenant when an active `UserTenant` row links them, and that is all `TENANT_ACCESS`
checks. Each row has a `role` and an optional `deactivated_at`; a deactivated member fails
`TENANT_ACCESS` and cannot enter. Do not guard pages with your own "is this user in this company"
query: the request is already refused before the controller runs.

```php
use SolidWorx\Platform\PlatformBundle\Security\Voter\TenantVoter;

if (! $this->isGranted(TenantVoter::TENANT_ACCESS, $tenant)) {
    throw $this->createNotFoundException(); // not a 403: that would tell them the tenant exists
}
```

`UserTenantRepository` answers the common questions: `hasAccess($user, $tenantOrId)`,
`findRole($user, $tenantOrId)`, `findTenantsForUser($user)` (id + name pairs, for menus),
`countTenantsForUser($user)`, `findByTenant($tenant)`.

**Roles** are the ordered list `platform.multi_tenancy.roles`, highest first, default
`[owner, admin, member]`. The list must start with the built-in `owner`; the other names are yours
(`[owner, editor, viewer]`) and the order is what counts. Check one with the voter, where `TENANT_ROLE_ADMIN` means admin or above:

```php
#[IsGranted('TENANT_ROLE_ADMIN')]                      // the tenant in scope
$this->denyAccessUnlessGranted('TENANT_ROLE_OWNER', $tenant);
```

```twig
{% if is_tenant_role('admin') %} … {% endif %}
```

For "may this person invite / manage members / hand ownership on?" ask a permission, not a rank:
`TenantPermission::INVITE`, `MEMBERS_MANAGE`, `MEMBERS_VIEW`, `OWNERSHIP_TRANSFER` (`TENANT_INVITE` …,
also in Twig `is_granted()`). `TenantPermissionVoter` maps them onto the role order. To keep roles per
tenant, alias `TenantRoleProviderInterface` to your own service; to decide permissions differently, add a
voter. Do not compare role ranks yourself.

Do not add a `role` column to your own membership entity for this any more: extend the platform's
`UserTenant` and it is there.

**Members and invitations come with the platform.** `/tenant/members` is a ready page, and
`<twig:Platform:Tenant:Members />` puts the same list on a page of yours: change role, deactivate,
reactivate, remove, make owner, leave, and for admins and above invite, resend and revoke. Do not
build these. Add a column or a row action with a `MembersTableEvent` listener, react with
`InvitationSentEvent`, `InvitationExpiredEvent`, `InvitationAcceptedEvent`, `MemberRoleChangedEvent`,
`MemberDeactivatedEvent` and `MemberRemovedEvent`. From your own code (an API, a console command) go through `MemberManager`
(`changeRole`, `deactivate`, `remove`, `leave`, `transferOwnership`) and `InvitationManager`
(`invite`, `resend`, `revoke`): they keep the rules (the last owner stays, admins cannot touch owners)
and check the acting user's role in that tenant. Do not write `UserTenant` rows by hand to add a person
who should be invited.

Seats: inviting, sending an expired invitation again and reactivating a member all ask
`FeatureGate::canUse('members', …)` first. For a paid plan, give the plan a
`members` quantity feature (see the SaaS skill).

When you add the migration for the new columns, include the data step so existing workspaces have an
owner:

```php
$this->addSql(UserTenantRoleBackfill::sql($this->connection));   // SolidWorx\Platform\PlatformBundle\Doctrine\Migration
```

Put it after the `ALTER TABLE` statements. If the migration changes the `Schema` object instead, put it
in a second migration: Doctrine runs `addSql()` before the `$schema` changes, when `role` does not exist.

To add someone from a seed or a test, persist `new UserTenant($user, $tenant, 'member')` (the third
argument is the role).

## 6. Pages outside a tenant, and creating workspaces

**Pages without a tenant.** Anonymous pages (login, registration, reset password) are left alone. A
signed-in page that must work with no tenant (account settings, billing, a staff console) needs
`#[WithoutTenant]` on the controller class or action, or the scope guard redirects it to
`/tenant/select` and back, in a loop:

```php
use SolidWorx\Platform\PlatformBundle\Attributes\WithoutTenant;

#[WithoutTenant]
final class AccountController extends AbstractController { /* ... */ }
```

JSON and XHR requests without a tenant get a 403 with a JSON body, not a redirect.

**The tenant in the URL.** To let two tabs be in two workspaces, set all of these together (the
container does not build otherwise):

```yaml
platform:
    multi_tenancy:
        route_prefix: '/workspaces/{tenant}'
        default_route: app_workspace        # a route under the prefix
        resolvers: { route: true, session: false, domain: false }
```

Put `/workspaces/{tenant}` in the path of the app's own workspace routes. Do not pass the tenant to
`path()` or `redirectToRoute()` on a workspace page; the router fills it in. Pass it only where no tenant
is in scope. Live Component, autocomplete and platform workspace URLs get the prefix by themselves; do
not re-import their routes under it. Another package's routes need the option:
`$routes->import(...)->options(['tenant_prefix' => true])`. An `access_control` rule for the page without the
prefix also covers the version under it; a firewall pattern does not. A signed-in page without the parameter needs
`#[WithoutTenant]`, or it redirects to `/tenant/select`, also for a user with one workspace.

**Who may create a workspace.** Turn creation off for everyone with `onboarding.enabled: false`. To
limit it (by plan, by count), add a voter for `TenantCreationVoter::TENANT_CREATE`. The platform
decides that attribute unanimously, so a single `false` from your voter wins over the platform's own
`true`, and the switcher, the selection page, the onboarding URL and the scope guard all honour it:

```php
use SolidWorx\Platform\PlatformBundle\Repository\UserTenantRepository;
use SolidWorx\Platform\PlatformBundle\Security\Voter\TenantCreationVoter;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/** @extends Voter<string, mixed> */
final class WorkspaceLimitVoter extends Voter
{
    public function __construct(private readonly UserTenantRepository $memberships) {}

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $attribute === TenantCreationVoter::TENANT_CREATE;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if ($user === null || $this->memberships->countTenantsForUser($user) < 3) {
            return true;
        }
        $vote?->addReason('You can belong to at most 3 workspaces on this plan.');

        return false;
    }
}
```

Do not change the app-wide `access_decision_manager` strategy to make this work; it is already handled
for `TENANT_CREATE`.

**The creation page.** Cheapest first:

1. Extra fields: an `#[AsEventListener]` on `TenantOnboardingFormEvent` that calls
   `$event->getBuilder()->add(...)`. Mapped fields land on your tenant entity (section 8).
2. Seed data for a new workspace (default categories, a sample client): listen to
   `SolidWorx\Platform\PlatformBundle\Tenant\Event\TenantCreatedEvent`. It fires with the new tenant
   already in scope, so tenant-aware entities you persist there belong to it.
3. A different form: set `onboarding.form_type` to a class implementing `FormTypeInterface`.
4. A different submit: decorate `SolidWorx\Platform\PlatformBundle\Tenant\Onboarding\TenantOnboarder`
   with `#[AsDecorator(TenantOnboarder::class)]`, calling the inner service first.

## 7. Console commands, workers and reports

Outside a web request there is no tenant in scope. That has two effects people do not expect:
queries are **unfiltered** (a command sees every tenant's rows), and new rows get `tenant_id` NULL
(invisible to everyone). Scope the work explicitly:

```php
foreach ($this->tenants->findAll() as $tenant) {
    $this->tenantManager->runAs($tenant, function (): void {
        foreach ($this->invoices->findOverdue() as $invoice) {
            // scoped to $tenant; anything persisted here gets its tenant_id
        }
    });
}
```

`runWithoutFilter(fn () => ...)` is the deliberate opposite, for a report across all tenants inside a
request. `TenantFilterAwareTrait::withoutTenantFilter()` does the same inside a repository.

For Messenger (and Scheduler), add the middleware to each bus. A message dispatched in a tenant is then
handled in that tenant:

```yaml
# config/packages/messenger.yaml
framework:
    messenger:
        buses:
            messenger.bus.default:
                middleware:
                    - SolidWorx\Platform\PlatformBundle\Messenger\TenantMiddleware
```

A message dispatched where no tenant is in scope (a scheduled job) can carry its tenant itself:
implement `TenantAwareMessageInterface`, use `TenantAwareMessageTrait`, and call
`setTenantId($tenantId)` before dispatching.

## 8. Extra columns on the tenant or the membership

Extend the mapped base model, then point the config at your class. The platform's default entity
then stops creating its own table.

```php
namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use SolidWorx\Platform\PlatformBundle\Model\Tenant as BaseTenant;

#[ORM\Entity]
#[ORM\Table(name: 'tenant')]
class Tenant extends BaseTenant
{
    #[ORM\Column(nullable: true)]
    private ?string $vatNumber = null;

    public function getVatNumber(): ?string { return $this->vatNumber; }
    public function setVatNumber(?string $vatNumber): void { $this->vatNumber = $vatNumber; }
}
```

```yaml
platform:
    multi_tenancy:
        enabled: true
        models:
            tenant: App\Entity\Tenant
            # user_tenant: App\Entity\Membership   (extends ...\Model\UserTenant, e.g. for extra fields; the role is already there)
```

The base constructor is `__construct(string $name, ?Ulid $createdById = null)`; the membership base is
`__construct(UserInterface $user, TenantInterface $tenant)`. Keep those parameters if you add your own
constructor. Point relations at `TenantInterface` / `UserTenantInterface` rather than the concrete
class; Doctrine resolves them to the configured one. Then migrate and validate (section 2).

## 9. Custom domains

Set `Tenant::setDomain('acme.example.com')` and point the host at the app. A request on that host is
locked to that tenant: switching is refused, the switcher hides, `TENANT_CREATE` is denied, and a user
who is not a member fails at login on that host rather than after it. Provisioning and verifying the
domain (DNS, TLS) is the app's job. There is no header or API-key resolver on purpose; do not add one
that trusts a tenant id from the client.

## 10. Tests

`SolidWorx\Platform\Test\Traits\InteractsWithTenantsTrait` gives `createTenant()`,
`createTenantContext()`, `setCurrentTenant()`, `clearCurrentTenant()` and `runAsTenant()`. A useful
isolation test: create two tenants, persist a row in each with `runAsTenant()`, then assert that each
tenant's repository call returns only its own row.

## Caveats

- **Native SQL and raw DBAL queries are not filtered.** Add the condition yourself, binding the id
  with the ULID type so it matches how Doctrine stored it:

  ```php
  $this->connection->fetchOne(
      'SELECT COALESCE(SUM(total_cents), 0) FROM invoice WHERE paid = 1 AND tenant_id = :tenant',
      ['tenant' => $this->tenantContext->getTenantId()],
      ['tenant' => UlidType::NAME],   // Symfony\Bridge\Doctrine\Types\UlidType
  );
  ```

  With no tenant in scope this matches nothing, which is the safe failure. Rewriting the query as
  DQL also scopes it inside a request, but returns every tenant's rows wherever no tenant is in scope
  (commands, `#[WithoutTenant]` pages). Search the whole app (`grep -rn "fetchOne\|fetchAll\|executeQuery\|createNativeQuery" src/`)
  when you fix one: the same mistake is usually repeated.
- **No tenant in scope means no filter.** Only commands, workers, anonymous and `#[WithoutTenant]`
  pages run that way; never load tenant-aware data on a `#[WithoutTenant]` page without `runAs()`.
- **Second-level cache**: do not cache tenant-aware entities in Doctrine's second-level cache; the
  cache is not keyed by tenant.

## Troubleshooting

| Symptom | Cause and fix |
|---|---|
| Lists are empty after enabling tenancy | Existing rows have `tenant_id` NULL. Backfill them (section 3). |
| New rows have `tenant_id` NULL | Created with no tenant in scope (command, worker, `#[WithoutTenant]` page). Wrap in `runAs()`. |
| `LogicException` "... unique constraint on the ... field but it is a tenant-scoped entity" | Replace `unique: true` with `#[ORM\UniqueConstraint]`, or add `forceUnique` (section 3). |
| `CrossTenantOperationException` on flush | Code set another tenant's id, or edits an entity loaded under another tenant. Load and save inside the same `runAs()`. |
| Redirect loop through `/tenant/select` | The page must work without a tenant: add `#[WithoutTenant]`. |
| 404 "TenantAccessDenied" | The user has no active `UserTenant` row for that tenant, or was deactivated (section 5). |
| `TenantLockedException` | `switchTo()` / `clear()` on a custom-domain request. Use `runAs()` for bounded work. |
| A command shows every tenant's data | Expected with no tenant in scope; loop tenants with `runAs()`. |
| Plan limit voter for `TENANT_CREATE` ignored | The voter's `supports()` does not match the constant, or the service is not autoconfigured. |

## Before you say it is done

1. `platform.multi_tenancy.enabled: true`, and `bin/console doctrine:schema:validate` passes.
2. Every entity that belongs to one customer implements `TenantAwareInterface` with the trait, and no
   leftover `company`/`account` WHERE clauses or custom filters remain.
3. No `unique: true` on a tenant-aware entity without `forceUnique`; per-tenant uniques are
   `#[ORM\UniqueConstraint]`.
4. Existing rows have a `tenant_id` and existing users have a `UserTenant` row (or onboarding is
   meant to create them).
5. Signed-in pages that work without a tenant carry `#[WithoutTenant]`.
6. Commands and scheduled jobs that touch tenant data run inside `runAs()`; Messenger buses have
   `TenantMiddleware`.
7. `bin/console cache:clear` and `bin/console lint:container` pass, and a quick check with two
   tenants shows each sees only its own rows.
