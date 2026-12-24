---
name: solidworx-install
description: Installs SolidWorx Platform (solidworx/platform) into a Symfony application and gets a styled login working - Composer package, platform kernel, bundles.php, platform.yaml, a User entity, security.php built by LoginExtension, the Webpack Encore frontend from vendor, the database schema and a first enabled user. Works on a fresh Symfony skeleton or an existing app, where it moves an existing User entity, security.yaml and asset setup over without losing the app's own firewalls and routes. Use it whenever someone wants to add, set up, install, bootstrap or start a project with SolidWorx Platform, solidworx/platform, the platform kernel or platform.yaml, or asks why a new platform app will not boot, log in or render its UI. Do not use it for an app that already runs on the platform and wants one more feature (2FA, multi-tenancy, SaaS subscriptions); follow that feature's docs instead.
license: MIT
compatibility: solidworx/platform 0.5+, PHP 8.4+, Symfony 8.1+, Doctrine ORM, Composer; Node.js 18+ with bun, npm or yarn for the frontend.
---

# Install SolidWorx Platform

Take a Symfony application from "no platform" to "a user can sign in and sees the Tabler UI". The
platform builds much of the app's wiring for it (the kernel, the security config, the login routes,
the Encore config), so most of this job is removing what the Symfony recipes generated and pointing
the app at the platform's versions instead. Leftover recipe files are the most common reason a new
platform app will not boot.

The work is five steps:

1. Inspect the application.
2. Agree the plan with the user.
3. Install and wire the backend.
4. Wire the frontend.
5. Create the schema and a user, then verify.

## 1. Inspect the application

Read before you change anything. Find out:

- **Already installed?** `composer show solidworx/platform`. If it is there and `src/Kernel.php` extends
  `SolidWorx\Platform\PlatformBundle\Kernel`, the platform is installed: ask what the user wants to add
  instead of reinstalling.
- **Versions.** PHP (`php -v`) must be 8.4+, and `symfony/framework-bundle` must be 8.1+. If either is
  lower, stop and tell the user; upgrading Symfony is a separate job.
- **Kernel.** Does `src/Kernel.php` hold code of its own (custom `configureContainer`, `configureRoutes`,
  `getCacheDir`)? That code stays; only the parent class changes.
- **Users.** Is there a `User` entity already (maker-bundle, FOSUserBundle, hand-written)? Is there data
  in its table? Which fields does it have that the platform's `User` model does not (see step 3)?
- **Security.** Is there a `config/packages/security.yaml`? Note every firewall other than `dev` and
  `main` (an `api` firewall, for example), the `access_control` rules and the `role_hierarchy`: they
  must survive the move.
- **Frontend.** Webpack Encore (`webpack.config.js`) or AssetMapper (`importmap.php`)? The platform UI
  is built with Encore. An AssetMapper app needs Encore added for the platform's entry; it can keep
  AssetMapper for its own files only if the user wants both, so ask.
- **Database.** Is DoctrineMigrationsBundle installed (`migrations/` directory)? That decides between a
  migration and `doctrine:schema:update`.

## 2. Agree the plan

For a fresh skeleton, say in two lines what you will do and carry on.

For an existing app, show the user a short plan before you edit, and wait for a yes. List:

- the files you will replace (`security.yaml`, `webpack.config.js`) and what from them carries over,
- how the existing `User` entity changes, and any column the change renames or drops,
- whether existing users can still sign in afterwards (password hashes carry over when the column
  stays `password`; users with `enabled = false` cannot sign in).

## 3. Install and wire the backend

### Composer

```bash
composer require solidworx/platform
```

Symfony Flex runs recipes for the platform and its dependencies: it adds every platform bundle and
several third-party ones to `config/bundles.php`, writes their config files, and adds
`@solidworx/platform` to `package.json`. Most of that has to be undone below.

### Kernel

`src/Kernel.php` extends the platform kernel. It reads `platform.yaml`, registers the Platform bundle
plus the bundles the enabled features need, and imports the login routes.

```php
<?php

declare(strict_types=1);

namespace App;

use SolidWorx\Platform\PlatformBundle\Kernel as PlatformKernel;

final class Kernel extends PlatformKernel
{
}
```

Keep any methods the old kernel had. The platform kernel already uses `MicroKernelTrait`; remove a
`use MicroKernelTrait;` line from the app's kernel. If the app overrides `configureRoutes()`, call
`parent::configureRoutes($routes)` in it, or the login routes disappear.

### bundles.php

Add the UI bundle:

```php
SolidWorx\Platform\UiBundle\SolidWorxPlatformUiBundle::class => ['all' => true],
```

Remove these lines if Flex added them. The kernel registers the first four itself when
`platform.yaml` turns their feature on (`datagrid.enabled` for the data grid), and the last two
refuse to boot without config of their own (the Licensing bundle fails on a missing
`licensing.app_id`):

- `Scheb\TwoFactorBundle\SchebTwoFactorBundle`
- `SymfonyCasts\Bundle\VerifyEmail\SymfonyCastsVerifyEmailBundle`
- `SymfonyCasts\Bundle\ResetPassword\SymfonyCastsResetPasswordBundle`
- `Pentiminax\UX\DataTables\PentiminaxDataTablesBundle`
- `SolidWorx\Platform\SaasBundle\SolidWorxPlatformSaasBundle` (add it back only when the app sells
  subscriptions, following the SaaS docs)
- `SolidWorx\Platform\LicensingBundle\SolidWorxPlatformLicensingBundle` (add it back only when the
  app sells add-ons, following the licensing docs)

`SolidWorxPlatformBundle` may stay; the kernel skips a bundle that is already registered.

Delete the recipe files for the bundles you removed: `config/packages/scheb_2fa.yaml`,
`config/routes/scheb_2fa.yaml` (it adds `/2fa` routes with no controller behind them),
`config/packages/reset_password.yaml` and `config/routes/data_tables.yaml` (the kernel imports the
data grid's Ajax and preferences routes itself when the grid is on).

### platform.yaml

Create `platform.yaml` next to `composer.json`. Only one `platform.*` file may exist.

```yaml
# yaml-language-server: $schema=./vendor/solidworx/platform/platform-schema.json
platform:
  name: 'My App'          # the app's real name; it appears in titles and emails
  models:
    user: App\Entity\User
```

Every other option has a default. Do not turn on two-factor, password reset or multi-tenancy unless
the user asked for them; each one has its own setup. Put a `saas:` or `ui:` section at the root, next
to `platform:`, never inside it.

### User entity

The entity extends the platform's user model and **must** use the platform's `UserRepository`: the
`platform_user` security provider loads users through it, and without it login fails with a Doctrine
provider error.

```php
<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use SolidWorx\Platform\PlatformBundle\Model\User as PlatformUser;
use SolidWorx\Platform\PlatformBundle\Repository\UserRepository;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: 'users')]
class User extends PlatformUser
{
}
```

The model already maps `id` (ULID), `email`, `password`, `roles`, `enabled`, `verified`, `firstName`,
`lastName`, `mobile`, `lastLogin` and `googleId`, and implements `UserInterface`,
`PasswordAuthenticatedUserInterface` and the two-factor contract.

For an **existing** User entity: make it extend `PlatformUser`, delete the properties and methods the
model already provides, and keep the app's extra fields and relations. Keep the existing table name
in `#[ORM\Table]` so the data stays put. If the app had its own user repository with custom queries,
make it extend `UserRepository` instead of deleting it.

An existing integer `id` cannot become the platform's ULID without a data migration that gives every
user a new id and cannot be undone. Ask the user before writing it, and never run it against a
database with real data without their go-ahead. Read
[references/existing-users.md](references/existing-users.md) before you write it: ids bound the wrong
way sign users in and then drop them on the next request, and users left disabled cannot sign in.

### Security

Delete `config/packages/security.yaml` (keep `config/routes/security.yaml`: it provides the logout
route) and create `config/packages/security.php`. The platform builds
the whole security config: the `main` form-login firewall, the `platform_user` provider, password
hashing, remember-me, login throttling, and the 2FA wiring when `platform.yaml` enables it. The login
page and its route ship with the platform; do not write a login controller or template.

```php
<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use SolidWorx\Platform\PlatformBundle\DependencyInjection\Extension\LoginExtension;

return App::config(LoginExtension::defaultFormLoginConfig());
```

Every page now needs a login. The platform opens its own pages (`/login`, the profiler) itself; pass
`access_control` rules only for the app's public pages and for pages that need a role.

Carry the app's own rules over:

- `access_control`, `role_hierarchy`, `providers` and `password_hashers`: pass them in the array.
  The platform's own access rules stay first and its login-required catch-all stays last. Every page
  that was reachable signed out before the move needs a `PUBLIC_ACCESS` rule.
- **Other firewalls** (`api`, a public area): pass them under `firewalls` with all their existing
  settings. The platform places them before `main`, whose `^/` pattern matches every path. A firewall
  that loaded users by a property (`entity: { property: email }`) can use the `platform_user` provider
  instead.

- The old `dev` firewall is not needed; the platform keeps the profiler public, and the web server
  serves the built assets.

## 4. Wire the frontend

The platform's npm package is **not on the npm registry**. It ships inside the Composer package, and
the app installs it from `vendor/`. Add it to `package.json` (Flex may already have done this):

```json
{
  "devDependencies": {
    "@solidworx/platform": "file:vendor/solidworx/platform/assets"
  }
}
```

Then build on the platform's Encore config. It already provides the `_platform_ui` entry (Tabler, the
Stimulus app, the platform controllers), Sass, TypeScript and jQuery, writes to `public/static/`, and
runs ESLint when the app has an ESLint config.

```js
// webpack.config.js
import Encore from '@solidworx/platform/webpack.config.js';

export default Encore
    .enableStimulusBridge('./assets/controllers.json')
    .getWebpackConfig();
```

- Set `"type": "module"` in `package.json`; the config is an ES module.
- Point Encore's Twig helpers at the platform's output path in
  `config/packages/webpack_encore.yaml`:

  ```yaml
  webpack_encore:
      output_path: '%kernel.project_dir%/public/static'

  framework:
      assets:
          json_manifest_path: '%kernel.project_dir%/public/static/manifest.json'
  ```

  The Encore recipe already set both keys to `public/build`; change them, do not add a second copy.

- The platform starts the Stimulus application. Remove the skeleton's own `assets/app.js`,
  `assets/stimulus_bootstrap.js` (or `assets/bootstrap.js`) and its demo controllers if the app has not
  changed them; a second Stimulus app breaks the platform's controllers. If the app has real code
  there, keep it as its own entry with `.addEntry('app', './assets/app.js')` and remove only the
  Stimulus start-up from it, including the `import './stimulus_bootstrap.js'` line the StimulusBundle
  recipe adds to an existing `app.js`.
- The skeleton's `templates/base.html.twig` loads the `app` entry with `encore_entry_link_tags('app')`.
  Platform pages extend `ui_layout_app` and do not use it. If you removed the `app` entry, remove those
  calls, or the template if nothing else extends it.
- Keep `assets/controllers.json` and an `assets/controllers/` directory, even if empty.
- `controllers.json` needs `@symfony/ux-autocomplete` → `autocomplete` with `"enabled": true`, which makes
  every dropdown searchable. Flex adds it. Set all three `tom-select/dist/css/*` keys under its
  `autoimport` to `false`: the platform ships Tabler's styles, and the default ones clash.

The package declares `typescript` (5.9; ts-loader cannot run on 6 or 7) and
`@symfony/stimulus-bridge` as peer dependencies, which bun and npm install by themselves. Yarn 1 and
pnpm with `auto-install-peers=false` do not: add both as dev dependencies there.

Install and build with the package manager the project already uses (look for `bun.lock`,
`package-lock.json`, `yarn.lock`):

```bash
bun install && bun run build      # or: npm install && npm run build
```

## 5. Schema, first user, verify

Create the tables. With DoctrineMigrationsBundle, generate a migration and show it to the user; do not
run it against a database that holds real data without asking. Otherwise:

```bash
php bin/console doctrine:schema:update --force
```

New users are created **disabled** and unverified, and a disabled user cannot sign in. The platform
has no create-user command, so add one to the app when it has no way to create users yet: a console
command that creates a `User` with `setEnabled(true)`, `setVerified(true)`, `setRoles(['ROLE_USER'])`
and a password from `UserPasswordHasherInterface::hashPassword()`. Take the email and password as
arguments; never hard-code real credentials.

Write the app's own pages on the platform layout and register menu items with `#[MenuBuilder]`:

```twig
{% extends ui_layout_app %}

{% block page_title %}Dashboard{% endblock %}

{% block content %}
    <twig:Ui:Card title="It works">...</twig:Ui:Card>
{% endblock %}
```

```php
use Knp\Menu\ItemInterface;
use SolidWorx\Platform\PlatformBundle\Attributes\Menu\MenuBuilder;
use SolidWorx\Platform\PlatformBundle\Menu\Options;

final class SidebarMenu
{
    #[MenuBuilder(name: 'sidebar')]
    public function sidebar(ItemInterface $menu): void
    {
        $menu->addChild('Dashboard', Options::create()->route('app_home')->icon('home')->build());
    }
}
```

The login always sends the user to `/` afterwards, so the app needs a page there: without one a
successful login ends on a 404. Add the page and menu above only when the app has nothing at `/`; an
existing app keeps its own.

## Checks before finishing

Run these and fix what fails before you say the install is done:

- `php bin/console cache:clear` boots without errors.
- `php bin/console debug:router` lists the login and logout routes.
- `php bin/console doctrine:schema:validate` reports the mapping as valid and the database in sync.
- `php bin/console doctrine:mapping:describe 'App\Entity\User'` shows the platform's `UserRepository`
  as the custom repository class. Schema validation does not catch a missing one; only a login would.
- `php bin/console lint:container` passes.
- The asset build finishes and `public/static/entrypoints.json` exists.
- No `config/packages/security.yaml`, `scheb_2fa.yaml`, `reset_password.yaml` or second `platform.*`
  file is left behind.
- With the server running, `/login` returns 200 and the page loads `static/_platform_ui` assets.
- Sign in as a real user and land on `/`. To do it with curl, send an `Origin` header with the app's
  own URL: the login form's CSRF check is stateless and rejects a post without one.

Then tell the user how to see it working: start the server (`symfony serve` or
`php -S localhost:8000 -t public`), create a user with the command, open `/login` and sign in. List
anything you could not run yourself, such as a migration you left for them to review.
