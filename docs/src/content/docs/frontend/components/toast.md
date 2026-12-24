---
title: "Toast"
description: "Ui:Toast and Ui:ToastContainer: short messages in a corner of the page, with an optional Undo that only works for a limited time, flash messages as toasts, and toasts from JavaScript."
---

A toast is a short message in a corner of the page that goes away by itself. The base layout renders
a `Ui:ToastContainer` on every page, so you never add one yourself.

## Flash messages as toasts

Flash messages are alerts above the page content by default. To show them as toasts instead, set the
`flashes` layout option, for the whole application or for one page:

```yaml
# config/platform.yaml
ui:
    layout:
        flashes: toast
```

```twig
{% extends ui_layout_app %}
{% set layout = ui_layout(flashes: 'toast') %}
```

The flash label picks the toast type: `error` and `danger` become `error`, `warning` and `success`
stay as they are, and anything else (`notice`, `info`) is `info`. Nothing changes in your controllers:

```php
$this->addFlash('success', 'invoice.flash.sent');
```

## `Ui:Toast`

Render toasts in the container's default block, from a page or a Live Component:

```twig
{% block toasts %}
    <twig:Ui:ToastContainer :flashes="layout.flashes == 'toast'">
        <twig:Ui:Toast type="success" message="{{ 'invoice.sent'|trans }}" />
    </twig:Ui:ToastContainer>
{% endblock %}
```

| Prop | Default | Description |
|------|---------|-------------|
| `type` | `'info'` | `success`, `info`, `warning` or `error` (`danger` works too). Picks the icon and colour. |
| `title` | `''` | An optional bold first line. |
| `message` | `''` | The text, escaped. The default block replaces it with your own markup. |
| `delay` | `5000` | Milliseconds until it closes by itself; `0` keeps it open. Hovering or focusing the toast pauses the countdown. |
| `closeable` | `true` | Draws the × button. |
| `actionLabel` | `'Undo'`, translated | The action button's text. |
| `actionUrl` / `actionToken` | `''` | Makes the action a POST form to that URL, with the token as its `_token` field. |
| `actionEvent` / `actionDetail` | `''` / `{}` | Makes the action dispatch that event on `window`, with the detail as `event.detail`. |
| `actionWindow` | the `delay`, or `10000` when the delay is `0` | Milliseconds the action works for. |

Errors are read out by screen readers at once (`role="alert"`, in the container's assertive live
region); the other types wait until the reader is idle (`role="status"`, polite region).

## Undo, for a limited time

An action works only within its window, counted from the moment the toast appears. After that the
button is removed and a click that was already on its way is refused. The window does not pause on
hover: it is a promise to the server. The server must still refuse an undo that comes in late, because
the browser's clock is not proof of anything.

Posting to a URL, with the CSRF token the platform's `csrf-protection` controller handles:

```twig
<twig:Ui:Toast
    type="success"
    message="{{ 'invoice.deleted'|trans({'%number%': invoice.number}) }}"
    actionUrl="{{ path('app_invoice_restore', {id: invoice.id}) }}"
    actionToken="{{ csrf_token('restore-invoice') }}"
    :actionWindow="10000"
/>
```

Calling a Live Component action: dispatch an event, and let the component listen for it on `window`:

```twig
<twig:Ui:Toast
    type="success"
    message="{{ 'invoice.archived'|trans }}"
    actionEvent="invoice:restore"
    :actionDetail="{id: invoice.id}"
/>

<div {{ attributes }} data-action="invoice:restore@window->live#action" data-live-action-param="restore">
    …
</div>
```

The toast element also dispatches `toast:action` when the action runs, `toast:expired` when the window
closes, and `toast:closed`.

## Toasts from JavaScript

Any script can show a toast with a `toast:show` event on `window`. Pass text your template has already
translated, for example through a Stimulus value; it is shown as text, never as HTML.

```js
window.dispatchEvent(new CustomEvent('toast:show', {
    detail: {
        type: 'success',
        title: '',
        message: this.deletedValue,
        delay: 5000,
        action: { event: 'invoice:restore', detail: { id: 42 }, window: 8000 },
    },
}));
```

`action.label` changes the button text; without it the button says "Undo" in the page's language.

## `Ui:ToastContainer`

| Prop | Default | Description |
|------|---------|-------------|
| `position` | `'top-end'` | `top-end`, `top-start`, `bottom-end` or `bottom-start`. Start and end follow the text direction. |
| `flashes` | `false` | Shows the session's flash messages as toasts. |

To move the stack, override the base layout's `toasts` block in your own base template:

```twig
{% block toasts %}<twig:Ui:ToastContainer position="bottom-start" :flashes="layout.flashes == 'toast'" />{% endblock %}
```
