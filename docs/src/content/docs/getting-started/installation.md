---
title: Installation
description: Install SolidWorx Platform into a Symfony application — requirements, Composer and npm packages, the kernel and the bundles.
---

## Requirements

| Requirement | Version |
|-------------|---------|
| PHP | 8.4 or newer |
| Symfony | 8.1 or newer, with the security components on 8.2 |
| Doctrine ORM | 2.15 or 3.x |
| Node.js (frontend assets) | 18 or newer |

## 1. Install the Composer package

```bash
composer require solidworx/platform
```

The package contains four bundles:

| Bundle | Class | Provides |
|--------|-------|----------|
| Platform | `SolidWorx\Platform\PlatformBundle\SolidWorxPlatformBundle` | Authentication, 2FA, profile, multi-tenancy, form and Doctrine types |
| UI | `SolidWorx\Platform\UiBundle\SolidWorxPlatformUiBundle` | Tabler layouts, Twig components, frontend assets |
| SaaS | `SolidWorx\Platform\SaasBundle\SolidWorxPlatformSaasBundle` | Plans, subscriptions, feature limits, payment webhooks |
| Licensing | `SolidWorx\Platform\LicensingBundle\SolidWorxPlatformLicensingBundle` | Add-on licences bound to a subject |

## 2. Extend the platform kernel

The platform kernel reads `platform.yaml`, registers the Platform bundle plus the bundles your
enabled features need (two-factor, password reset, email verification), and imports the login
routes.

```php
// src/Kernel.php
namespace App;

use SolidWorx\Platform\PlatformBundle\Kernel as PlatformKernel;

final class Kernel extends PlatformKernel
{
}
```

## 3. Register the bundles you use

The kernel registers the Platform bundle for you. Add the UI bundle — and the SaaS bundle if you
sell subscriptions — to `config/bundles.php`.

Symfony Flex adds every bundle it finds to `config/bundles.php` when you install the package, and
runs their recipes. Remove the ones you do not use yet, or the app will not boot:

- `SchebTwoFactorBundle`, `SymfonyCastsVerifyEmailBundle` and `SymfonyCastsResetPasswordBundle`:
  the kernel registers these itself when `platform.yaml` turns their feature on.
- `SolidWorxPlatformSaasBundle` and `SolidWorxPlatformLicensingBundle`: each needs config of its own
  (the Licensing bundle fails on a missing `licensing.app_id`).

Delete the recipe files that came with them (`config/packages/scheb_2fa.yaml`,
`config/routes/scheb_2fa.yaml`, `config/packages/reset_password.yaml`) and the recipe's
`config/packages/security.yaml`, which [Quick start](./quick-start.md) replaces.

```php
// config/bundles.php
return [
    // ...
    SolidWorx\Platform\UiBundle\SolidWorxPlatformUiBundle::class => ['all' => true],
    // Only when you sell subscriptions: it needs entities of its own, see the SaaS docs.
    // SolidWorx\Platform\SaasBundle\SolidWorxPlatformSaasBundle::class => ['all' => true],
];
```

## 4. Create `platform.yaml`

Create `platform.yaml` next to `composer.json`. The schema comment gives you autocompletion and
validation in VS Code and PhpStorm:

```yaml
# platform.yaml
# yaml-language-server: $schema=./vendor/solidworx/platform/platform-schema.json
platform:
  name: 'My App'
```

Every option has a default. See the [configuration reference](../configuration/index.md).

## 5. Install the frontend package

The npm package is not on the npm registry: it ships inside the Composer package. Add it to
`package.json` from `vendor/` (Symfony Flex may already have done this), then install:

```json
{
  "devDependencies": {
    "@solidworx/platform": "file:vendor/solidworx/platform/assets"
  }
}
```

```bash
bun install   # or: npm install
```

Then build on the platform's Encore config in `webpack.config.js`:

```js
import Encore from '@solidworx/platform/webpack.config.js';

export default Encore
    .enableStimulusBridge('./assets/controllers.json')
    .getWebpackConfig();
```

In `assets/controllers.json`, set the `@symfony/ux-autocomplete` stylesheets to `false`; the platform has its
own. See [Searchable dropdowns](../form-types/index.md#searchable-dropdowns).

[Frontend assets](../frontend/index.md) covers the entries, Stimulus controllers and theming.

## Next steps

- [Quick start](./quick-start.md) — add a user entity and the login firewall.
