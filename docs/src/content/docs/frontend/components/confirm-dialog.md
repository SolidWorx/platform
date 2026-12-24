---
title: "Confirm dialog"
description: "Ask before a button, link or form goes ahead, with an optional typed confirmation, through the confirm controller and Ui:ConfirmDialog."
---

The `confirm` Stimulus controller asks before a button, link or form goes ahead. The question appears
in `Ui:ConfirmDialog`, a `Ui:Modal` that the base layout renders on every page.

## Guard a form, button or link

Put the controller on the element. On a form it guards the submit; on anything else, the click.

```twig
<form method="post" action="{{ path('app_invoice_delete', {id: invoice.id}) }}"
      data-controller="confirm"
      data-confirm-title-value="{{ 'invoice.delete.title'|trans }}"
      data-confirm-message-value="{{ 'invoice.delete.message'|trans }}"
      data-confirm-confirm-label-value="{{ 'invoice.delete.action'|trans }}"
      data-confirm-variant-value="danger">
    <input type="hidden" name="_token" value="{{ csrf_token('delete-invoice') }}">
    <button type="submit" class="btn btn-danger">{{ 'invoice.delete.action'|trans }}</button>
</form>

<a href="{{ path('app_invoice_void', {id: invoice.id}) }}" class="btn"
   data-controller="confirm"
   data-confirm-title-value="{{ 'invoice.void.title'|trans }}"
   data-confirm-variant-value="primary">{{ 'invoice.void.action'|trans }}</a>
```

| Value | Default | Description |
|-------|---------|-------------|
| `title` | "Are you sure?", translated | The dialog's heading. |
| `message` | `''` | A sentence under the heading. |
| `confirm-label` | "Confirm", translated | The confirm button's text. Name the action: "Delete", not "OK". |
| `variant` | `danger` | `danger` or `primary`: the colour of the confirm button and of the bar on top. |
| `text` | `''` | Asks the user to type this text before the confirm button works. |

Pass text your template has translated; the defaults come from the platform's translations.

The guard listens in the capture phase, so it runs before anything else listening on the element, such
as a Live Component action (`data-action="live#action"`) or Turbo. It replays the click or the submit,
with the same submit button, once the user confirms.

## Typed confirmation

For something that cannot be undone, ask the user to type a name first:

```twig
<button type="button" class="btn btn-danger"
        data-controller="confirm"
        data-confirm-title-value="{{ 'workspace.delete.title'|trans }}"
        data-confirm-message-value="{{ 'workspace.delete.message'|trans }}"
        data-confirm-confirm-label-value="{{ 'workspace.delete.action'|trans }}"
        data-confirm-text-value="{{ workspace.slug }}"
        data-action="live#action" data-live-action-param="delete">…</button>
```

The dialog shows "Type **acme-prod** to confirm" and keeps the confirm button disabled until the field
holds exactly that text, with the same case and no extra spaces. Enter in the field confirms once it
matches. The server should still check that the request is allowed.

## Accessibility

- The dialog is a `role="alertdialog"`, labelled by its heading and described by its message.
- Focus moves into the dialog when it opens: to the typed-confirmation field, or else to Cancel, the
  safe choice. Tab stays inside the dialog.
- Escape, Cancel, the × and a click on the backdrop all cancel.
- Focus returns to the button, link or form that opened it.

## Without the dialog

A page whose base template does not render `Ui:ConfirmDialog` still asks: the controller falls back
to the browser's `confirm()`, or to `prompt()` for a typed confirmation. To use the dialog with your
own base template, render it once in the body:

```twig
<twig:Ui:ConfirmDialog />
```
