---
name: solidworx-ui
description: Builds the screens of a Symfony app that runs on SolidWorx Platform with the platform's Tabler UI - new pages on the ui_layout_app / ui_layout_condensed / ui_layout_clean layouts, page titles and header actions, sidebar, navbar, user dropdown and profile-section menu entries with #[MenuBuilder], Ui:Card, Ui:SettingRow, Ui:AuthCard, Ui:Alert, Ui:Modal and Ui:Toast components, confirm dialogs, empty states, flash messages, the form theme, date pickers, grouped autocomplete, logo, app name and brand colours (--tblr-* tokens), the ui section of platform.yaml, and the app's own SCSS and Stimulus controllers. Use it whenever someone wants to add or restyle a page, dashboard, settings page or menu item, change the look, add a modal or card, write a Stimulus controller, or asks why a menu entry, icon, form style or brand change does not show. Do not use it to install the platform or set up the frontend build for the first time (use solidworx-install), nor for 2FA, login or access rules (solidworx-security).
license: MIT
compatibility: solidworx/platform 0.5+, PHP 8.4+, Symfony 8.1+, Twig 3.13+, symfony/ux-twig-component, symfony/ux-icons, Webpack Encore with bun, npm or yarn.
---

# Pages, navigation and styling on SolidWorx Platform

The platform owns the page shell: the HTML document, the sidebar and navbar, the page header, flash
messages and the footer. An application page fills blocks in a layout, adds links through menu
builders and draws its content with Tabler classes and the platform's Twig components. Almost every
UI task is one of:

- **A page template** that extends a layout global (`ui_layout_app`) and fills `page_title` and
  `content`.
- **A menu builder** (`#[MenuBuilder(name: 'sidebar')]`) that adds a link. Layout templates are never
  edited to add navigation.
- **A setting in the `ui:` section of `platform.yaml`**, or one override of the app's own base
  template, for anything that should change on every page.

## The rule that decides how anything looks

The same kind of information must look the same on every page. Before writing markup, take the first
of these that fits:

1. **A Tabler / Bootstrap 5 class.** Cards, badges, avatars, list groups, tables (`table
   table-vcenter card-table`), empty states (`empty`, `empty-title`, `empty-action`), steps, nav tabs,
   status dots. Tabler is already on the page; link nothing extra.
2. **A platform component** (`<twig:Ui:Card>`, `<twig:Ui:SettingRow>`, ...). See section 5.
3. **Something the app already has.** Grep `templates/` and `templates/components/` for the same kind
   of information before writing it a second time.
4. **Only then, a new shared component of the app's own**: an anonymous Twig component in
   `templates/components/` taking props (`<twig:StatusRow status="paid" />`), styled once in the app's
   SCSS. Replace the existing copies of that markup with it in the same change.

Never write page-scoped CSS or classes (`.invoice-page-header`, `.billing-row`, a `<style>` block in a
page). If the user asks for "custom CSS for this page", build it as option 4 and say why. Inline
`style=""` is only for values that come from data (a background image URL, a percentage width).

## 1. Inspect first

- `composer show solidworx/platform` for the version. No platform, or no
  `SolidWorxPlatformUiBundle` in `config/bundles.php`: stop and use `solidworx-install`.
- `platform.yaml` at the project root (or `.yml`/`.php`): `platform.name`, and the `ui:` section,
  which is a **sibling** of `platform:`, not nested in it.
- `webpack.config.js` imports `@solidworx/platform/webpack.config.js`, and `package.json` has
  `@solidworx/platform`. If the frontend was never set up, that is `solidworx-install` work.
- `config/packages/twig.yaml`: is `@SolidWorxPlatform/Form/theme.html.twig` under `form_themes`?
- What already exists: `src/Menu/` (or any class with `#[MenuBuilder]`: `grep -rn MenuBuilder src`),
  `templates/` pages and `templates/components/`, `assets/` entries and `assets/controllers/`.
- Whether `ui.templates.base` or `ui.templates.layouts.*` already point at app templates. If so, edit
  those, not new copies.

Then do only what the user asked for. The sections below stand alone.

## 2. Add a page

Controller as usual; the template extends a **layout global, never a file path**, so an app-wide
layout swap later reaches every page:

```twig
{# templates/invoice/index.html.twig #}
{% extends ui_layout_app %}

{% block page_pretitle %}{{ 'Billing'|trans }}{% endblock %}
{% block page_title %}{{ 'Invoices'|trans }}{% endblock %}

{% block page_title_actions %}
    <a href="{{ path('app_invoice_new') }}" class="btn btn-primary">
        {{ ux_icon('tabler:plus') }} {{ 'New invoice'|trans }}
    </a>
{% endblock %}

{% block content %}
    <twig:Ui:Card title="{{ 'Outstanding'|trans }}">
        <twig:block name="body">
            <div class="table-responsive">
                <table class="table table-vcenter card-table">…</table>
            </div>
        </twig:block>
    </twig:Ui:Card>
{% endblock %}
```

| Global | Use it for |
|--------|------------|
| `ui_layout_app` | Signed-in pages: sidebar + top navbar |
| `ui_layout_condensed` | Top navbar only: onboarding, checkout, wizards |
| `ui_layout_clean` | No navigation: signed-out pages, errors. `{% set layout = ui_layout(centered: true) %}` for a centred card |

- `page_title` also becomes the document `<title>` (`Invoices · <app name>`). Do not set `<title>`
  any other way.
- `page_title_actions` is already wrapped in a `.btn-list`; put buttons straight in it.
- Do not write a page header, breadcrumb bar, flash loop or `<h1>` inside `content`; the layout has
  them. The full block list is in [references/layouts.md](references/layouts.md).
- A signed-out page (invite, sign-up, magic link) extends `ui_layout_clean` with `centered: true` and
  wraps its form in `<twig:Ui:AuthCard title="…">`, so it matches the login page. The route also needs
  `PUBLIC_ACCESS` (that is `solidworx-security` territory).

**Flash messages** are rendered by every layout above `content`. Use the labels `success`, `error`
(or `danger`), `warning` and `info`; any other label renders as info. To show them as toasts instead,
set `ui.layout.flashes: toast` in `platform.yaml` (or `ui_layout(flashes: 'toast')` on one page).

```php
$this->addFlash('success', 'Invoice sent.');
```

**Forms.** The platform form theme adds Tabler input-group icons, the password show/hide toggle and
the rich-text editor widget. It is not registered for you; check `twig.yaml` and add it once:

```yaml
# config/packages/twig.yaml
twig:
    form_themes:
        - '@SolidWorxPlatform/Form/theme.html.twig'
```

It already includes `bootstrap_5_layout.html.twig`; do not list both. Render with
`{{ form_start(form) }}`/`form_row`/`form_end` inside a card; forms get a loading overlay on submit
automatically.

## 3. Layout options: one page or the whole app

Per page, with `ui_layout()` (named arguments; a typo is a compile error listing the valid names):

```twig
{% extends ui_layout_app %}
{% set layout = ui_layout(fluid: true, navbar_sticky: true) %}
```

App-wide, in `platform.yaml`, so no page has to repeat it. A page's own `ui_layout()` still wins:

```yaml
ui:
  layout:
    navbar_theme: dark
    navbar_sticky: true
    sidebar_theme: dark
    fluid: true
```

If the user says "everywhere", "all pages" or "the whole app", it goes in `ui.layout`, not in each
template. The options are `theme`, `fluid`, `boxed`, `navbar`, `navbar_theme`, `navbar_sticky`,
`navbar_overlap`, `navbar_expand`, `sidebar`, `sidebar_theme`, `sidebar_position`,
`sidebar_transparent`, `sidebar_expand`, `page_header`, `footer`, `flashes`; plus template-only `container` and
`centered`. Values and effects: [references/layouts.md](references/layouts.md).

## 4. Navigation

Links come from KnpMenu menus built by methods carrying `#[MenuBuilder]`. Any service class works;
`src/Menu/` is the convention. Autoconfiguration picks it up; no YAML.

```php
<?php

declare(strict_types=1);

namespace App\Menu;

use Knp\Menu\ItemInterface;
use SolidWorx\Platform\PlatformBundle\Attributes\Menu\MenuBuilder;
use SolidWorx\Platform\PlatformBundle\Menu\Options;

final class MainMenu
{
    #[MenuBuilder(name: 'sidebar')]
    public function sidebar(ItemInterface $menu): void
    {
        $menu->addChild('Invoices', Options::create()->route('app_invoice_index')->icon('file-invoice')->build());

        // No route: a dropdown toggle. Its children are the dropdown.
        $reports = $menu->addChild('Reports', Options::create()->icon('chart-bar')->role('ROLE_ADMIN')->build());
        $reports->addChild('Revenue', Options::create()->route('app_report_revenue')->build());
    }
}
```

| Menu name | Where it shows |
|-----------|----------------|
| `sidebar` | Sidebar of `ui_layout_app` |
| `navbar` | Top navbar of `app` and `condensed` |
| `user_menu` (`UserMenu::NAME`) | Avatar dropdown, top right. A Profile entry (priority 200) leads it and Logout always ends it |
| `profile_menu` (`ProfileMenu::NAME`) | Side navigation of the profile/account section |

- **Icons in `Options::icon()` take the bare Tabler name** (`'home'`, `'file-invoice'`); the menu
  template adds `tabler:`. Everywhere else (`ux_icon()`, component `icon` props) the name needs the
  prefix: `'tabler:home'`. Names are from https://tabler.io/icons. A wrong name throws in dev.
- `Options` has `route($name, $params = [], $absolute = false)`, `icon()`, `role()`, `divider()`
  (separator above the entry; user menu only) and `build()`. Versions whose `Options` has
  `label($text, $domain)` also take an entry's text from another translation domain than `messages`. For a plain URL pass `['uri' => '…']` to
  `addChild()` instead.
- `->role('ROLE_X')` hides one entry. `#[MenuBuilder(name: 'sidebar', role: 'ROLE_ADMIN')]` skips a
  whole builder for users without the role. Hiding a link is not access control: the route still
  needs a rule or `#[IsGranted]`.
- Builders for the same menu run from the highest `priority` to the lowest and append, so priority is
  order. Default `0`. In `user_menu` and `profile_menu` the platform's entries sit at 100 and 200, so
  yours land below them unless you register above 200.
- The entry for the current route is highlighted automatically. If it is not, the page's route is not
  the one in `route()`.

**A page in the profile section** (account settings, notification preferences, API keys) is a
`profile_menu` entry plus a template that extends the `profile_layout` global and fills
`profile_content`, not `content`:

```php
#[MenuBuilder(name: ProfileMenu::NAME)]
public function profile(ItemInterface $menu): void
{
    $menu->addChild('Notifications', Options::create()->route('app_profile_notifications')->icon('bell')->build());
}
```

```twig
{% extends profile_layout %}

{% block page_title %}{{ 'Notifications'|trans }}{% endblock %}

{% block profile_content %}
    <twig:Ui:Card icon="tabler:bell" title="{{ 'Email'|trans }}">…</twig:Ui:Card>
{% endblock %}
```

Account pages go there, not in `user_menu`. For a settings area of the app's own (workspace
settings, admin settings), copy the same shape: a menu of its own name, a layout that renders
`<twig:Ui:SettingsNav menu="workspace_settings" />` beside a content block, and pages that extend it.

Markup a menu cannot express (a search icon, a plan badge) goes in a block override in the app's base
template (section 6): `navbar_actions` for the top bar, `user_menu_items` with `{{ parent() }}` for the
dropdown.

## 5. Components

Anonymous Twig components under `Ui:`. Extra attributes and `class` pass through to the root element.

| Component | For |
|-----------|-----|
| `<twig:Ui:Card title subtitle icon iconColor>` | Every boxed section. Slots: `content` (padded body), `body` (unpadded: tables, list groups), `header`, `footer` |
| `<twig:Ui:SettingRow title description icon status statusColor note>` | One setting with its state and buttons (default slot = actions). Goes in `<div class="list-group list-group-flush">` inside a card's `body` slot |
| `<twig:Ui:SettingsNav menu="…" />` | Vertical nav of a settings area from a menu |
| `<twig:Ui:AuthCard title description>` | Any signed-out screen. Slots: `content`, `footer`, `aside` |
| `<twig:Ui:Alert type title icon :dismissible>` | Inline notices (not flash messages; those are automatic) |
| `<twig:Ui:Modal id title size :centered>` | Dialogs. Slots: `body`, `header`, `footer`. Open with `data-bs-toggle="modal" data-bs-target="#id"` |
| `<twig:Ui:EmptyState icon title text primaryLabel primaryUrl>` | A list or page with nothing in it yet. Slot `actions` for non-link buttons |
| `<twig:Ui:Skeleton:Table :rows :cols>`, `<twig:Ui:Skeleton:Card :lines>` | Loading placeholders |
| `<twig:Ui:Toast type message actionUrl actionEvent :actionWindow>` | A toast, with an Undo that works only within its window. The base layout already renders the container |
| `data-controller="confirm"` + `data-confirm-*-value` | "Are you sure?" before a button, link or form; `text` value for typed confirmation. Never `onsubmit="return confirm(…)"` |

Props and examples: [references/components.md](references/components.md). Boolean and numeric props
need the `:` prefix (`:dismissible="true"`, `:progress="75"`); without it they arrive as strings.

**Slot gotcha.** Inside a component slot, `this`, `block()` and `parent()` refer to the component, not
your template. Read them into a variable before the component tag:

```twig
{% set qr = this.qrCode %}
<twig:Ui:Modal id="qr" title="Scan"><img src="{{ qr }}" alt=""></twig:Ui:Modal>
```

## 6. Branding: name, logo, colours

**App name** (brand text, `<title>`, footer):

```yaml
platform:
  name: 'Acme Books'
```

**Logo, favicon, extra `<head>` tags and the app's own asset entries** all go in one app base
template that every layout then uses. Create it and point `ui.templates.base` at it. Use a plain
path: the app's `templates/` folder has no `@App` namespace.

```yaml
ui:
  templates:
    base: 'layout/base.html.twig'
```

```twig
{# templates/layout/base.html.twig #}
{% extends '@Ui/Layout/base.html.twig' %}

{% block brand_content %}
    <img src="{{ asset('images/logo.svg') }}" width="110" height="32" alt="{{ ui_app_name }}" class="navbar-brand-image">
{% endblock %}

{% block favicon %}
    <link rel="icon" href="{{ asset('images/favicon.svg') }}" type="image/svg+xml">
{% endblock %}

{% block stylesheets %}
    {{ parent() }}
    {{ encore_entry_link_tags('app') }}
{% endblock %}

{% block javascripts %}
    {{ parent() }}
    {{ encore_entry_script_tags('app') }}
{% endblock %}
```

- It must extend `'@Ui/Layout/base.html.twig'` by path; extending `ui_base_template` from the template
  that *is* `ui_base_template` loops.
- Keep `{{ parent() }}` in `stylesheets`/`javascripts`, or the platform's `_platform_ui` entry (Tabler,
  Stimulus) disappears and every page is unstyled.
- Files in `public/images/` are served as-is; `asset()` is enough.

**Colours and other design tokens** are Tabler's CSS custom properties, overridden in the app's SCSS.
There is no colour key in `platform.yaml`.

```scss
// assets/styles/app.scss
:root {
    --tblr-primary: #7c3aed;
    --tblr-primary-rgb: 124, 58, 237;
    --tblr-border-radius: .375rem;
}
```

Set `--tblr-primary-rgb` together with `--tblr-primary`; Tabler builds tints (`bg-primary-lt`,
focus rings) from the RGB triple. Your own tokens should start with `--tblr-` too: the build's PostCSS
step adds that prefix to custom properties that lack it. For a dark scheme use the `theme` layout
option (`ui.layout.theme: dark`), not hand-written colour overrides.

## 7. The app's own SCSS and Stimulus controllers

**Check the shipped controllers first.** These are already registered on every page:
`clipboard` (copy to clipboard), `checkbox-select-all`, `password-visibility`, `modal`, `loading`
(spinner overlay), `country-select`, `text-editor`, `date-picker`, `autocomplete`, `csrf-protection`,
`confirm` (confirm dialog), `toast` and `toast-container` (show one from JS with a `toast:show` window
event). Copy-to-clipboard, for
example, needs no new code:

```twig
<div data-controller="clipboard" data-clipboard-success-content-value="{{ 'Copied!'|trans }}" class="input-group">
    <input type="text" value="{{ invoice.number }}" data-clipboard-target="source" class="form-control" readonly>
    <button type="button" data-action="clipboard#copy" data-clipboard-target="button" class="btn">{{ ux_icon('tabler:copy') }}</button>
</div>
```

Dropdowns need no code either: every `ChoiceType`-based field (`EntityType`, `EnumType`, …) is already a
searchable tom-select through Symfony UX Autocomplete. Tune it with that package's form options, or pass
`'autocomplete' => false` for a plain select. Do not write a tom-select controller.

Long or related lists need no code either. Any choice or entity field takes `group_by`,
`recent_choices` and `favourite_choices` (an iterable or a callable; listed Recent, then Favourites,
then the groups, each choice once), `choice_color` (hex or Tabler colour name) and
`choice_secondary_label` (property paths or callables). `depends_on: 'category'` makes a field offer
only the choices of the value picked in an earlier sibling field (`choice_parent` when the property
has another name), checked on the server too. For a list too long to render, put the same options in
the `configureOptions()` of an `#[AsEntityAutocompleteField]` type; add `filter_by_parent` when
`choice_parent` is not a plain field or association. Full options: the Grouped autocomplete docs page
(`form-types/grouped-autocomplete`).

Dates and times need no picker library. Use `DatePickerType`, `TimePickerType` (`step`,
`reference_date`) and `DateRangePickerType` from `SolidWorx\Platform\PlatformBundle\Form\Type`; the
range's `presets` are `DateRangePreset` cases or a `CustomDateRangePreset` (both in
`SolidWorx\Platform\PlatformBundle\DatePicker`, with `DateRange`). `min`/`max` take
`'today'`, `'+1 year'` or a date. They follow the user's locale, timezone, week start and 12/24 hour
clock on their own, so never pass a format or timezone. A date is midnight in the user's timezone, to
store in a UTC `datetime_immutable` column; a range is a `DateRange`, queried with
`>= $range->startsAt()` and `< $range->endsBefore()`, never with `start`/`end`. The pickers need the
platform form theme. Full options: the Date, time and range pickers docs page (`form-types/date-pickers`).

When the app needs its own code, add **one** `app` entry on top of the platform config (skip any step
already done):

```js
// webpack.config.js
import Encore from '@solidworx/platform/webpack.config.js';

export default Encore
    .addEntry('app', './assets/app.js')
    .enableStimulusBridge('./assets/controllers.json')
    .getWebpackConfig();
```

```js
// assets/app.js
import './styles/app.scss';
import { registerControllers } from '@solidworx/platform';

registerControllers(require.context(
    '@symfony/stimulus-bridge/lazy-controller-loader!./controllers',
    true,
    /\.js$/
));
```

- The platform starts the Stimulus application. Never call `startStimulusApp()` or
  `Application.start()` in the app; a second app double-binds every controller.
- `assets/controllers/invoice_total_controller.js` registers as `invoice-total`. Plain `.js`,
  `export default class extends Controller` from `@hotwired/stimulus`.
- Load the entry through the app base template (section 6); a page must not add its own
  `encore_entry_*` tags.
- Build with the project's package manager: `bun run build` (or `npm run build`), `bun run watch`
  while developing. Output goes to `public/static/`.

### Languages and right-to-left

Skip this when `vendor/solidworx/platform` has no `SolidWorxPlatform.de.yaml`; that version ships
English only.

- The platform's own text comes in 20 languages. Turn them on with `framework.enabled_locales` and
  `set_locale_from_accept_language: true`. Enable `zh_CN` and `pt_BR`, not `zh` and `pt`: Symfony's own
  messages use those names.
- Only enable languages the app itself is translated into. Its text goes in `translations/messages.<locale>.yaml`.
- Reword the platform in `translations/SolidWorxPlatform.<locale>.yaml`, with only the keys that change.
- Arabic is shown right to left. Use `ms-*`, `me-*`, `text-start` and `text-end`, never left and right, and
  add the class `swp-icon-directional` to icons that point along the text, such as a "next" arrow.

## 8. Verify

Run, in this order, and fix anything that fails before reporting:

```bash
php bin/console lint:twig templates/
php bin/console cache:clear
php bin/console debug:router | grep <your route>
bun run build          # only if assets/ or webpack.config.js changed
```

Then load the page as a signed-in user (browser, or a `WebTestCase` with `loginUser()`), and check
the menu entry shows, is highlighted on its page, and is hidden for a user without its role. In dev,
`ux-icons` downloads unknown icons on first render; run `php bin/console ux:icons:lock` before deploying
so production does not render blanks.

## Checklist before you say you are done

- Pages extend `ui_layout_app` / `ui_layout_condensed` / `ui_layout_clean` / `profile_layout`, never a
  file path; title in `page_title`, buttons in `page_title_actions`, body in `content`
  (`profile_content` for profile pages).
- No page-scoped CSS, `<style>` blocks or one-page classes; repeated markup is a component.
- Menu entries come from `#[MenuBuilder]`; `Options::icon()` has no `tabler:` prefix, `ux_icon()` and
  component icons do.
- App-wide look is in `platform.yaml` (`platform.name`, `ui.layout`) or the app base template, not
  repeated per page.
- An app base template keeps `{{ parent() }}` in `stylesheets` and `javascripts`.
- Platform form theme registered if the change renders a Symfony form.
- Dates, times and ranges use the platform pickers, and searchable lists the grouped autocomplete
  options, not a JavaScript library of the app's own.
- `lint:twig`, `cache:clear` and (if assets changed) the build pass.
