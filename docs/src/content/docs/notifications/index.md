---
title: "Notifications"
description: "A per-user, tenant-aware notification center with a bell, banners and a signed remote feed from SolidWorx."
---

The NotificationBundle gives your app an in-app inbox. Users see a bell in the navbar, can dismiss
any notification (it never comes back), and can browse everything they were ever shown on a
history page.

Two kinds of notification end up in the inbox:

- **App notifications**, raised by your code with `NotificationCenter::send()`.
- **Remote notifications** from SolidWorx (releases, security notices, promotions), pulled every
  4 hours from a **signed** feed. This is the only way to reach self-hosted installs.

A page load never waits on the network: the feed is fetched by a scheduled job and stored locally.

## Enabling

Register the bundle (it requires the Platform bundle, and the UI bundle for the components):

```php
// config/bundles.php
return [
    // ...
    SolidWorx\Platform\NotificationBundle\SolidWorxPlatformNotificationBundle::class => ['all' => true],
];
```

Add a `notification:` section to `platform.yaml`. Like `saas:` and `ui:`, it sits at the root, not
under `platform:`. Registering the bundle turns the in-app inbox on; the remote feed is off until
you enable it. Every key below is shown with its default:

```yaml
# platform.yaml
notification:
    # Hosts a notification body may link to. A leading "*." is accepted, see "Security model".
    allowed_link_hosts: ['solidworx.co', '*.solidworx.co']
    remote:
        enabled: false
        url: null            # feed endpoint, e.g. 'https://notifications.solidworx.co'
        app_id: null         # your app's id, e.g. 'solidinvoice'
        install_id: null     # a stable, anonymous id for this install, e.g. '%env(APP_INSTALL_ID)%'
        app_version: null    # your app's version, sent as the `app_version` fact
        deployment: null     # any value, e.g. '%env(APP_INSTALL_TYPE)%' (read at runtime); empty detects 'docker' or 'bare' via /.dockerenv
        public_keys: null    # kid => base64 Ed25519 public key; null uses the built-in live keys
```

`url`, `app_id`, `install_id` and `app_version` are all required once `remote.enabled` is `true`;
the container fails to build otherwise. The `install_id` is the same anonymous id you give the
Licensing bundle, if you use it; neither bundle owns it.

### Import the routes

The bundle ships a history page and a dismiss endpoint, and the bell links to both on every page. An
app whose `config/routes.yaml` has Symfony's default `resource: routing.controllers` already loads
them. Check with `bin/console debug:router | grep platform_notification`. If that prints nothing,
import them:

```yaml
# config/routes.yaml
solidworx_notification:
    resource: '@SolidWorxPlatformNotificationBundle/Resources/config/routing.php'
```

The routes are:

| Route | Path | Purpose |
|-------|------|---------|
| `platform_notification_history` | `GET /notifications` | Every notification visible to the user, 25 per page, dismissed and expired ones included (expired are marked) |
| `platform_notification_dismiss` | `POST /notifications/{id}/dismiss` | Dismiss one notification; needs the `notification_dismiss` CSRF token |

Both require an authenticated user. The bundle ships no migrations; generate them for the
`platform_notification`, `platform_notification_dismissal` and sync-state tables the way you do
for your own entities.

### Run the scheduler

The sync runs every 4 hours (at minutes derived from the install id, so installs don't all call at once). It is a Symfony Scheduler task named `notification_sync`, so it needs Symfony Messenger
(`composer require symfony/messenger`) and a worker consuming its transport:

```bash
php bin/console messenger:consume scheduler_notification_sync
```

Run that under your process manager (Supervisor, systemd, a Docker service). The task fires every 4
hours, at a minute and hour offset derived from a hash of the `install_id`, so installs do not all
call the feed at the same moment. It registers nothing unless `remote.enabled` is `true` and an `install_id`
is set.

To fetch right now (first setup, debugging, or a cron-based deployment):

```bash
php bin/console platform:notifications:sync
```

It prints `Upserted N, revoked M.`, or a note saying why the sync was skipped (disabled, feed
unreachable, stale).

## Sending app notifications

```php
use SolidWorx\Platform\NotificationBundle\Enum\Level;
use SolidWorx\Platform\NotificationBundle\NotificationCenter;

final readonly class InvoicePaidHandler
{
    public function __construct(private NotificationCenter $notificationCenter)
    {
    }

    public function notify(User $owner, Invoice $invoice): void
    {
        $this->notificationCenter->send(
            recipient: $owner,   // or null for every user of the tenant
            title: 'Invoice #123 was paid',
            body: '[View invoice](/invoices/123)',
            level: Level::Quiet,
            tenant: null,        // Ulid|TenantInterface; defaults to the current tenant
            expiresAt: null,
        );
    }
}
```

The title is plain text (at most 120 characters). The body is Markdown (at most 4096 bytes). Both
limits throw `InvalidArgumentException` when exceeded.

### Which tenant does it belong to?

| Situation | Result |
|-----------|--------|
| `tenant:` passed | Used as given |
| No `tenant:`, a tenant is in scope (`TenantContext`) | The current tenant |
| Multi-tenancy on, none of the above (a background job, a console command) | Throws `MissingTenantException` |
| Multi-tenancy off | `tenant:` is ignored; the notification is not tenant-scoped |

Throwing is deliberate: a job that forgets the tenant must never broadcast to every tenant. Pass
the tenant explicitly from background code.

### Levels

| Level | Display |
|-------|---------|
| `Level::Quiet` | Bell badge and dropdown only |
| `Level::Notice` | Bell, plus a small dismissible card in the bottom corner (newest first, one at a time) |
| `Level::Urgent` | Bell, plus a slim banner at the top of every page until dismissed |

### Expiry

`expiresAt` is optional. An expired notification leaves the bell, card and banner but stays on the
history page, marked as expired.

### Who sees what

A notification is visible to a user when its tenant is the current one (or it has none, as with
install-wide remote notifications) and it is addressed to everyone or to that user. Dismissal is
per user. New users only see notifications that **arrived after they joined** in the bell, card
and banner (the join time is read from the user's ULID, and arrival is when the row was stored
locally, not its `published_at`); the history page has no such cut-off. A campaign published before
your install existed but received on its first sync is therefore shown to that install's users.

## Facts and targeting

Remote notifications are targeted **on the server** from anonymous facts your install reports with
each sync. The bundle always sends `platform_version`, `php_version` (major.minor),
`deployment` and, when configured, `app_version`, plus `app_id` and `install_id`.

Add your own with a provider. Install facts describe the whole install; tenant facts are sent once
per tenant (up to 500 tenants per request; more tenants mean more requests in the same run).
Providers are tagged automatically.

`installed_at` is a convention, not something the bundle sends itself: if your app knows when it was
installed, report it as a Unix timestamp string. On the first sync the server uses it to decide what
a brand new install should receive.

```php
use SolidWorx\Platform\NotificationBundle\Fact\InstallFactProviderInterface;
use SolidWorx\Platform\NotificationBundle\Fact\TenantFactProviderInterface;
use SolidWorx\Platform\PlatformBundle\Model\TenantInterface;

final readonly class EditionFact implements InstallFactProviderInterface
{
    public function provide(): array
    {
        return ['edition' => 'community'];
    }
}

// Lets the server send a fresh install what was published since it was installed.
final readonly class InstalledAtFact implements InstallFactProviderInterface
{
    public function provide(): array
    {
        // Unix timestamp as a string, e.g. "1764000000"
        return ['installed_at' => (string) $this->settings->installedAt()->getTimestamp()];
    }
}

final readonly class CountryFact implements TenantFactProviderInterface
{
    public function provide(TenantInterface $tenant): array
    {
        // ISO 3166-1 alpha-2 from the tenant's company settings
        return ['country' => $this->companySettings->countryOf($tenant)];
    }
}
```

### Privacy rule

**Facts must never contain personal data**: no names, emails, company names, user counts or free
text. The bundle enforces a hard boundary on top of that:

- Keys must match `^[a-z][a-z0-9_]{0,31}$`.
- Values must match `^[A-Za-z0-9._-]{1,32}$`.

Any pair that does not match is dropped and a warning is logged naming **only the key**, never the
value. Free text, and so accidental PII, cannot leave the install.

## Remote filters

A filter can veto remote notifications locally, at sync time. Rejected notifications are not
stored. Tenant ids that are not tenants of this install are dropped automatically. The
[release notice](#release-notice) also goes through filters, with `kind` set to `release`.

```php
use SolidWorx\Platform\NotificationBundle\Remote\RemoteNotification;
use SolidWorx\Platform\NotificationBundle\Remote\RemoteNotificationFilterInterface;

// Hide "a new version is out" notices when upgrades are managed for the user.
final readonly class HideManagedUpgrades implements RemoteNotificationFilterInterface
{
    public function __construct(private bool $upgradesManaged)
    {
    }

    public function accepts(RemoteNotification $notification): bool
    {
        return ! ($this->upgradesManaged && $notification->kind === 'release');
    }
}
```

`kind` is a free tag set by the server (`security`, `promotion`, `news`, others). `release` is
reserved for the release notice.

A notification a filter rejects is not offered again later: the feed only sends changes, so
loosening a filter does not bring back what it already rejected.

### Release notice

Releases are not feed entries. The feed reports the newest version in `latest_version` (and
optionally `latest_version_url`, a link to the release notes). When it is newer than your configured
`remote.app_version` (compared with `version_compare`), the bundle keeps **one** install-wide notice
for it, titled "Version 3.4.0 is available". A later version updates that same notice and shows it
again to users who dismissed the previous one. Once you upgrade to that version (or past it), the
notice is removed. The link is rendered like any remote body, so its host must be in
`allowed_link_hosts`. The id `release:latest` is reserved for this notice: feed entries and
revocations with that id are ignored.

## Security model

Remote content is untrusted network input. Several independent layers protect the install.

**Signed feed.** The response is a token `v1.<kid>.<payload>.<signature>` signed with Ed25519 (the
same format as Licensing tokens, but with the notification service's **own key pair**). The
payload must name this install's `app_id` and `install_id`, or it is rejected.

:::caution
The built-in `PublicKeys::LIVE` list holds the SolidWorx notification service's public key, so
`remote.public_keys` only needs setting for staging and tests: give it your own
`kid => base64 public key` map, which replaces the built-in keys.
:::

**Replay protection.** The oldest `iat` of the last accepted sync is stored and sent back as
`since`; a response that is not newer is ignored. To force a full re-sync, delete the row in
`platform_notification_sync_state`; the next run is then a first sync.
A sync is atomic: every request is fetched first and the result is written in one transaction.
Any failure (unreachable, bad signature, bad payload, stale) logs a warning, changes nothing, and
retries on the next run.

**Hardened transport.** 5 second timeout and hard duration cap, no redirects, TLS verification
forced on regardless of the app's HTTP client defaults, and a **1 MiB** response cap enforced while
streaming.

**Validated entries.** Each entry is checked on its own: title at most 120 characters, body at most
4096 bytes, sane timestamps, valid tenant ULIDs. An entry whose `tenant_ids` is not a list, or lists
no valid ULID at all, is skipped rather than shown install-wide. Unknown `level` or `audience` values skip the
entry, so newer servers stay compatible with older apps. Rendering happens at display time, so
tightening `allowed_link_hosts` applies to notifications already stored.

**Sanitised Markdown.** Bodies are rendered with `markdown_to_html` and then a dedicated
`symfony/html-sanitizer` sanitizer. Only `p`, `br`, `strong`, `em`, `ul`, `ol`, `li`, `code` and
`a[href]` survive. Scripts, styles, iframes, images, raw HTML and event attributes are removed.
Links must be `https` and point at an allowed host, otherwise they lose their `href` (the text
stays). Every link gets `rel="noopener noreferrer"` and `target="_blank"`. Titles are plain text,
always escaped.

**Link hosts.** `allowed_link_hosts` applies to remote bodies. A host entry allows that host **and
all its subdomains**: both `example.com` and `*.example.com` allow `example.com` and
`blog.example.com`, but not `evilexample.com`. (The `*.` is accepted for readability and stripped.)
App notifications may additionally link to the app's own host (read from the
`router.request_context.host` / `base_url` parameters, when defined) and to relative paths such as
`/invoices/123`.

### Dismiss redirect and trusted hosts

Without JavaScript, dismissing is a form post followed by a redirect back to the page the user came
from. The endpoint only redirects to the `Referer` when it is a relative path or has the same
scheme and host as the request, otherwise it goes to the history page. "Same host" is decided from
the request's host, so **configure Symfony's `trusted_hosts`**; without it the host header is
attacker-controlled. With JavaScript (an XHR or `Accept: application/json` request) the endpoint
returns `204 No Content` and the Stimulus controller removes the element and updates the badge.

An unknown notification, another tenant's, and another user's all return the same `404`.

## Support ID

The history page footer shows a **Support ID**: the current tenant's ULID, or the `install_id` on
single-tenant installs. Users can give it to support, who can then issue a coupon targeted at that
tenant or install only; it is private because it is delivered through the signed, per-install feed.

## Layout slots

The UI layouts expose three Twig blocks that the bundle fills by including templates from the
`@SolidWorxPlatformNotification` namespace (rendered empty when the bundle is not registered):

| Block | Filled with | Where |
|-------|-------------|-------|
| `navbar_notifications` | Bell with badge and dropdown (signed-in users only) | Top navbar, and the mobile sidebar |
| `page_banners` | The newest undismissed urgent notification | Top of the page content |
| `page_toasts` | The newest undismissed notice | Bottom corner |

To move or drop one, override the block in your own layout:

```twig
{% extends ui_layout_app %}

{# Remove the toast card #}
{% block page_toasts %}{% endblock %}

{# Or render it yourself #}
{% block page_banners %}{{ include('@SolidWorxPlatformNotification/slots/banner.html.twig') }}{% endblock %}
```

Overriding `navbar_notifications` goes through the same block name. To switch notifications off
entirely, do not register the bundle.

The building blocks are shared UI components, reusable on their own: `Ui:NotificationBell`,
`Ui:NotificationCard`, `Ui:NotificationBanner`, `Ui:NotificationItem` and `Ui:DismissButton`. They
take props only. Twig functions available to your own templates: `notifications(level, limit)`,
`notification_count()`, `notification_body(notification)` (always render bodies through this one)
and `notification_support_id()`.

## Remote feed API

The feed server is a separate service. This is the contract the bundle speaks.

### Request

`POST {url}/v1/feed` with a JSON body. `tenants` is omitted on single-tenant installs. `since` is
the oldest `iat` of the last accepted sync, omitted on the first sync.

```json
{
  "app_id": "solidinvoice",
  "install_id": "…",
  "since": 1764900000,
  "facts": { "app_version": "3.1.2", "deployment": "docker", "installed_at": "1764000000" },
  "tenants": [
    { "tenant_id": "01JD…", "facts": { "country": "ZA" } },
    { "tenant_id": "01JE…", "facts": { "country": "DE" } }
  ]
}
```

At most 500 tenants are sent per request. Every request of one sync sends the same `since`.

### Response

`200` with the body being a signed token `v1.<kid>.<payload>.<signature>` (at most 1 MiB). The
signature is Ed25519 over `v1.<kid>.<payload>`. The payload:

```json
{
  "app": "solidinvoice",
  "ins": "<install_id>",
  "iat": 1765000000,
  "notifications": [
    {
      "id": "n_01J…",
      "level": "notice",
      "audience": "all",
      "tenant_ids": null,
      "kind": "news",
      "title": "Recurring invoices got smarter",
      "body": "Read [the post](https://solidworx.co/blog/recurring).",
      "published_at": 1764900000,
      "expires_at": null
    }
  ],
  "revoked": ["n_01H…"],
  "latest_version": "3.4.0",
  "latest_version_url": "https://solidworx.co/releases/3.4.0"
}
```

- The feed is a **delta**. With `since`, the server returns only notifications created or edited
  at or after (`>=`) it, and ids revoked at or after it. The server must take `iat` no later than
  the moment it reads its data, so nothing changed in between is missed. Overlap is harmless;
  upserts are idempotent. Without `since` (first sync) the server decides what a new install
  gets: typically what was published after its `installed_at` fact, plus active campaigns flagged
  for new installs.
- `tenant_ids` is a list of tenant ULIDs the entry is for; absent, `null` or `[]` means install-wide.
  The bundle stores one row per listed tenant of this install and drops ids it does not know. A
  notification for many tenants is therefore sent once, not once per tenant.
- **Narrowing an audience needs a new id.** The bundle never prunes rows, so changing an entry from
  install-wide to `tenant_ids`, or removing tenants from `tenant_ids`, leaves the old copies
  visible. Revoke the id and re-issue under a new one; the server should enforce this.
- `latest_version` (at most 32 characters of `[0-9A-Za-z.+-]`) and `latest_version_url` (`https`)
  drive the [release notice](#release-notice). Invalid values are ignored; an absent
  `latest_version` leaves the notice as it is, so the server should always send it. Versions must
  be comparable with PHP's `version_compare`. All responses of one sync should carry the same
  value; the first valid one is used.
- `app` and `ins` must equal the request's `app_id` and `install_id`, and `iat` (an integer) must
  be newer than the last accepted response.
- `level` is `quiet`, `notice` or `urgent`; `audience` is currently always `all`. Unknown values
  skip that entry.
- `kind` is a free tag (at most 64 characters) for local filters.
- Notifications are upserted by `id` (per tenant). Ones missing from a response are left alone, so
  history stays; only ids in `revoked` are deleted (every tenant copy), along with their
  dismissals.
- The server owns targeting: fact matching, version ranges and per-install allow-lists.
