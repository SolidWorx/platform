---
name: solidworx-notifications
description: Adds and fixes the on-screen notification center in a Symfony app on SolidWorx Platform. In-app messages only, never email, SMS, Slack or browser push (that is Symfony Mailer / Notifier). Covers enabling the NotificationBundle, the navbar bell, corner cards, urgent banners, the /notifications history page, sending from app code with NotificationCenter::send() to one user, everyone or a tenant, and the signed remote feed - the notification section of platform.yaml, its scheduler worker, platform:notifications:sync, facts and filters. Use it whenever someone wants a notification bell, an in-app inbox, alerts or announcements inside the app, a maintenance banner or release notices, or asks why the bell is missing, every page fails after a platform update, a notification does not show, a link in one is dead, MissingTenantException is thrown or the feed does not sync. Do not use it for a flash message after a form submit or page layout (solidworx-ui), or for setting up tenants (solidworx-multi-tenancy).
license: MIT
compatibility: solidworx/platform 0.5+, PHP 8.4+, Symfony 8.1+, Doctrine ORM; symfony/messenger for the scheduled remote feed.
---

# In-app notifications on SolidWorx Platform

The NotificationBundle is a complete inbox: storage, a bell in the navbar, a card and a banner for
louder messages, dismissing, and a history page. The app's job is to enable it and call
`NotificationCenter::send()`. Do not build a `Notification` entity, a bell template, a "read" flag or a
dismiss endpoint; they exist, and a second set would show users two inboxes.

Notifications come from two places, and most apps need only the first:

- **App notifications**: sent by the app's own code. Sections 1 to 5.
- **Remote notifications**: releases, security notices and news pulled from a signed feed, mostly
  for self-hosted products. Off by default. Read [references/remote-feed.md](references/remote-feed.md)
  only when the user asks for the feed, release notices, facts or filters.

It only shows messages inside the app. If the user also wants an email, send that separately with
Symfony Mailer or Notifier.

## 1. Inspect first

- `composer show solidworx/platform`, and check that
  `vendor/solidworx/platform/src/Bundle/Notification/` exists. No platform: use `solidworx-install`. A
  platform without that folder is too old: say so and stop, rather than writing a replacement.
- `config/bundles.php`: is `SolidWorxPlatformNotificationBundle` there already? Symfony Flex adds it when
  the platform is installed or updated, so it can be registered while its tables do not exist yet. Is
  `SolidWorxPlatformUiBundle` there? The bell and the pages need it.
- `platform.yaml` (or `.yml` / `.php`) at the project root: a `notification:` section, and
  `platform.multi_tenancy.enabled`. Multi-tenancy changes how you send (section 3).
- Grep `src/` and `templates/` for a home-made notification entity or bell. If there is one, tell the
  user and agree whether to replace it before adding a second.
- Grep `templates/` for `navbar_notifications`, `page_banners` and `page_toasts`: an override of one of
  these blocks replaces the bell, banner or card.

## 2. Turn it on

The bell appears on every page as soon as the bundle is registered, so a missing route or table breaks
every page for signed-in users. Finish all three steps together.

**Register the bundle.**

```php
// config/bundles.php
SolidWorx\Platform\NotificationBundle\SolidWorxPlatformNotificationBundle::class => ['all' => true],
```

**Load the routes.** An app whose `config/routes.yaml` has `resource: routing.controllers` already loads
them; others do not. Check:

```bash
bin/console debug:router | grep platform_notification
```

If that prints nothing, import them:

```yaml
# config/routes/solidworx_notification.yaml
solidworx_notification:
    resource: '@SolidWorxPlatformNotificationBundle/Resources/config/routing.php'
```

There are two: `platform_notification_history` (`GET /notifications`) and `platform_notification_dismiss`
(`POST /notifications/{id}/dismiss`). If the app already has a `/notifications` page, resolve the clash
first.

**Create the tables.** The bundle ships no migration:

```bash
bin/console doctrine:migrations:diff      # platform_notification, _dismissal and _sync_state
bin/console doctrine:migrations:migrate -n
```

Read the generated migration: it should only add the three `platform_notification*` tables. If the app
has no migrations bundle, run `bin/console doctrine:schema:update --dump-sql`, check the SQL the same way,
then run it with `--force`. Tell the user that every other environment needs this step too.

No configuration is required. The bell now appears in the platform's layouts for signed-in users; do
not add it to a template. If the frontend assets were built with an older platform version, rebuild
them, or dismissing reloads the page instead of removing the item in place. The bell and banner use
Tabler icons that are downloaded on first render, so run `bin/console ux:icons:lock` and commit the files
before deploying to a server without internet access.

## 3. Send a notification

Inject `NotificationCenter` where the event happens (a service, a message handler, an event listener):

```php
use SolidWorx\Platform\NotificationBundle\Enum\Level;
use SolidWorx\Platform\NotificationBundle\NotificationCenter;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final readonly class InvoicePaidNotifier
{
    public function __construct(
        private NotificationCenter $notifications,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function notify(Invoice $invoice): void
    {
        $this->notifications->send(
            recipient: $invoice->getOwner(),
            // Shorten the free text, not the whole title, so the invoice number always shows.
            title: mb_substr($invoice->getClientName(), 0, 80) . ' paid invoice ' . $invoice->getNumber(),
            body: '[View invoice](' . $this->urls->generate('app_invoice_show', ['id' => $invoice->getId()]) . ')',
            level: Level::Quiet,
        );
    }
}
```

What the arguments do:

| Argument | Meaning |
|---|---|
| `recipient` | A user, or `null` for everyone (everyone in the tenant when multi-tenancy is on). For a group such as admins, call `send()` once per user. |
| `title` | Plain text, at most 120 characters. Longer throws `InvalidArgumentException`, so shorten user data in it with `mb_substr()`, which counts the way `send()` does. |
| `body` | Markdown, at most 4096 bytes. See section 4 for what survives. Required, but may be `''`. |
| `level` | `Level::Quiet` (default): bell only. `Level::Notice`: also a card in the corner. `Level::Urgent`: also a banner on every page until dismissed. |
| `tenant` | A `Ulid` or tenant entity. Defaults to the tenant in scope. Ignored when multi-tenancy is off. |
| `expiresAt` | `DateTimeImmutable`. After it, the notification leaves the bell, card and banner and stays in the history. Set it on anything tied to a time, such as a maintenance window. Convert it to the app's timezone first (below). |

Choose the lowest level that does the job. Routine events ("invoice paid", "export ready") are `Quiet`;
keep `Urgent` for things every recipient must act on or know about now.

Things about `send()` that cause bugs:

- **It flushes the entity manager**, including the caller's other pending changes. Call it after your own
  work is complete, and never from a Doctrine `prePersist`, `postPersist`, `onFlush` or similar listener:
  that is a flush inside a flush. Dispatch a message or an event and send from there.
- **It does not deduplicate.** Each call adds a row. A job that runs every hour ("your trial ends soon")
  must record that it already notified, or users get one per run. Add a nullable column to the record
  (`overdueNotifiedAt`), skip rows where it is set, and set it just before `send()`: the flush inside
  `send()` saves both together.
- **`expiresAt` is stored without its timezone.** A value with another offset, such as user input
  `2027-01-10T22:00+02:00`, expires at the wrong moment. Convert it:
  `$expiresAt->setTimezone(new \DateTimeZone(date_default_timezone_get()))`.
- **`recipient: null` does not reach people who join later.** New users only see notifications sent after
  their account was created. Tell the user when that matters, as for a long-running banner.

### With multi-tenancy on

A notification belongs to one tenant, and its recipient only sees it while working in that tenant.

- In a normal request, leave `tenant` out; the current one is used.
- In a command, a scheduled job or a worker there may be no tenant in scope, and `send()` then throws
  `MissingTenantException`, so that a forgotten tenant never becomes a broadcast to all customers. Pass
  it explicitly, from the record you are notifying about:
  `send(recipient: $user, title: ..., body: ..., tenant: $invoice->getTenant())`.
- To reach every tenant, loop over them and send once per tenant with `recipient: null`:

  ```php
  // SolidWorx\Platform\PlatformBundle\Repository\TenantRepository $tenants
  foreach ($this->tenants->findAll() as $tenant) {
      $this->notifications->send(null, $title, $body, Level::Urgent, $tenant, $expiresAt);
  }
  ```

Do not catch `MissingTenantException` to silence it, and do not turn the tenant check off.

## 4. Body and links

Bodies are rendered from Markdown and then sanitised. Paragraphs, line breaks, bold, italic, lists,
inline code and links survive. Headings, tables and code blocks lose their formatting but keep their
text. Images, scripts and styles are removed. Links open in a new tab.

A link keeps its `href` only when it is one of:

- a path inside the app: `/invoices/123`. Prefer this. `UrlGeneratorInterface::generate()` returns one by
  default, and it also works from a command or worker;
- an `https` URL on a host in `notification.allowed_link_hosts`;
- an `https` URL on the app's own host, when the `router.request_context.host` or
  `router.request_context.base_url` parameter is set.

Anything else, including every `http://` URL, shows as plain text. To allow another site, list it. The
list replaces the default, so repeat the `solidworx.co` entry if the remote feed is on:

```yaml
# platform.yaml: at the root, next to `platform:`, not inside it
notification:
    allowed_link_hosts: ['solidworx.co', 'docs.example.com']   # each host includes its subdomains
```

## 5. Show notifications elsewhere

The layouts have three blocks: `navbar_notifications` (bell), `page_banners` (urgent) and `page_toasts`
(notice). Override one in the app's own layout to move or remove it:

```twig
{% extends ui_layout_app %}
{% block page_toasts %}{% endblock %}   {# no corner card #}
```

If the app's layout overrides a block for its own content, put the platform's part back with
`{{ include('@SolidWorxPlatformNotification/slots/banner.html.twig') }}` (or `navbar`, `card`), or
`{{ parent() }}`.

For a list on a dashboard, use the Twig functions with the shared component:

```twig
<twig:Ui:Card
    title="{{ 'Latest notifications'|trans }}"
    data-controller="notification"
    data-action="submit->notification#dismiss notification:dismissed@window->notification#forget"
>
    <twig:block name="body">
        {% set latest = notifications(null, 5) %}
        <div class="card-body text-secondary" data-notification-target="empty"{% if latest is not empty %} hidden{% endif %}>{{ 'No new notifications'|trans }}</div>
        <div class="list-group list-group-flush">
            {% for n in latest %}
                <twig:Ui:NotificationItem
                    :title="n.title"
                    :body_html="notification_body(n)"
                    :published_at="n.publishedAt"
                    :level="n.level.value"
                    :dismiss_url="path('platform_notification_dismiss', {id: n.id})"
                    :csrf="csrf_token('notification_dismiss')"
                    data-notification-target="item"
                />
            {% endfor %}
        </div>
    </twig:block>
</twig:Ui:Card>
```

The list goes in the card's `body` block because the default body adds padding around it. The `data-`
attributes keep this list and the bell in step when either one dismisses an item. For a read-only list,
leave out `dismiss_url`, `csrf` and the `data-` attributes.

- `notifications(level, limit)`: the current user's undismissed notifications. `level` is `'quiet'`,
  `'notice'`, `'urgent'` or `null` for all.
- `notification_count()`: how many are undismissed.
- `notification_body(n)`: the sanitised HTML. Always render a body through it; never `n.body|raw`,
  which skips the sanitiser.

Link to the history page with `path('platform_notification_history')`.

## Troubleshooting

| Symptom | Cause and fix |
|---|---|
| `RouteNotFoundException` for `platform_notification_*` | The routes are not loaded (section 2). |
| "no such table" / "table not found" `platform_notification` | The migration was not generated or run (section 2). |
| Every signed-in page fails after a platform update, the login page works | Flex registered the bundle, but its tables or routes are missing. Do the rest of section 2. |
| A page with the bell or banner fails, or shows no icon, on a server without internet access | The icons were not stored: `ux:icons:lock` (section 2). |
| No bell | Not signed in, the UI bundle is missing, the page does not use a platform layout, or a template overrides `navbar_notifications`. |
| `MissingTenantException` | Sent outside a request with multi-tenancy on. Pass `tenant:` (section 3). |
| Sent, but the user does not see it | They are in another tenant, already dismissed it, it expired, or it was sent **before their account was created** (new users do not get old notifications in the bell). `/notifications` shows all but the first case. |
| A link shows as plain text | Not `https`, or the host is not allowed (section 4). |
| Dismissing returns 403 | The CSRF token is missing: a custom template must pass `csrf_token('notification_dismiss')`. |
| Dismissing always lands on `/notifications` | The browser sent no `Referer`, or a proxy hides the real host or scheme: configure `trusted_proxies`. |
| Unrecognized option "notification" under "platform" | Move the section to the root of `platform.yaml`. |
| Remote notifications do not arrive | See [references/remote-feed.md](references/remote-feed.md). |

## Before you say it is done

1. `bin/console debug:router platform_notification_history` finds the route.
2. `bin/console doctrine:schema:validate` passes and the three tables exist.
3. `bin/console cache:clear` and `bin/console lint:container` pass.
4. In a development database, sign in and open a page, trigger the real event once, then check that a row landed in `platform_notification` with the expected
   `recipient_id` and, with multi-tenancy on, a `tenant_id`.
5. Every `send()` outside a web request passes `tenant:` when multi-tenancy is on, and every repeating
   job guards against sending twice.
6. The app has no second bell, notification entity or dismiss endpoint of its own.
