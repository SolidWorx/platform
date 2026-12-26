# Layout options and blocks

Read this when a page needs a layout option or block that `SKILL.md` does not show.

## Options

Set per page with `{% set layout = ui_layout(name: value, …) %}`, or app-wide under `ui.layout` in
`platform.yaml`. Precedence: built-in default, then `ui.layout`, then the page. An unknown name or a
value outside the allowed set fails loudly and lists the valid ones.

| Option | Values | Default | Effect |
|--------|--------|---------|--------|
| `theme` | `light` / `dark` / `null` | `null` | Forces the colour scheme on `<html>`; `null` follows the user's preference |
| `fluid` | bool | `false` | Full-width page |
| `boxed` | bool | `false` | Boxed page width |
| `container` | string / `null` | `null` | Container class, e.g. `container-md`. Page only |
| `navbar` | bool | `true` | Top navbar on or off |
| `navbar_theme` | `light` / `dark` / `null` | `null` | Navbar colour scheme |
| `navbar_sticky` | bool | `false` | Navbar stays visible while scrolling |
| `navbar_overlap` | bool | `false` | Page body overlaps the navbar (use with a dark navbar) |
| `navbar_expand` | `sm` `md` `lg` `xl` | `md` | Breakpoint where the navbar expands |
| `sidebar` | bool | `true` | Sidebar on or off (`app` layout) |
| `sidebar_theme` | `light` / `dark` / `null` | `dark` | Sidebar colour scheme |
| `sidebar_position` | `start` / `end` | `start` | Side of the sidebar |
| `sidebar_transparent` | bool | `false` | No sidebar background |
| `sidebar_expand` | `sm` `md` `lg` `xl` | `lg` | Breakpoint where the sidebar expands |
| `page_header` | bool | `true` | Page header on or off |
| `footer` | bool | `true` | Footer on or off |
| `flashes` | `alert` / `toast` | `alert` | Flash messages as alerts above `content`, or as toasts in a corner |
| `centered` | bool | `false` | Narrow centred column; `clean` layout only. Page only |

Tabler demo equivalents: vertical = `ui_layout_app` + `navbar: false`; condensed =
`ui_layout_condensed`; sign-in page = `ui_layout_clean` + `centered: true`.

Two more variables a page may set: `{% set body_class = 'dashboard' %}` and
`{% set brand_url = path('app_home') %}` (where the logo links; default `/`).

## Blocks

Override any of these from a page, or once in the app base template (`ui.templates.base`) to change
every page.

| Block | Layouts | Purpose |
|-------|---------|---------|
| `content` | all | Page body |
| `page_pretitle`, `page_title`, `page_title_actions` | all | Page header parts; `page_title` is also the `<title>` |
| `page_header` | all | The whole page header |
| `flashes` | all | Flash messages |
| `footer`, `footer_links`, `footer_copyright` | all | Footer |
| `brand`, `brand_content` | all | Brand link / what it contains (logo) |
| `navbar`, `navbar_brand`, `navbar_menu`, `navbar_actions` | app, condensed | Top navbar |
| `sidebar`, `sidebar_brand`, `sidebar_menu`, `sidebar_footer` | app | Sidebar |
| `user_menu`, `user_menu_avatar`, `user_menu_name`, `user_menu_role`, `user_menu_links`, `user_menu_items`, `workspace_switcher` | app, condensed | Avatar dropdown. `user_menu_items` with `{{ parent() }}` keeps the entries and logout |
| `clean_brand` | clean | Brand above the centred card |
| `head`, `head_title`, `head_meta`, `favicon`, `stylesheets`, `javascripts` | all | `<head>` |
| `html_attributes`, `body_attributes` | all | Extra attributes on `<html>` / `<body>` |

Examples:

```twig
{% block user_menu_avatar %}
    <span class="avatar avatar-sm" style="background-image: url({{ app.user.avatarUrl }})"></span>
{% endblock %}

{% block navbar_actions %}
    <div class="nav-item">
        <a href="{{ path('app_search') }}" class="nav-link px-0" aria-label="{{ 'Search'|trans }}">{{ ux_icon('tabler:search') }}</a>
    </div>
{% endblock %}
```

## Replacing a whole layout

Point `ui.templates.layouts.<app|condensed|clean>` at an app template that extends
`ui_base_template` and reuses the platform partials with `{% use '@Ui/Layout/partials/_sidebar.html.twig' %}`.
Every page follows, because pages extend the global. Prefer options and block overrides; replace a
layout only when its structure has to change.

`ui.templates.login` and `ui.templates.tenant.{select,onboarding,no_access}` swap those platform pages
the same way.
