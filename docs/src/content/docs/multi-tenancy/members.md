---
title: "Members, roles and invitations"
description: "A role per workspace membership, email invitations, and a members page where owners and admins change roles, deactivate or remove people."
---

With [multi-tenancy](./index.md) on, every membership has a **role**. Owners and admins can invite
people by email, change roles, deactivate and remove members, and hand ownership on, on a members
page the platform ships. Nothing here needs configuration: the defaults work, and apps change them.

> Read [Multi-Tenancy](./index.md) first. This page covers what sits on top of the membership.

## Roles

```yaml
# platform.yaml
platform:
    multi_tenancy:
        roles: [owner, admin, member]   # highest first; this is the default
```

The list is **ordered, highest first**. The order is the whole model:

- `TENANT_ROLE_<ROLE>` means "this role **or any role above it**": `TENANT_ROLE_ADMIN` is granted to
  admins and owners.
- The **first** role is the built-in `owner` (`TenantRole::OWNER`) and must be called `owner`: the list
  has to start with it. Only an owner can hand out the owner role, and a tenant always keeps at
  least one active owner.
- The **second** role (`admin`) and above manage members and invitations. With a single role, that
  role does both.
- A role is lower case letters, digits and underscores: `billing_admin`. An app can use its own list
  (`[admin, editor, viewer]`): the platform reads the order, not the names.

A role stored on a membership but removed from the list later ranks below every configured role and
grants nothing.

### Checking a role

In PHP, with the voter. The subject is the tenant; leave it out to mean the tenant in scope:

```php
use SolidWorx\Platform\PlatformBundle\Security\Voter\TenantRoleVoter;

$this->denyAccessUnlessGranted('TENANT_ROLE_ADMIN');                 // the tenant in scope
$this->denyAccessUnlessGranted('TENANT_ROLE_OWNER', $tenant);        // a given tenant
$this->denyAccessUnlessGranted(TenantRoleVoter::attributeFor('editor'));
```

```php
#[IsGranted('TENANT_ROLE_ADMIN')]
public function settings(): Response { /* … */ }
```

In Twig:

```twig
{% if is_tenant_role('admin') %}
    <a href="{{ path('app_billing') }}">Billing</a>
{% endif %}
```

`is_tenant_role('admin', tenant)` asks about another tenant. It answers `false` when multi-tenancy is
off, so a shared template needs no guard. A user who is not a member, and a deactivated member, hold
no role.

`TenantRoleProviderInterface` (a service) holds the order for your own code, per tenant:
`isAtLeast($tenant, $role, $minimum)`, `manager($tenant)`, `lowest($tenant)`.

## Permissions and custom roles

Roles answer "what is this person?". The platform asks something else before it lets anyone act: "may
this person invite?". Those questions are **permissions**, constants on `TenantPermission`:

| Permission | Lets someone | Default |
|---|---|---|
| `TENANT_MEMBERS_VIEW` | see the member list | any active member |
| `TENANT_MEMBERS_MANAGE` | change a role, deactivate, reactivate, remove | `admin` and above |
| `TENANT_INVITE` | invite, resend, revoke | `admin` and above |
| `TENANT_OWNERSHIP_TRANSFER` | hand ownership on | `owner` |

Check them like any attribute. The subject is the tenant; leave it out for the tenant in scope:

```php
use SolidWorx\Platform\PlatformBundle\Tenant\Permission\TenantPermission;

$this->denyAccessUnlessGranted(TenantPermission::INVITE);
$this->isGranted(TenantPermission::MEMBERS_MANAGE, $tenant);
```

```twig
{% if is_granted('TENANT_INVITE') %} … {% endif %}
```

`TenantPermissionVoter` answers them from the role ranking above. The controllers, the members
component, `MemberManager` and `InvitationManager` all ask through the security voters, so changing
the answer changes it everywhere. The rules that are not permissions stay in `MemberManager` and
`InvitationManager`: a tenant keeps one active owner, the last owner cannot leave or be demoted, and
only an owner can hand out the owner role or act on an owner.

To keep roles per tenant, in the database for example, replace the role provider. It takes the
tenant in every method, and its list must start with `owner`:

```yaml
# config/services.yaml
services:
    SolidWorx\Platform\PlatformBundle\Tenant\Role\TenantRoleProviderInterface:
        alias: App\Tenant\DatabaseRoleProvider
```

To decide permissions another way (custom roles with their own permissions, groups), add a voter that
supports the `TenantPermission` attributes. Symfony asks every voter; with the default affirmative
strategy one that grants is enough, and with the unanimous strategy every voter must agree, so decide
the strategy to match. Database tables for roles, permissions and groups, several roles per member
and a screen to edit them are not part of the platform yet.

## The schema

`UserTenant` gets two columns. Generate a migration, and run the data step once so existing
workspaces have an owner:

```php
use SolidWorx\Platform\PlatformBundle\Doctrine\Migration\UserTenantRoleBackfill;

public function up(Schema $schema): void
{
    // The ALTER TABLE statements that doctrine:migrations:diff writes for `role` and `deactivated_at`.

    // The first member of each workspace, the one who made it, becomes its owner.
    $this->addSql(UserTenantRoleBackfill::sql($this->connection));
}
```

`doctrine:migrations:diff` writes the two `ALTER TABLE` lines with the right column types for your
database; add the last one by hand, after them.

If you change the `Schema` object instead (`$table->addColumn('role', …)`), put the data step in a
second migration. Doctrine runs `addSql()` statements before the changes made to `$schema`, so in the
same migration it would update a column that does not exist yet.

The data step sets the built-in `owner` role, quoted by the connection.
The statement is plain SQL that runs on PostgreSQL, MySQL, MariaDB and SQLite, and workspaces that
have an owner already are left alone, so running it twice does nothing. Everyone else starts as `member`.

The same migration creates the `platform_tenant_invitation` table. New workspaces get their creator as
owner from then on.

If you use your own membership entity, it extends the platform's `UserTenant` model and gets the
columns with it.

## Owner rules

These hold wherever the change comes from, because they live in `MemberManager`, not in a controller:

| Rule | |
| --- | --- |
| At least one active owner | The last owner cannot be demoted, deactivated, removed, or leave. A `LastOwnerException` says so. |
| Only an owner changes an owner | An admin cannot change, deactivate or remove an owner, or hand out the owner role. |
| Ownership transfer | An owner makes an active member the owner and steps down to admin. Both get a `MemberRoleChangedEvent`. |
| Deactivated owners do not count | A tenant whose only other owner is deactivated still has one owner. |

Call `MemberManager` from your own code (an admin tool, an API) to get the same rules:

```php
$members->changeRole($membership, 'admin', $actor);
$members->deactivate($membership, $actor);
$members->reactivate($membership, $actor);
$members->remove($membership, $actor);
$members->leave($membership);
$members->transferOwnership($targetMembership, $actor);
```

`$actor` is the user acting. The rules check their role **in the tenant of that membership**, so a
manager of one tenant can change nothing in another.

### Deactivating

A deactivated member keeps their row and role but cannot enter the tenant: `TENANT_ACCESS`,
the tenant switch check, the write guard and the workspace list all treat them as not a member.
Reactivating gives everything back.

## Invitations

An invitation is an `Invitation` row: tenant, email, role, who invited, when it expires, and when it
was accepted or revoked. The link carries a token that is signed with the app secret and **stored as a
hash only**, so a copy of the database holds nothing that opens a link. A link works for **7 days**
(`platform.multi_tenancy.invitations.lifetime`, in seconds).

```php
$invitations->invite($tenant, 'new@example.com', 'member', $inviter);   // emails the link
$invitations->resend($invitation, $actor);   // new token, new 7 days; the old link stops working
$invitations->revoke($invitation, $actor);
```

Who can invite: admins and above, and only an owner can invite as an owner.

Accepting, on `/invitation/{token}`, which is public (the platform adds the access rule):

| The person is | What happens |
| --- | --- |
| Signed in as the invited address | A page with a button to join. Joining is a `POST`, so opening the link changes nothing. |
| Signed in as someone else | Told so, with the way to sign out. Being signed in is never enough: the address must match. |
| Signed in with a password, but not with the second factor yet | Sent to the two-factor page first. |
| Signed out, and the address has an account | Sent to sign in, and brought back to the link. |
| Signed out, and it has none | A minimal sign-up (name and password, held to the platform's password rules) that creates the account, joins, and signs in. The account is verified: they read the mail. |

An expired, revoked, used or invalid link says so and does nothing else. A member who was deactivated
cannot use an invitation to come back; reactivate them instead.

The sign-up is the stock one. To run your own (extra fields, a verification step), alias your own
`InvitedUserFactory` (the stock one needs a user class that extends the platform's `User` model).

### Expiry

A link stops working, and its seat is free, the moment its time is up. Nothing has to run for that.
`platform:invitations:expire` does the rest, once per invitation, in every tenant:

- it sets `expiredAt` on the `Invitation`. The row stays, so the invitation can still be sent again,
  which clears it;
- it dispatches an `InvitationExpiredEvent`;
- it emails the person who sent the invitation, with a link to the members page.

With `symfony/messenger` installed the command is scheduled daily, in the `invitation_expiry`
schedule. Run a worker for it:

```bash
php bin/console messenger:consume scheduler_invitation_expiry
```

Without Messenger, run `php bin/console platform:invitations:expire` from cron.

The email is not sent when the inviter's account is gone or can no longer invite in the workspace,
when the person joined or was invited again since, or when the invitation expired more than 7 days
ago, so the first run says nothing about old ones. To replace the email, or turn it off:

```yaml
platform:
    multi_tenancy:
        invitations:
            expired_email:
                enabled: true
                template: 'email/invitation_expired.html.twig'   # invitation, tenant, inviter, membersUrl
```

A worker has no request to take a host from: set `platform.security.base_url` (or
`framework.router.default_uri`), or the link in the email points at `localhost`.

### Events

| Event | When |
| --- | --- |
| `InvitationSentEvent` | An invitation email was sent, new or resent (`isResent()`). |
| `InvitationExpiredEvent` | An invitation nobody accepted was marked as expired; its tenant is in scope. |
| `InvitationAcceptedEvent` | An invitation was accepted; has the membership and `isNewUser()`. |
| `MemberRoleChangedEvent` | A role changed, including both sides of an ownership transfer. |
| `MemberDeactivatedEvent` | A member was deactivated. |
| `MemberRemovedEvent` | A member was removed or left (`hasLeft()`); carries the tenant, user and role, as the row is gone. |

### The email

The email is `@SolidWorxPlatform/Invitation/email.html.twig`, in the same plain style as the password
reset email. Replace it, and the subject, in `platform.yaml`:

```yaml
platform:
    multi_tenancy:
        invitations:
            lifetime: 604800
            firewall: main        # the firewall a new person is signed in on
            email:
                template: 'email/invitation.html.twig'   # invitation, tenant, inviter, role, acceptUrl, expiresAt
                subject: 'app.invitation.subject'        # a translation key; "%tenant%" is the workspace name
```

Links are built on a trusted host, like the password reset link; see
[Authentication & Security](../security/index.md).

### Seats

Before an invitation is created, an expired one is sent again, or a deactivated member is
reactivated, the platform asks the `FeatureGate` whether one more `members` seat fits:

```php
$gate->canUse('members', $activeMembers + $openInvitations);
```

`canUse()` takes the usage so far and says whether one more fits, so the count passed is members who
are active plus invitations still open. When it is refused, a `SeatLimitReachedException` carries a
clear message, and the members page shows it in place of the invite form, ahead of time. The
default gate never refuses. With [Subscriptions](../saas/plan-features.md), give plans a `members` quantity
feature. A deactivated member, and a revoked or expired invitation, frees its seat. An accepted
invitation passes its seat to the new member.

The count and the change happen in one transaction that holds a lock on the tenant, so two requests at
once cannot both take the last seat. Use the same lock when your own code counts members and then adds
one:

```php
$userTenantRepository->withLockOn($tenant, function () use ($user, $tenant): void {
    // count, then persist and flush the new membership
});
```

## The members page

`/tenant/members` (route `solidworx_platform_tenant_members`) shows the whole page. Put the same
thing on a page of your own with the component:

```twig
<twig:Platform:Tenant:Members />
```

It lists members with role and status. Every member can read it. For admins and above it also has:

- a role selector (only roles they may hand out),
- deactivate and reactivate, remove, and make owner (owners only),
- the invite form, and the open invitations with resend and revoke.

A member sees a way to leave. The component renders nothing for someone who is not an active member of
the tenant in scope. It only shows controls: every action is checked again when it is submitted, against
the rules above, in the tenant in scope. A membership or invitation of another tenant is a 404 for
everyone, whatever their role here.

### Adding columns and actions

Listen to `MembersTableEvent`. Columns and actions are Twig templates, rendered once per row with
`membership`, `row` and `manager`:

```php
use SolidWorx\Platform\PlatformBundle\Tenant\Event\MembersTableEvent;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Translation\TranslatableMessage;

#[AsEventListener]
final class LastSeenColumn
{
    public function __invoke(MembersTableEvent $event): void
    {
        $event->addColumn('last_seen', new TranslatableMessage('members.last_seen', domain: 'messages'), 'members/_last_seen.html.twig');
        $event->addAction('members/_export.html.twig');   // an entry in the row's action menu
    }
}
```

An action template renders one `<a class="dropdown-item">` or a `<form>` holding a button of that
class. Check `manager` in a template whose data is for managers only: a column is shown to every
member who can read the list.

To change the page, point `platform.ui.templates.tenant.members` (and `.invitation` for the invitation
page) at a template that extends the platform's.

### Labels for your roles

A role is shown with the translation `members.role.<role>` in the `SolidWorxPlatform` domain, and with
its name (`billing_admin` as "Billing admin") when there is none. Add yours in
`translations/SolidWorxPlatform.<locale>.yaml`:

```yaml
members:
    role:
        editor: Editor
```

## Remembered sessions

A session restored from the remember-me cookie starts without the workspace of the last visit. The
tenant guard now treats it like any signed-in session: a user with one workspace is put in it, and one
with several is sent to the workspace picker. Before, such a request ran with no tenant in scope.
