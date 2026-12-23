> **Note to AI Agents:** This file is your primary source of truth for working on the SolidWorx Platform project. It defines the architectural patterns, coding standards, and workflows you must strictly adhere to.

## 1. Project Overview

**SolidWorx Platform** is a modular, enterprise-grade application platform built on Symfony. It provides the foundational building blocks for SaaS applications, including Authentication, Multi-Factor Authentication (2FA), User Management, Subscription Management (SaaS), and a unified UI system.

### Core Technologies
- **Backend:** PHP 8.4+, Symfony 8.1+
- **Database:** Doctrine ORM
- **Frontend:** JavaScript, SCSS, Webpack Encore
- **UI Framework:** Tabler (based on Bootstrap 5)
- **Interactivity:** Hotwired Stimulus
- **Testing:** PHPUnit 12
- **Quality:** PHPStan (Max), Rector (PHP 8.4), ECS (PSR-12 + Symplify)

## 2. Architecture & Structure

The project is organized as a Monorepo of Symfony Bundles located in `src/Bundle/`.

### Bundle Responsibilities

1.  **PlatformBundle** (`src/Bundle/Platform/`)
    *   **Namespace:** `SolidWorx\Platform\PlatformBundle\`
    *   **Role:** Core infrastructure and shared logic.
    *   **Components:** Authentication, Security, 2FA (Scheb), Menu System, Form Types, Base Models, Core Twig Extensions.
    *   **Key Directories:** `Security/`, `Menu/`, `Model/`, `Controller/`.

2.  **SaasBundle** (`src/Bundle/Saas/`)
    *   **Namespace:** `SolidWorx\Platform\SaasBundle\`
    *   **Role:** Subscription and Billing logic.
    *   **Components:** Plans, Subscriptions, Webhooks (LemonSqueezy), Payment Integrations.
    *   **Key Directories:** `Entity/`, `Subscription/`, `Webhook/`, `Integration/`.

3.  **UiBundle** (`src/Bundle/Ui/`)
    *   **Namespace:** `SolidWorx\Platform\UiBundle\`
    *   **Role:** Visual presentation and frontend assets.
    *   **Components:** Layouts, Templates, UI Components, Frontend Assets.
    *   **Key Directories:** `templates/`, `assets/`, `Twig/`.

### Directory Map
- `src/Bundle/` - Source code for bundles.
- `src/Test/` - Shared test utilities and traits (`SolidWorx\Platform\Test\`).
- `tests/` - Application-level tests (`SolidWorx\Platform\Tests\`).
- `assets/` - Frontend source (JS/SCSS).
- `docs/` - Documentation site (Astro Starlight, deployed to Cloudflare Workers). Pages live in `docs/src/content/docs/`; link between them with relative `.md` paths. A new page must also be added to the `sidebar` in `docs/astro.config.mjs`.
- `skills/` - Published AI agent skills for developers building apps on the platform. Read `skills/CLAUDE.md` before touching them. When you change a config key, public class, attribute, Twig function or route, grep `skills/` and update any skill that teaches it in the same commit.
- `vendor/` - Composer dependencies.

## 3. Coding Standards & Quality

**You must strictly follow these standards. No exceptions.**

### PHP Standards
1.  **Strict Types:** Every PHP file **MUST** start with `declare(strict_types=1);`.
2.  **Header Comment:** Every PHP file **MUST** include the standard file header (see `ecs.php` for the template).
3.  **Modern PHP:** Use PHP 8.4+ features (Constructor Property Promotion, Readonly properties, Enums, Attributes).
4.  **Attributes:** Prefer PHP Attributes over Annotations or YAML/XML configuration (e.g., `#[Route]`, `#[Entity]`, `#[MenuBuilder]`).
5.  **Return Types:** All methods and functions **MUST** have declared return types (use `void` if nothing is returned).
6.  **Type Hinting:** Use strict type hinting for all arguments.

### Quality Tools
-   **ECS (EasyCodingStandard):** Enforces PSR-12 and Symplify rules.
    -   *Command:* `vendor/bin/ecs check --fix`
-   **PHPStan:** Static analysis at **Level Max**. Do not ignore errors; fix them.
    -   *Command:* `vendor/bin/phpstan`
-   **Rector:** Automated refactoring to PHP 8.4 standards.
    -   *Command:* `vendor/bin/rector`

### Testing
-   **Framework:** PHPUnit 12.
-   **Structure:** Tests should mirror the source directory structure in `tests/`.
-   **Requirement:** New features **MUST** include tests.
-   *Command:* `vendor/bin/phpunit`

## 4. Frontend Development

The frontend is decoupled from the backend logic but integrated via Webpack Encore.

-   **Location:** `assets/`
-   **Framework:** Stimulus.js for behavior, Tabler (Bootstrap 5) for styling.
-   **Controllers:** Located in `assets/controllers/`. Use lazy loading.
-   **Styles:** SCSS files in `assets/scss/`.
-   **Build:** Run `bun run build` in the `assets/` directory.

### UI Consistency (STRICT — no exceptions)

**The same thing must look the same everywhere in the app.** A visual pattern belongs to the
application, never to the page that happened to need it first.

1.  **Never write page-scoped or section-scoped styles.** A class like `.profile-section-header`
    or `.billing-status-row` is a bug: it guarantees that the next page rendering the same
    information will diverge. There is no such thing as "just for this page".
2.  **Reach for Tabler/Bootstrap first.** They cover cards, badges, avatars, datagrids,
    list-groups, steps and nav variants. If a class already exists, use it.
3.  **When Tabler does not cover it, build a shared Twig component** in
    `src/Bundle/Ui/templates/components/`, styled once in `assets/scss/`. Components take props;
    they do not take a page name.
4.  **Changing a shared pattern means changing every use of it.** Before you alter a section
    header, an icon tile, a status row or a nav item, grep for every place that renders the same
    information and update them in the same commit. A restyle that lands on one page only is not
    finished.
5.  **Two pieces of markup showing the same kind of information must be the same component.**
    If you find yourself copying markup between templates, that markup is a component you have
    not extracted yet.

This applies to templates, SCSS and Stimulus controllers alike.

### Creating a New Stimulus Controller
1.  Create file in `assets/controllers/my_feature_controller.js` (**must be `.js`, not `.ts`** — controllers are distributed via npm and consumed by 3rd-party apps that do not process TypeScript from `node_modules`).
2.  Extend `Controller` from `@hotwired/stimulus`.
3.  Use native ES2022 private fields (`#field`) instead of TypeScript `private`.
4.  Register is automatic if using Symfony UX, otherwise ensure it's picked up by `assets/controllers.json` or `package.json`.

## Translations (STRICT — no exceptions)

**Every piece of text a user can see goes through Symfony's Translator.** Never put English text in
a template, form, menu, flash message, email, validation message or Stimulus controller.

1.  **One domain: `SolidWorxPlatform`.** In PHP use `SolidWorxPlatformBundle::TRANSLATION_DOMAIN`.
    The strings live in each bundle's `Resources/translations/SolidWorxPlatform.en.yaml`, and
    Symfony merges them. A string more than one bundle uses belongs in PlatformBundle's file.
2.  **Reuse before you add.** Search all the files for the text first: `Save changes`, `Cancel` or
    `Email address` exist once and are shared (`action.*`, `status.*`, `field.*`). The same text
    under two keys fails the tests.
3.  **Dotted keys, not English text:** `profile.security.title`. Parameters are `%name%`.
4.  **Always name the domain.** Twig: `{{ 'action.cancel'|trans({}, 'SolidWorxPlatform') }}`. Do not
    use `trans_default_domain`; component slots do not inherit it. Forms: `new TranslatableMessage('field.email',
    domain: SolidWorxPlatformBundle::TRANSLATION_DOMAIN)`. Menus: `Options::label('profile.title', …)`.
    Flash messages, `FormError`s and security exceptions: translate with the injected
    `TranslatorInterface` when you create them.
5.  **Constraint messages are the one exception.** Symfony translates them in the `validators`
    domain, so they go in PlatformBundle's `validators.en.yaml` under `solidworx_platform.*`.
6.  **JavaScript gets its text from the server,** as a Stimulus value filled with a translated string.
7.  **Text for developers stays in English:** exceptions about misconfiguration, console commands,
    config `info()`, logs and the profiler panel.
8.  **Every language, in the same commit.** The platform ships 15 languages (listed in
    `docs/src/content/docs/frontend/translations.md`). A key you add, change or remove in an `.en.yaml`
    file changes in every other language's file too. Write what a native speaker would, not a
    word-for-word translation: read the neighbouring strings first, and keep their terms and form of
    address. Adding a language also means adding it to `LanguageTest` and the docs.
9.  **Right to left:** use start and end utilities (`ms-2`, `text-end`), never left and right, and
    `swp-icon-directional` on icons that point along the text.

`LanguageTest` fails on a missing key, a changed placeholder and a missing plural form in any language.
`TranslationCatalogTest` fails on untranslated template text, a missing domain, and unknown, unused
or duplicate keys.

## 5. Workflow for Agents

When asked to implement a feature or fix a bug:

1.  **Analyze:** Determine which Bundle the change belongs to.
    -   Core logic? -> `PlatformBundle`
    -   Billing/SaaS? -> `SaasBundle`
    -   UI/Visuals? -> `UiBundle`
2.  **Explore:** Read existing code in that bundle to understand patterns (e.g., how Menus are built, how Events are dispatched).
3.  **Implement:**
    -   Create classes with strict types and header comments.
    -   Use Dependency Injection (constructor injection).
    -   Use Attributes for configuration.
4.  **Verify:**
    -   Run `vendor/bin/ecs check --fix` to format code.
    -   Run `vendor/bin/rector` to modernize code.
    -   Run `vendor/bin/phpstan` to ensure no type errors.
    -   Run `vendor/bin/phpunit` to verify logic.

## 6. Common Commands Reference

### Setup & Maintenance
```bash
composer install
composer normalize --dry-run
```

### Quality Assurance
```bash
# 1. Code Style (Fix automatically)
vendor/bin/ecs check --fix

# 2. Refactoring (Apply automatically)
vendor/bin/rector

# 3. Static Analysis (Must pass)
vendor/bin/phpstan

# 4. Tests
vendor/bin/phpunit
```

### Frontend
```bash
cd assets
bun install
bun run build
```
