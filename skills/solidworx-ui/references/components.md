# Platform Twig components

Read this when you need a prop or slot that `SKILL.md` does not list. All are anonymous components
(`src/Bundle/Ui/templates/components/` in the platform). Unknown attributes, `class` included, pass
through to the root element. Booleans, numbers and arrays need the `:` prefix: `:hover="true"`,
`:progress="75"`, `:requirements="list"`.

## Ui:Card

```twig
<twig:Ui:Card icon="tabler:receipt" iconColor="success" title="{{ 'Payments'|trans }}" subtitle="{{ 'Last 30 days'|trans }}">
    <twig:block name="content">…</twig:block>
    <twig:block name="footer"><a href="…" class="btn btn-link">{{ 'View all'|trans }}</a></twig:block>
</twig:Ui:Card>
```

| Prop | Default | Notes |
|------|---------|-------|
| `title`, `subtitle` | `''` | Header text |
| `icon`, `iconColor` | `''`, `'primary'` | Tinted icon tile before the title; `tabler:` prefix |
| `status`, `statusPosition` | `''`, `'top'` | Coloured bar: colour name; `top`/`start`/`bottom` |
| `size` | `''` | Padding: `sm`/`md`/`lg` |
| `stacked`, `borderless`, `hover`, `inactive` | `false` | Tabler card variants |
| `rotate` | `''` | `left`/`right` |
| `image`, `imagePosition`, `imageAlt` | `''`, `'top'`, `''` | `top`/`bottom`/`overlay` |
| `stamp`, `stampColor` | `''`, `'secondary'` | Large faded corner icon |
| `progress`, `progressColor` | `null`, `'primary'` | Progress bar 0-100 |
| `ribbon`, `ribbonColor`, `ribbonPosition` | `''`, `'primary'`, `''` | Corner ribbon text |

Slots: `content` (default, inside padded `.card-body`), `body` (replaces the body wrapper: use for a
`table`, `list-group` or anything edge-to-edge), `header` (replaces the title header), `footer`,
`full_content` (everything).

A row of stat cards: `<div class="row row-cards">` with `<div class="col-sm-6 col-lg-3">` per card.

## Ui:SettingRow

```twig
<twig:Ui:Card icon="tabler:bell" title="{{ 'Email notifications'|trans }}">
    <twig:block name="body">
        <div class="list-group list-group-flush">
            <twig:Ui:SettingRow
                icon="tabler:calendar-week"
                title="{{ 'Weekly digest'|trans }}"
                description="{{ 'A summary of last week every Monday'|trans }}"
                status="{{ enabled ? 'On'|trans : 'Off'|trans }}"
                statusColor="{{ enabled ? 'success' : 'secondary' }}"
            >
                <button type="submit" class="btn">{{ enabled ? 'Turn off'|trans : 'Turn on'|trans }}</button>
            </twig:Ui:SettingRow>
        </div>
    </twig:block>
</twig:Ui:Card>
```

Props: `title`, `description`, `icon`, `iconColor` (`'primary'`), `status`, `statusColor`
(`'secondary'`), `statusIcon`, `note`, `noteIcon`. Default slot: the actions (buttons, a switch, a
small form).

For a toggle, a form row works too: put the Symfony form's checkbox in the slot, or render
`<label class="form-check form-switch">` with `<input class="form-check-input" type="checkbox">`.

## Ui:SettingsNav

`<twig:Ui:SettingsNav menu="profile_menu" title="" />`. Renders a KnpMenu as vertical settings
navigation, current route highlighted, nothing at all when no builder registered the menu.

## Ui:AuthCard

```twig
{% extends ui_layout_clean %}
{% set layout = ui_layout(centered: true) %}

{% block content %}
    <twig:Ui:AuthCard title="{{ 'Join Acme'|trans }}" description="{{ 'You were invited by %name%'|trans({'%name%': inviter}) }}">
        {{ form(form) }}
        <twig:block name="aside"><a href="{{ path('_login_main') }}">{{ 'Back to sign in'|trans }}</a></twig:block>
    </twig:Ui:AuthCard>
{% endblock %}
```

Props: `title` (required), `description`. Slots: `content`, `footer` (inside the card), `aside`
(muted line below the card).

## Ui:Alert

`<twig:Ui:Alert type="warning" icon="tabler:alert-triangle" title="…" :dismissible="true">…</twig:Ui:Alert>`

Props: `type` (`primary` `secondary` `success` `info` `warning` `danger`; default `info`), `title`,
`icon`, `avatar` (image URL instead of icon), `dismissible`, `important` (solid background), `link`
(whole alert clickable).

## Ui:Modal

```twig
<button type="button" class="btn btn-danger" data-bs-toggle="modal" data-bs-target="#delete-invoice">{{ 'Delete'|trans }}</button>

<twig:Ui:Modal id="delete-invoice" title="{{ 'Delete invoice?'|trans }}" status="danger" size="sm">
    {{ 'This cannot be undone.'|trans }}
    <twig:block name="footer">
        <button type="button" class="btn me-auto" data-bs-dismiss="modal">{{ 'Cancel'|trans }}</button>
        <form method="post" action="{{ path('app_invoice_delete', {id: invoice.id}) }}">
            <input type="hidden" name="_token" value="{{ csrf_token('delete-invoice') }}">
            <button class="btn btn-danger">{{ 'Delete'|trans }}</button>
        </form>
    </twig:block>
</twig:Ui:Modal>
```

Props: `id` (random if omitted; set it to open the modal by selector), `title`, `size`
(`sm`/`lg`/`xl`/`full`), `centered`, `scrollable`, `staticBackdrop`, `closeable` (`true`), `status`,
`show` (open on page load). Slots: `content`/`body`, `header`, `footer`, `full_content`. Close from JS
with `document.dispatchEvent(new CustomEvent('modal:close'))`.

## Ui:EmptyState and skeletons

```twig
<twig:Ui:EmptyState
    icon="tabler:file-invoice"
    title="{{ 'No invoices yet'|trans }}"
    text="{{ 'Create your first invoice to get paid.'|trans }}"
    primaryLabel="{{ 'New invoice'|trans }}"
    primaryUrl="{{ path('app_invoice_new') }}"
/>
```

Props: `icon`, `title`, `text`, `primaryLabel`/`primaryUrl`/`primaryIcon`, `secondaryLabel`/
`secondaryUrl`/`secondaryIcon` (an action shows when both label and URL are set). Slots: `content`,
`actions` (replaces the links: a form button, a `live#action` button). In a card, use the `body` slot.

Loading placeholders: `<twig:Ui:Skeleton:Table :rows="5" :cols="4" />` (`header`, `animation`
`glow`/`wave`) and `<twig:Ui:Skeleton:Card :lines="3" :action="true" />` (`title`, `animation`).

## Ui:Toast

The base layout renders `<twig:Ui:ToastContainer>` on every page. Flash messages become toasts with
`ui.layout.flashes: toast` in `platform.yaml` (default `alert`). A toast with Undo:

```twig
<twig:Ui:Toast
    type="success"
    message="{{ 'Invoice deleted'|trans }}"
    actionUrl="{{ path('app_invoice_restore', {id: invoice.id}) }}"
    actionToken="{{ csrf_token('restore-invoice') }}"
    :actionWindow="10000"
/>
```

Props: `type` (`success` `info` `warning` `error`), `title`, `message` (or the default slot), `delay`
(ms, `0` stays open), `closeable`, `actionLabel` (default "Undo"), `actionUrl` + `actionToken` (POST
form) or `actionEvent` + `actionDetail` (window event; a Live Component listens with
`data-action="invoice:restore@window->live#action"`), `actionWindow` (ms, default the delay). After
the window the action is removed; the server must still reject a late undo. To render toasts from a
page, override the base layout's `toasts` block and put them inside the container.

From JavaScript, with text the template translated:

```js
window.dispatchEvent(new CustomEvent('toast:show', { detail: {
    type: 'success', message: this.savedValue, action: { event: 'invoice:restore', detail: { id: 42 } },
} }));
```

## Confirm dialog

```twig
<form method="post" action="{{ path('app_invoice_delete', {id: invoice.id}) }}"
      data-controller="confirm"
      data-confirm-title-value="{{ 'Delete this invoice?'|trans }}"
      data-confirm-message-value="{{ 'This cannot be undone.'|trans }}"
      data-confirm-confirm-label-value="{{ 'Delete'|trans }}"
      data-confirm-variant-value="danger">…</form>
```

On a form it guards the submit, on a button or link the click (it runs before `live#action` on the
same element). Values: `title`, `message`, `confirm-label`, `variant` (`danger`/`primary`), `text`
(the user must type it exactly before confirming). The dialog (`<twig:Ui:ConfirmDialog />`) is in the
base layout; an app that replaces the base template (`ui.templates.base`) renders it, and
`<twig:Ui:ToastContainer :flashes="layout.flashes == 'toast'" />`, once at the end of `<body>`.

## Others

- `<twig:Ui:PasswordField>`: wraps a bare password `<input>` that is not part of a Symfony form; the
  form theme already wraps form password fields.
- `<twig:Ui:PasswordRequirements :requirements="password_requirements" />`: password rules checklist.
- `<twig:Ui:ForgotPasswordLink />`: "Forgot password?" link; renders nothing while reset is off.
- `<twig:Ui:Security:LogoutLink />`: a CSRF-safe logout button for use outside the user menu.
- `<twig:Platform:Tenant:Switcher />`: workspace switcher; renders nothing without multi-tenancy.
