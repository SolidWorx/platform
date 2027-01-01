---
title: "Multi-Tenancy"
description: "Opt-in multi-tenancy that scopes every query, write and login to the tenant in scope."
---

The PlatformBundle ships an opt-in multi-tenancy layer that scopes data per tenant. It is a
**security feature**: when enabled, every query against a tenant-aware entity is automatically
filtered to the tenant in scope, writes cannot cross tenant boundaries, and an authenticated user
cannot enter a tenant they are not a member of.

Multi-tenancy is **disabled by default**. When disabled, all tenancy services are removed from the
container and no tenant tables are mapped.

## Enabling

```yaml
# platform.yaml
platform:
    multi_tenancy:
        enabled: true
        session_key: _tenant_id          # session key holding the selected tenant id
        route_param: tenant              # route parameter for the route resolver
        validate_user_access: true       # deny entering a tenant the user is not a member of
        require_tenant: true             # always keep a tenant in scope for an authenticated user
        default_route: null              # where to land after selecting a tenant; null => "/"
        route_prefix: null               # keep the tenant in the URL only, e.g. "/workspaces/{tenant}"
        roles: [owner, admin, member]    # roles of a membership, highest first
        invitations:
            lifetime: 604800             # seconds an invitation link works (7 days)
        onboarding:
            enabled: true                # let users create workspaces
            form_type: SolidWorx\Platform\PlatformBundle\Form\Type\Tenant\TenantOnboardingType
        models:
            # The tenant + membership entities. Defaults are the platform's own entities;
            # override with your own to add fields (see "Customizing the tenant entity").
            tenant: SolidWorx\Platform\PlatformBundle\Entity\Tenant
            user_tenant: SolidWorx\Platform\PlatformBundle\Entity\UserTenant
        tenant_column:
            name: tenant_id              # join column of tenant-aware entities
            nullable: true               # false: inserts with no tenant in scope fail
        resolvers:
            domain: true                 # resolve by custom request host (highest priority)
            session: true                # resolve from the session (post-login default)
            route: false                 # resolve from a route parameter
        write_guard:
            check_user_access: true      # also verify the user is a member on write
            check_deletes: false         # also refuse to delete an entity of another tenant
            check_relations: false       # also refuse a relation to an entity of another tenant
            require_tenant: false        # refuse to save an entity without a tenant when none is in scope
```

Enabling multi-tenancy maps two entities by default — `Tenant` (`platform_tenant`) and `UserTenant`
(`platform_user_tenant`) — and registers the `tenant` Doctrine filter (disabled until a tenant is in
scope). Generate/refresh your schema afterwards (e.g. a Doctrine migration).

A membership has a **role** and can be **deactivated**, and people join a workspace through email
**invitations**. See [Members, roles and invitations](./members.md).

## Customizing the tenant entity

The shipped entities work out of the box. To add your own fields, extend the mapped base model and
register your class — mirroring how `platform.models.user` works:

```php
namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use SolidWorx\Platform\PlatformBundle\Model\Tenant as BaseTenant;

#[ORM\Entity]
#[ORM\Table(name: 'tenant')]
class Tenant extends BaseTenant
{
    #[ORM\Column(type: 'string', nullable: true)]
    private ?string $plan = null;

    // ... your accessors
}
```

```yaml
platform:
    multi_tenancy:
        models:
            tenant: App\Entity\Tenant
```

Your class must implement `TenantInterface` (the base model already does). The platform wires the
interface to your class with Doctrine `resolve_target_entities`, and the now-superseded default
entity is automatically demoted to a mapped superclass so it does not create a second table. The
membership entity (`UserTenant` / `UserTenantInterface`) is customizable the same way via
`models.user_tenant`.

### Keeping an existing schema

An app that already has its own tenant table (a `company` table, say) can keep it, its column names
and its membership table. Name the table with `#[ORM\Table]`, and rename the base model's columns
with Doctrine overrides:

```php
#[ORM\Entity]
#[ORM\Table(name: 'company')]
#[ORM\AttributeOverrides([
    new ORM\AttributeOverride(name: 'domain', column: new ORM\Column(name: 'custom_domain', length: 253, unique: true, nullable: true)),
    new ORM\AttributeOverride(name: 'createdAt', column: new ORM\Column(name: 'created', type: 'datetime_immutable')),
])]
class Company extends BaseTenant
{
}

#[ORM\Entity]
#[ORM\Table(name: 'user_company')]
#[ORM\AssociationOverrides([
    new ORM\AssociationOverride(name: 'tenant', joinColumns: [new ORM\JoinColumn(name: 'company_id', nullable: false, onDelete: 'CASCADE')]),
])]
class Membership extends BaseUserTenant
{
}
```

Doctrine rejects two fields on one column, so an override onto a column the class already maps
(`created` from a timestamp trait, for example) means dropping that field and using the base
model's instead. Set `tenant_column` (below) to keep the existing column on tenant-aware entities.

## Making an entity tenant-aware

Implement `TenantAwareInterface` and use `TenantAwareTrait`:

```php
use Doctrine\ORM\Mapping as ORM;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantAwareInterface;
use SolidWorx\Platform\PlatformBundle\Tenant\TenantAwareTrait;

#[ORM\Entity]
class Invoice implements TenantAwareInterface
{
    use TenantAwareTrait; // adds the `tenant` relation and its `tenant_id` column
}
```

The trait adds a `ManyToOne` to `TenantInterface`, which resolves to your tenant class, so
`getTenant()` returns your own entity. `getTenantId()` reads the id without loading the tenant. On
insert, the relation is filled automatically from the tenant in scope; you never set it by hand.
Deleting a tenant deletes its rows (`ON DELETE CASCADE`).

The join column is `tenant_id` and nullable. To keep an existing column, or to make inserts with
no tenant in scope fail instead of creating rows no tenant can see, set it for every entity at once:

```yaml
platform:
    multi_tenancy:
        tenant_column:
            name: company_id
            nullable: false
```

An entity that needs a different column overrides the association itself with
`#[ORM\AssociationOverride(name: 'tenant', ...)]`; the setting then leaves it alone.

### Indexing

A standalone index on the tenant column is added automatically to every tenant-aware entity, and
the tenant column is forced to be the **leading column** of any composite index or unique
constraint it appears in (optimal for tenant-scoped lookups). Design composite indexes knowing
tenant comes first — e.g. an index on `['status', 'tenant_id']` is automatically reordered to lead
with `tenant_id`. Reordering is safe: column order is a read optimisation and does not change
uniqueness semantics.

Note that unique constraints become **per-tenant** automatically (the constraint is over the column
set including `tenant_id`), which is usually what you want.

### Users

With a tenant in scope, the filter also limits the user entity to the members of that tenant, so a
user list never shows another tenant's users. A user who is removed from the tenant they are
signed in to can no longer be loaded, and is signed out on their next request. To list every user
(a staff console), use `runWithoutFilter()` or a `#[WithoutTenant]` page.

## How a tenant is established

On each main request, the `TenantRequestListener` walks a priority-ordered chain of resolvers and
the first non-null result wins:

| Resolver | Priority | Source |
|----------|----------|--------|
| `DomainTenantResolver` | highest | the request host, matched against `Tenant::$domain` (locks the tenant — see [Custom domains](#custom-domains)) |
| `SessionTenantResolver` | medium | the session key (`_tenant_id` by default) |
| `RouteTenantResolver` | lowest | a route parameter (`tenant` by default), disabled by default |

There is intentionally **no header/API-key resolver** — letting a caller assert any tenant via a
request header would be a privilege-escalation vector.

### Custom resolvers

Implement `TenantResolverInterface` and tag the service with `platform.tenant_resolver`, giving it a
priority:

```php
use SolidWorx\Platform\PlatformBundle\Tenant\Resolver\TenantResolverInterface;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag('platform.tenant_resolver', ['priority' => 25])]
final class MyResolver implements TenantResolverInterface
{
    public function resolve(\Symfony\Component\HttpFoundation\Request $request): ?\Symfony\Component\Uid\Ulid
    {
        // ...
    }
}
```

## Access validation on switch

Whenever a tenant is applied, the `TenantAccessValidationListener` (a high-priority listener on
`TenantSwitchedEvent`) verifies — when an authenticated user is present — that the user is a member
of the tenant (`UserTenant` row). If not, it throws `TenantAccessDeniedException` **before** the tenant
is committed to the context or the filter is enabled. In HTTP that is a 404, the same as for a tenant
that does not exist, so nobody can find out which tenants there are.

This is the single, uniform membership check for every resolver, so resolvers never re-validate. It
is skipped when there is no authenticated user (anonymous request on a custom domain, console
command, message worker), where the domain or system is the trust anchor. Disable it with
`validate_user_access: false`.

## Switching tenants in code

Use the `TenantManager` facade rather than touching the context and filter directly:

```php
use SolidWorx\Platform\PlatformBundle\Tenant\TenantManager;

public function __construct(private readonly TenantManager $tenantManager) {}

$this->tenantManager->switchTo($tenant);   // apply a tenant (validated)
$this->tenantManager->clear();             // leave all tenants
```

### Cross-tenant operations

For deliberate cross-tenant work (reporting, batch jobs), bypass the filter or iterate per tenant:

```php
// Run a query across all tenants, restoring the filter afterwards.
$all = $this->tenantManager->runWithoutFilter(fn () => $repository->findAll());

// Per-tenant iteration (e.g. an invoicing-reminder command).
foreach ($tenants as $tenant) {
    $this->tenantManager->runAs($tenant, function () use ($repository): void {
        foreach ($repository->findDueReminders() as $reminder) {
            // ... scoped to $tenant
        }
    });
}
```

Inside a repository, `TenantFilterAwareTrait::withoutTenantFilter()` provides the same bypass.

## Always having a tenant in scope

Resolvers establish a tenant when they can. The **scope guard** deals with the case where they
cannot: with `require_tenant: true` (the default), an authenticated user who reaches a page without
a tenant in scope is taken somewhere they can get one.

`TenantScopeGuardListener` runs on `kernel.controller` — late enough that the controller is known,
so the opt-out attribute can be read off it — and asks `TenantScopeResolver` what to do:

| The user belongs to | What happens |
|---|---|
| exactly one tenant | it is entered automatically and stored in the session; the request continues |
| more than one | redirected to `/tenant/select` |
| no tenant, allowed to create one | redirected to `/tenant/onboarding` |
| no tenant, not allowed to create one | 403, rendering the "no workspace" page |

Auto-selection runs on *every* request that lacks a tenant, not only at login, so a session that
loses its tenant repairs itself on the next request. It goes through `TenantManager`, so the
membership check still applies — it is a convenience, never a way around validation.

The guard never redirects a non-navigational request. An XHR or a request negotiating JSON gets a
403 with a machine-readable body instead, because a 302 to an HTML page tells a `fetch()` caller
nothing.

Where the user was headed is remembered (GET requests only, as a path) and replayed once they have
a tenant; failing that they land on `default_route`, then `/`.

### Pages that work without a tenant

Anonymous requests are ignored outright, which covers login, 2FA, password reset and registration
without naming any of them. Everything else that must work outside a tenant — account settings,
billing, an admin console — carries `#[WithoutTenant]`:

```php
use SolidWorx\Platform\PlatformBundle\Attributes\WithoutTenant;

#[WithoutTenant]                       // the whole controller
final class BillingController
{
    #[WithoutTenant]                   // or a single action
    public function invoices(): Response { /* ... */ }
}
```

Forgetting it on such a page produces a redirect loop — loud and immediate rather than silent.

Symfony's profiler, debug toolbar and error previews always work without a tenant.

## The tenant in the URL

By default the session remembers the tenant, so a browser is in one tenant at a time: switching in
one tab switches all of them. Set `route_prefix` to keep the tenant in the URL and nowhere else. Two
tabs can then be in two workspaces, and a link always opens the workspace it was copied from.

```yaml
platform:
    multi_tenancy:
        enabled: true
        route_prefix: '/workspaces/{tenant}'
        default_route: app_workspace     # a page under the prefix
        resolvers:
            route: true
            session: false
            domain: false
```

The three resolver settings and `default_route` are required, and checked when the container is built.
To call the parameter something else, set `route_param` as well.

**Your own routes** have the parameter in their path:

```php
#[Route('/workspaces/{tenant}/invoices', name: 'app_invoices')]
```

You do not pass it when you link to them. The router fills in the tenant in scope, so
`path('app_invoices')` is enough on a page of a workspace, and a link generated inside
`TenantManager::runAs()` points into that tenant. Pass it on a page without a tenant, such as a list of
workspaces: `path('app_invoices', {tenant: workspace.id})`.

**Routes that are not yours** are served twice: as they were, and under the prefix. On a page of a
workspace, links and requests use the second one. This covers the endpoints of Live Components and UX
Autocomplete, and the platform's pages for members, invitations, the trash, notifications and add-ons.
Give any other route the `tenant_prefix` option to include it, for example when you import the routes
of a package:

```php
$routes->import('@AcmeReportsBundle/config/routes.php')->options(['tenant_prefix' => true]);
```

Your `access_control` rules cover both versions. A rule for `^/add-ons` also applies to
`/workspaces/{tenant}/add-ons`, and a rule for the longer address still counts: a user has to pass both.
Only the roles of a rule work this way, not `requires_channel`. Firewalls do not: a firewall with the pattern
`^/reports` does not match the version under the prefix.

**A URL without a tenant** never gets one. A signed-in user is redirected to `/tenant/select`, which
passes a user with one workspace straight on to `default_route`. A request that is not a page
navigation gets the 403 described above. A tenant id that cannot be one is a 404.

The profile pages are about the user, not a tenant, so they stay outside the prefix. Put
`#[WithoutTenant(onlyWithRoutePrefix: true)]` on a page of your own like that if it also has to work in
applications that keep the tenant in the session; otherwise `#[WithoutTenant]` is enough.

## The tenant-selection page

A ready-made page lets an authenticated user pick a tenant. It is served at `/tenant/select`
(route `solidworx_platform_tenant_select`): a GET lists the user's tenants, a POST stores the choice
in the session (picked up by the `SessionTenantResolver`). Access is guarded by the `TENANT_ACCESS`
voter, and the page is forbidden outright while the tenant is locked to a custom domain. It also
links to workspace creation when the user is allowed to create one.

## The workspace switcher

The switcher is the workspace menu in the navigation bar: it names the workspace you are in, lists
the others you can move to, and offers "Create new workspace" when creation is allowed. It is
already rendered next to the user menu (block `workspace_switcher` in `_user_menu.html.twig`, placed
by `_navbar.html.twig` and, on small screens, by `_sidebar.html.twig`) — override that block with an
empty one to keep it out of the navigation.

Drop it anywhere else with no surrounding condition; it decides for itself whether it has anything
to show:

```twig
<twig:Platform:Tenant:Switcher />
```

It renders nothing when the user belongs to no workspace, or when the tenant is domain-locked. A
single workspace still renders — naming the one you are in is the point, even when there is nothing
to switch to. The "Create new workspace" entry appears when `TENANT_CREATE` is granted.

## Creating a workspace

`/tenant/onboarding` creates a workspace — the first one a user has, and every one after that. The
scope guard sends a user with no workspace there; a user who already has one arrives from the
switcher or the selection page, gets a cancel link back to the application, and keeps the navigation
bar (the page uses the `condensed` layout).

### Deciding who may create one

`TENANT_CREATE` is the permission, and `TenantCreationVoter` answers it. Everything that offers
creation asks the same question — the switcher and the selection page with `is_granted`, the
onboarding controller with `#[IsGranted]`, `TenantScopeResolver` with `isGrantedForUser()` — so a
refusal cannot be routed around by going straight to the URL:

```twig
{% if is_granted('TENANT_CREATE') %}
    <a href="{{ path('solidworx_platform_tenant_onboarding') }}">{{ 'Create new workspace'|trans }}</a>
{% endif %}
```

The platform's voter refuses for the two reasons it knows about: `onboarding.enabled` is false
(invite-only products, where tenants are provisioned out of band), or the tenant is fixed by a custom
domain. It gives a reason with the refusal, and Symfony puts that in the 403 — so `#[IsGranted]`
needs no message of its own.

Application limits go in your own voter for the same attribute:

```php
use SolidWorx\Platform\PlatformBundle\Security\Voter\TenantCreationVoter;

final class WorkspaceLimitVoter extends Voter
{
    protected function supports(string $attribute, mixed $subject): bool
    {
        return $attribute === TenantCreationVoter::TENANT_CREATE;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        if ($this->subscriptions->planOf($token->getUser())->isFree()) {
            $vote?->addReason('Upgrade to create more than one workspace.');

            return false;
        }

        return true;
    }
}
```

That works because of the section below. It would not under Symfony's default strategy.

### Why `TENANT_CREATE` is decided unanimously

The voter above only works because of how the platform decides this permission. Symfony's default
`affirmative` strategy returns on the first voter that grants, so the platform's own voter would
outvote your limit and a plan cap would silently do nothing.

`TENANT_CREATE` is therefore decided **unanimously**, where any refusal wins, while every other
permission in your application keeps the strategy you configured. That is a general platform
feature, not a tenancy one: see
[Per-Attribute Access Decision Strategies](../security/access-decision.md) for how it is wired, how
to use it for your own attributes, and its limits.

### Customising the page

The page is customisable at three levels, cheapest first.

**Add fields** by listening to `TenantOnboardingFormEvent`. Because the form is bound to your
configured tenant class, mapped fields land on your entity directly:

```php
use SolidWorx\Platform\PlatformBundle\Form\Event\TenantOnboardingFormEvent;

#[AsEventListener]
final class AddIndustryField
{
    public function __invoke(TenantOnboardingFormEvent $event): void
    {
        $event->getBuilder()->add('industry', ChoiceType::class, ['choices' => [/* ... */]]);
    }
}
```

**Replace the form** with `onboarding.form_type` when the shape of the page has to change (a
multi-step wizard, a different layout). The class must implement `FormTypeInterface`; this is
validated when the configuration is compiled.

**Change what happens on submit** by decorating or replacing the `TenantOnboarder` service. The
default persists the tenant, records the creator, creates the `UserTenant` membership (as owner), enters the
tenant and dispatches `TenantCreatedEvent`:

```php
#[AsDecorator(TenantOnboarder::class)]
final readonly class SeedingOnboarder implements TenantOnboarder
{
    public function __construct(private TenantOnboarder $inner) {}

    public function onboard(TenantInterface $tenant, UserInterface $user): void
    {
        $this->inner->onboard($tenant, $user);
        // ... seed default roles, sample data, a trial
    }
}
```

For seeding alone, listening to `TenantCreatedEvent` is simpler — it fires with the new tenant
already in scope, so anything tenant-aware you create is attributed to it automatically.

## Custom domains

A request arriving on a host matching `Tenant::$domain` belongs to that tenant, full stop.
`DomainTenantResolver` is a `LockingTenantResolverInterface`, so winning the chain also engages
`TenantLock` for the request:

- `TenantManager::switchTo()` and `clear()` throw `TenantLockedException`.
- `/tenant/select` returns 403.
- The switcher renders nothing, and `TENANT_CREATE` is refused.

`runAs()` and `runWithoutFilter()` are deliberately **exempt**. They are bounded, self-restoring
scopes for deliberate cross-tenant work, and a report or batch job must still run on a request that
happened to arrive via a custom domain. The lock exists to stop a *user* changing workspace, which
is what `switchTo()` and `clear()` express. Code that reaches past `TenantManager` to
`TenantContext` can still switch under a lock — one more reason to prefer the manager.

Membership is also checked at **login time** on a custom domain. `TenantDomainLoginListener` runs
inside the firewall on `CheckPassportEvent`, after credentials are verified, and fails
authentication for a user who is not a member of the domain's tenant. They stay on the login form
with an explanation and no session is created — as opposed to authenticating successfully and
meeting a 403 on the next request. It is active when `resolvers.domain` and `validate_user_access`
are both enabled.

Provisioning a domain (setting and verifying `Tenant::$domain`) is out of scope for the platform;
populate the column however suits your infrastructure.

## The write guard

The `TenantWriteGuardListener` (on `onFlush`) rejects any insert or update of a tenant-aware entity
whose tenant differs from the one in scope, throwing `CrossTenantOperationException`. It stands down
when no tenant is in scope (deliberate cross-tenant batch). With
`write_guard.check_user_access: true`, it additionally verifies the current user is a member of the
tenant being written to.

Three more checks are off by default. Turn them on in a new application:

```yaml
platform:
    multi_tenancy:
        write_guard:
            check_deletes: true
            check_relations: true
            require_tenant: true
```

- `check_deletes` also refuses to delete an entity of another tenant, including a soft delete.
- `check_relations` also refuses to save an entity that points to a tenant-aware entity of another
  tenant, for example because a form was sent with the id of someone else's record. It covers the owning
  side of every to-one and to-many relation that changed. An entity that is not loaded is looked up with one
  query for each class, however many relations there are. The inverse side needs no check of its own:
  Doctrine saves a relation from the owning side only.
- `require_tenant` refuses to save a tenant-aware entity that has no tenant while none is in scope, such as
  in a command that forgot `TenantManager::runAs()`. Without it the row is saved with no tenant, and nobody
  sees it again.

The guard sees what goes through the entity manager. A DQL `UPDATE` or `DELETE`, and native SQL, do not.

## The tenant voters

Two permissions, both ordinary Symfony voters:

```php
use SolidWorx\Platform\PlatformBundle\Security\Voter\TenantCreationVoter;
use SolidWorx\Platform\PlatformBundle\Security\Voter\TenantVoter;

// May the user work in this tenant? Membership decides.
if (! $this->isGranted(TenantVoter::TENANT_ACCESS, $tenant)) {
    throw $this->createNotFoundException(); // not a 403: that would tell them the tenant exists
}

// May the user create a workspace at all? See "Deciding who may create one" above.
$this->denyAccessUnlessGranted(TenantCreationVoter::TENANT_CREATE);
```

## Messenger integration

When `symfony/messenger` is installed, register the `TenantMiddleware` on your bus to propagate the
tenant across the message bus:

```yaml
framework:
    messenger:
        buses:
            messenger.bus.default:
                middleware:
                    - SolidWorx\Platform\PlatformBundle\Messenger\TenantMiddleware
```

On dispatch the current tenant is recorded on a `TenantStamp`; on handling in a worker it is restored
for the duration of the handler and cleared afterwards — so messages (including Scheduler-dispatched
ones) are always processed in their originating tenant. A message may also carry the tenant in its
own payload by implementing `TenantAwareMessageInterface` (use `TenantAwareMessageTrait`).

## Testing

`SolidWorx\Platform\Test\Traits\InteractsWithTenantsTrait` provides helpers (`createTenantContext()`,
`createTenant()`, `setCurrentTenant()`, `runAsTenant()`) for driving the tenant in scope from tests.

## Encrypted columns

Tenant-aware entities can use `#[Encrypted]` columns, encrypted with one data key per tenant. Such
columns are only readable inside a tenant context (`runAs($tenant)` or a request with a tenant in
scope). `runWithoutFilter()` and cross-tenant reads throw, and there is no bypass. See
[Encrypted columns](../encryption/index.md).

## Caveats

- **Native / raw DBAL queries are not filtered.** ORM SQL filters only apply to DQL/QueryBuilder.
  Scope native queries manually.
- **Unique constraints become per-tenant** on tenant-aware entities (usually desirable).
- **Second-level cache:** do not put tenant-aware entities in Doctrine's 2nd-level cache without a
  tenant-keyed region, or rows could leak across tenants.
