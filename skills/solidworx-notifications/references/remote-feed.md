# The remote notification feed

Read this when the user wants release notices, security notices or news from a feed server, or when a
sync does not work. App notifications sent with `NotificationCenter::send()` need none of it.

The app pulls a signed feed every 4 hours and stores the result, so a page load never waits for the
network. The feed server decides which notifications an install gets, from anonymous facts sent with
each request. The app needs an `app_id` that the feed server knows; ask the user for it and for the
feed URL rather than inventing them.

## Configure

```yaml
# platform.yaml: at the root, next to `platform:`
notification:
    remote:
        enabled: true
        url: 'https://notifications.example.com'      # the client posts to {url}/v1/feed
        app_id: 'my-app'
        install_id: '%env(APP_INSTALL_ID)%'
        app_version: '1.4.0'
        # deployment: '%env(APP_INSTALL_TYPE)%'       # optional; by default "docker" or "bare" is detected
        # public_keys: { staging-1: '<base64 Ed25519 public key>' }   # only for a staging or own server
```

- `url`, `app_id`, `install_id` and `app_version` are all required once `enabled` is `true`. The container
  does not build without them.
- `install_id` must be **stable and unique per install**, and anonymous: a generated ULID or UUID, not a
  domain, company name or email. If the app uses the Licensing bundle, use the same id.
- **`install_id` and `app_version` are read when the cache is built**, not on each request. Run
  `cache:clear` after changing them. If a Docker image warms its cache during the build, an id that is set
  at that point is baked in and every customer shares it: set the variable and run `cache:clear` when the
  container starts. Only `deployment` is read at runtime.
- `app_version` should come from wherever the app already keeps its version. It also drives the release
  notice below.
- Leave `public_keys` out in production. Setting it replaces the built-in keys. Never disable or work
  around the signature check to make a feed load.

## Run the sync

The schedule runs on Symfony Messenger:

```bash
composer require symfony/messenger
bin/console messenger:consume scheduler_notification_sync
```

Add that worker to the process manager the app already uses (Supervisor, systemd, a Docker service). If
a worker already runs, append `scheduler_notification_sync` to its transports instead of adding a process.
Without workers, run `bin/console platform:notifications:sync` from cron every few hours.

Test with `bin/console platform:notifications:sync`. It prints `Upserted N, revoked M.` or a note that
says why it skipped. It exits with 0 in both cases, so read the output.

## Release notices

When the feed reports a version newer than `app_version`, users get one "Version X is available" notice.
It goes away once the app runs that version. Nothing needs to be written for this.

## Facts

The bundle sends `platform_version`, `php_version`, `deployment` and `app_version`. Add more with a service
that implements one of these interfaces; it is registered automatically:

```php
use SolidWorx\Platform\NotificationBundle\Fact\InstallFactProviderInterface;

final readonly class EditionFact implements InstallFactProviderInterface
{
    public function provide(): array
    {
        return ['edition' => 'community'];
    }
}
```

`TenantFactProviderInterface` is the same with `provide(TenantInterface $tenant): array`, called once per
tenant.

Facts leave the install, so they must never hold personal data: no names, emails, company names or free
text. Values are strings. Keys must match `^[a-z][a-z0-9_]{0,31}$` and values `^[A-Za-z0-9._-]{1,32}$`; other
pairs are dropped with a warning in the log. A country code or plan name is fine. If the user asks to
send something that identifies a person or company, say why it does not belong here.

A fact only has an effect if the feed server targets on it.

## Filters

To refuse some remote notifications locally, implement `RemoteNotificationFilterInterface` (also
registered automatically). A notification is stored only if every filter accepts it:

```php
use SolidWorx\Platform\NotificationBundle\Remote\RemoteNotification;
use SolidWorx\Platform\NotificationBundle\Remote\RemoteNotificationFilterInterface;

final readonly class NoPromotions implements RemoteNotificationFilterInterface
{
    public function accepts(RemoteNotification $notification): bool
    {
        return $notification->kind !== 'promotion';
    }
}
```

`kind` is a tag set by the server (`security`, `promotion`, `news`, ...), and `release` for the release
notice. Do not filter out `security`. Filters run at sync time: a rejected notification is not offered
again, and one that is already stored is not removed.

## When a sync does not work

Every failure is logged as a warning, leaves the stored notifications alone and is retried on the next
run. Look in the log first.

| Symptom | Cause and fix |
|---|---|
| "Remote notifications are disabled." | `remote.enabled` is false, or the cache is old: `cache:clear`. |
| "notification.remote requires url, app_id, ..." on boot | One of the four is missing, or its env variable is empty. |
| Signature or key errors | The server signs with a key the app does not know. For staging, set `public_keys`. |
| The command works, nothing arrives by itself | No worker consumes `scheduler_notification_sync`. |
| `messenger:consume` does not know the transport | `symfony/messenger` is not installed, or the cache is old. |
| Only changes arrive, older ones are missing | Expected: the feed is a delta. To fetch everything again, delete the row in `platform_notification_sync_state` and sync. |
| Links in remote bodies are plain text | Their host is not in `notification.allowed_link_hosts`. Relative links are never allowed in remote bodies. |
