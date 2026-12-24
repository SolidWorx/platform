---
title: "Empty state and skeletons"
description: "Ui:EmptyState for a list or page with nothing to show yet, and Ui:Skeleton:Table / Ui:Skeleton:Card placeholders while content loads."
---

## `Ui:EmptyState`

What a list, table or page shows when there is nothing in it yet: Tabler's `empty` block with an
icon, a title, a line of text and up to two actions.

```twig
<twig:Ui:EmptyState
    icon="tabler:file-invoice"
    title="{{ 'invoice.empty.title'|trans }}"
    text="{{ 'invoice.empty.text'|trans }}"
    primaryLabel="{{ 'invoice.new'|trans }}"
    primaryUrl="{{ path('app_invoice_new') }}"
    primaryIcon="tabler:plus"
    secondaryLabel="{{ 'invoice.import'|trans }}"
    secondaryUrl="{{ path('app_invoice_import') }}"
/>
```

| Prop | Default | Description |
|------|---------|-------------|
| `icon` | `''` | A UX icon name, e.g. `tabler:file-invoice`. Hidden from screen readers. |
| `title` | `''` | The headline. |
| `text` | `''` | One muted line under the title. |
| `primaryLabel` / `primaryUrl` / `primaryIcon` | `''` | The main action, a `btn-primary` link. Shown when both label and URL are set. |
| `secondaryLabel` / `secondaryUrl` / `secondaryIcon` | `''` | A second, plain `btn` link. |

Blocks: `content` (anything between the text and the actions) and `actions`, which replaces the two
links. Use it for a button that is not a link, such as a form or a Live Component action:

```twig
<twig:Ui:EmptyState icon="tabler:users" title="{{ 'team.empty'|trans }}">
    <twig:block name="actions">
        <button type="button" class="btn btn-primary" data-action="live#action" data-live-action-param="invite">
            {{ 'team.invite'|trans }}
        </button>
    </twig:block>
</twig:Ui:EmptyState>
```

Inside a card, put it in the `body` slot so it is not padded twice:

```twig
<twig:Ui:Card title="{{ 'Invoices'|trans }}">
    <twig:block name="body">
        {% if invoices is empty %}
            <twig:Ui:EmptyState icon="tabler:file-invoice" title="{{ 'invoice.empty.title'|trans }}" />
        {% else %}
            …
        {% endif %}
    </twig:block>
</twig:Ui:Card>
```

---

## `Ui:Skeleton:Table` and `Ui:Skeleton:Card`

Grey placeholders in the shape of the content that is on its way, built from Tabler's `placeholder`
classes, so they follow the light and dark themes. Screen readers hear "Loading..." once, not every
empty cell.

```twig
<twig:Ui:Skeleton:Table :rows="5" :cols="4" />

<div class="row row-cards">
    {% for i in 1..3 %}
        <div class="col-md-4"><twig:Ui:Skeleton:Card :lines="3" :action="true" /></div>
    {% endfor %}
</div>
```

| Component | Prop | Default | Description |
|-----------|------|---------|-------------|
| `Ui:Skeleton:Table` | `rows` | `5` | Body rows. |
| | `cols` | `4` | Columns. |
| | `header` | `true` | Draws a header row. |
| | `animation` | `'glow'` | `glow` or `wave`. |
| `Ui:Skeleton:Card` | `lines` | `3` | Lines of text. |
| | `title` | `true` | Draws a title bar above the lines. |
| | `action` | `false` | Draws a button under the lines. |
| | `animation` | `'glow'` | `glow` or `wave`. |

A Live Component can show one while it re-renders:

```twig
<div {{ attributes }}>
    <div data-loading="show"><twig:Ui:Skeleton:Table :rows="10" :cols="5" /></div>
    <div data-loading="hide">{# the real table #}</div>
</div>
```
