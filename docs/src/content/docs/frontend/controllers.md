---
title: "Stimulus Controllers"
description: "The platform registers a set of Stimulus controllers automatically when platformui is included on the page. All controllers are lazy-loaded — their…"
---

The platform registers a set of Stimulus controllers automatically when `_platform_ui` is included on the page. All controllers are **lazy-loaded** — their JavaScript is only fetched when a matching `data-controller` attribute appears in the DOM.

The following third-party controllers are also registered globally by the platform:

| Controller name | Package |
|----------------|---------|
| `checkbox-select-all` | `@stimulus-components/checkbox-select-all` |
| `password-visibility` | `@stimulus-components/password-visibility` |
| `clipboard` | `@stimulus-components/clipboard` |

> `password-visibility` is wired into the platform form theme, so every Symfony password
> field gets a show/hide toggle without any markup of your own — see
> [`Ui:PasswordField`](./components/index.md#uipasswordfield).

## csrf-protection

**File:** `controllers/csrf_protection.js`

Symfony's stateless (double-submit) CSRF helper. The token field is rendered holding a token *id*;
just before the form goes out, this swaps the id for a random token and writes a matching cookie,
and the server checks the pair.

It listens for the moments a form is sent: a native `submit`, Turbo's `turbo:submit-start`, and —
added by the platform — the click that triggers a **live component action**. That last one matters
because a live component never submits its form: the payload goes out by fetch from a plain
`type="button"`. Without it the field keeps the raw token id, no cookie is ever written, and every
submission from a live component fails with *"The CSRF token is invalid."*

The listener runs in the capture phase so the token is in place before the component reads the form,
and `generateCsrfToken()` fires a `change` event, which is how the component picks the new value up.
Under session-based CSRF the rendered value is already a token rather than an id, so the swap is
skipped and the whole thing is a no-op.

Nothing needs wiring: Symfony puts `data-controller="csrf-protection"` on the token field itself.

---

## modal

**File:** `controllers/modal.js`

Wraps a Bootstrap `Modal` instance around the host element and keeps it in sync with the DOM.

### Behaviour

- On `connect`, creates or retrieves the Bootstrap Modal instance for the element.
- If the element already has the `show` class (e.g. server-rendered open state), the modal opens immediately.
- Listens for the global `modal:close` custom event. Dispatching that event from anywhere on the page closes the modal.

### Usage

```twig
<div data-controller="modal" class="modal fade" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            ...
        </div>
    </div>
</div>
```

To close the modal programmatically from JavaScript or another controller:

```js
document.dispatchEvent(new CustomEvent('modal:close'));
```

---

## csrf-protection

**File:** `controllers/csrf_protection.js`

Implements Symfony's [SameOriginCsrfTokenManager](https://symfony.com/doc/current/security/csrf.html) double-submit cookie pattern. This controller is wired to forms automatically; you do not need to add `data-controller="csrf-protection"` yourself.

### Behaviour

- On form `submit`, generates a random CSRF token, stores the original token name in a cookie, and replaces the hidden field value with the new token.
- When Hotwired Turbo handles the submission (`turbo:submit-start`), additionally sends the token as a request header so Symfony's `check_header` option works.
- After Turbo submission completes (`turbo:submit-end`), removes the CSRF cookie.

### Exports

The module also exports three functions for advanced use:

```js
import {
    generateCsrfToken,   // (formElement) — stamp a token on the form
    generateCsrfHeaders, // (formElement) → {[name]: token} — get headers for fetch requests
    removeCsrfToken,     // (formElement) — clean up the cookie after submission
} from '@solidworx/platform/controllers/csrf_protection.js';
```

---

## loading

**File:** `controllers/loading.js`

Overlays a Bootstrap spinner on a container element while an async operation is running.

> Symfony forms are wired to this controller automatically — you do not need to add it to your form
> markup. See [Form Types → Loading overlay](../form-types/index.md#loading-overlay) for the `loader`
> option that turns it off per form.

### Targets

| Target | Element | Description |
|--------|---------|-------------|
| `overlay` | `div` | The overlay element. Created automatically if absent. |

### Values

| Value | Type | Default | Description |
|-------|------|---------|-------------|
| `text` | `String` | `'Loading...'` | Spinner text for screen readers. Forms pass the translated text. |

### Methods

| Method | Description |
|--------|-------------|
| `show()` | Makes the overlay visible. |
| `hide()` | Hides the overlay. |
| `onSubmit(event)` | Convenience action to show the overlay when a form is submitted. |

### Usage

```html
<div data-controller="loading">
    <!-- content -->
    <form data-action="submit->loading#onSubmit">
        <button type="submit">Save</button>
    </form>
</div>
```

The overlay is injected as an absolutely-positioned child element. The controller sets `position: relative` on the host element automatically if it was `static`.

You can also provide a custom overlay element by adding `data-loading-target="overlay"` yourself:

```html
<div data-controller="loading">
    <div data-loading-target="overlay" class="d-none ...">
        <!-- custom spinner markup -->
    </div>
</div>
```

---

## country-select

**File:** `controllers/country_select_controller.js`

Powers the extended [`CountryType`](../form-types/country.md). Mounts [tom-select](https://tom-select.js.org/) over the country `<select>` so users can type to filter, and renders a [Tabler flag](https://docs.tabler.io/ui/plugins/flags) next to every option.

> This controller is wired automatically onto every `CountryType` field — you do not need to add it to your markup manually.

### Values

| Value | Type | Default | Description |
|-------|------|---------|-------------|
| `no-results` | `String` | `'No results found'` | Shown when no country matches. The form field passes the translated text. |

---

## text-editor

**File:** `controllers/text_editor_controller.js`

Powers the [`TextEditorType`](../form-types/text-editor.md) form field. Mounts a [Tiptap](https://tiptap.dev/) rich text editor over a hidden `<textarea>` and keeps the two in sync so the form submits as usual.

> This controller is wired automatically by `TextEditorType` — you do not need to add it to your markup manually. See the [TextEditorType documentation](../form-types/text-editor.md) for the full form-side API.

### Values

| Value | Type | Default | Description |
|-------|------|---------|-------------|
| `output-format` | `String` | `'html'` | `'html'` stores sanitized HTML; `'json'` stores a Tiptap JSON document. |
| `placeholder` | `String` | `''` | Placeholder text shown when the editor is empty. |
| `height` | `String` | `''` | Minimum editor height as a CSS value, e.g. `'20rem'`. |
| `link-prompt` | `String` | `'Enter a URL (leave empty to remove the link)'` | Question asked when adding a link. The form field passes the translated text. |

### Targets

| Target | Description |
|--------|-------------|
| `input` | The underlying `<textarea>` (hidden while the editor is active). |
| `editor` | The element where Tiptap mounts the ProseMirror view. |
| `toolbar` | Optional toolbar element. Buttons inside it are highlighted when their format is active. |

### Toolbar commands

Toolbar buttons are matched by their `data-editor-command` attribute. The controller wires these automatically; no extra JavaScript is needed.

| Command | Action |
|---------|--------|
| `bold` | Toggle bold |
| `italic` | Toggle italic |
| `strike` | Toggle strikethrough |
| `heading1` / `heading2` / `heading3` | Toggle heading levels |
| `bulletList` | Toggle bullet list |
| `orderedList` | Toggle numbered list |
| `blockquote` | Toggle blockquote |
| `code` | Toggle inline code |
| `codeBlock` | Toggle code block |
| `horizontalRule` | Insert horizontal rule |
| `link` | Toggle link (prompts for URL) |
| `undo` / `redo` | History |

### Actions

| Action | Description |
|--------|-------------|
| `run` | Executes the command specified by `data-editor-command` on the button that triggered the event. Wire to toolbar buttons via `data-action="click->text-editor#run"`. |

---

## date-picker

**File:** `controllers/date_picker_controller.js`

Powers the [date, time and range pickers](../form-types/date-pickers.md). The fields are real text
inputs; the controller reveals the button next to them and opens the popup:

- **date and range modes**: a dialog with a calendar grid (the WAI-ARIA date picker dialog pattern).
  Arrow keys move by day and week, PageUp/PageDown by month (with Shift, by year), Home/End to the
  start and end of the week, Enter or Space selects, Escape closes and returns focus to the button.
  In range mode the first pick is the start, the second the end, and the presets fill in both.
- **time mode**: a list of times every `step` minutes, driven from the input (the combobox pattern):
  ArrowDown opens it and moves down, ArrowUp moves up, Enter picks, Escape closes.

Typed text is read with the same rules as the server and rewritten in the locale's pattern. Dates are
handled as `Y-m-d` strings, so the browser's timezone never comes into it.

> This controller is wired automatically by the platform form theme — you do not need to add it to
> your markup manually. Every name, pattern and the week start come from the server as values.

### Values

| Value | Type | Description |
|-------|------|-------------|
| `mode` | `String` | `date`, `time` or `range`. |
| `date-pattern` | `String` | The locale's numeric date pattern, such as `M/d/y`. |
| `month-year-pattern`, `day-label-pattern` | `String` | ICU patterns for the calendar heading and each day's accessible label. |
| `months`, `months-in-dates`, `weekdays` | `Array` | Month and weekday names in the request locale. |
| `week-start` | `Number` | ISO day the week starts on: 1 (Monday), 7 (Sunday) or 6 (Saturday). |
| `today` | `String` | Today in the user's timezone, `Y-m-d`. |
| `reference-year` | `Number` | The year of a date typed without one. |
| `min`, `max` | `String` | The first and last day that can be picked, `Y-m-d`, or empty. |
| `time-pattern`, `am`, `pm` | `String` | The time pattern on the user's 12 or 24 hour clock, and the locale's day period markers. |
| `step` | `Number` | Minutes between the listed times. |

### Targets

| Target | Description |
|--------|-------------|
| `input` | The text input (the start input of a range). |
| `end` | The end input of a range. |
| `toggle` | The button that opens the popup. |
| `popup` | The calendar dialog or the time list. |
| `heading`, `grid` | The calendar's month heading and day grid. |
| `preset` | A range preset button. |

### Actions

`toggle`, `close`, `previousMonth`, `nextMonth`, `goToToday`, `applyPreset` and `popupKeydown`, all
wired by the form theme.

---

## autocomplete

**File:** `controllers/autocomplete_controller.js`

Powers [grouped autocomplete](../form-types/grouped-autocomplete.md). It runs next to Symfony UX
Autocomplete's controller on the same `<select>`:

- draws every option with its colour dot and secondary label, and keeps the groups in the order the
  server sends them, so "Recent" and "Favourites" stay on top while searching;
- makes a field depend on another one: changing or clearing the parent clears the field and only
  offers the choices of the new parent, and the field is disabled while no parent is selected. A
  preloaded field filters its options with the `parents` map; an Ajax field sends the parent value to
  its endpoint.

> This controller is mounted automatically on fields that use `recent_choices`, `favourite_choices`,
> `choice_color`, `choice_secondary_label` or `depends_on` — you do not need to add it yourself.

### Values

| Value | Type | Description |
|-------|------|-------------|
| `depends-on` | `String` | The id of the parent field's element. |
| `parents` | `Object` | Preloaded fields: the parent value of every choice, keyed by choice value. |
| `parent-parameter` | `String` | Ajax fields: the query parameter the parent value is sent in (`parent_value`). |

---

## two-factor

**File:** `controllers/two_factor_controller.js`

Drives the [two-factor settings page](../security/two-factor.md): stepping through the authenticator
setup dialog, and saving backup codes to a file.

Both jobs stay in the browser deliberately. The setup dialog is two screens but one form, so the
steps are shown and hidden rather than added and removed — every field is in the DOM the whole time
and the live component always receives a complete form. And the backup codes are already rendered on
the page, so building the file client-side avoids having a route that returns recovery codes.

> This controller is mounted by the `Platform:Security:TwoFactor` component — you do not need to add
> it to your markup manually.

### Values

| Value | Type | Default | Description |
|-------|------|---------|-------------|
| `step` | `Number` | `0` | The step to show. Set by the server so a failed verification reopens on the step that failed. |
| `codes` | `Array` | `[]` | The backup codes written to the downloaded file. |
| `filename` | `String` | `'backup-codes.txt'` | Name of the downloaded file. The component sets it from the application name. |

### Targets

| Target | Description |
|--------|-------------|
| `step` | Anything belonging to one step — a pane in the body, a button in the footer. Each carries a `data-step` attribute; the ones whose `data-step` matches are shown and the rest get `d-none`. |
| `stepItem` | The entries of the Tabler `steps` indicator, in order. Only the current one gets `active`. |

Two details of that table are worth the words:

- **The step is on the element, not implied by its position.** That is what lets the footer buttons
  be siblings inside `.modal-footer`, where they pick up its spacing and right alignment, rather
  than being grouped into a wrapper per step — which would left-align the dismiss button in this
  one dialog and nowhere else.
- **Only the current `step-item` is `active`.** Tabler greys out everything *after* the active one
  via `.step-item.active ~ .step-item`, so marking the earlier steps active as well greys out the
  step the user is actually on.

### Actions

| Action | Description |
|--------|-------------|
| `next` | Advances one step, stopping at the last. |
| `previous` | Goes back one step, stopping at the first. |
| `download` | Writes `codes` to a text file and hands it to the browser. |

---

## toast and toast-container

**Files:** `controllers/toast_controller.js`, `controllers/toast_container_controller.js`

Behind [`Ui:Toast` and `Ui:ToastContainer`](./components/toast.md). `toast` closes a toast after its
delay (pausing while it is hovered or focused) and keeps its action to its time window.
`toast-container` moves server-rendered toasts into its live regions and shows a toast for every
`toast:show` event on `window`.

| Value (`toast`) | Type | Default | Description |
|-----------------|------|---------|-------------|
| `delay` | `Number` | `5000` | Milliseconds until the toast closes; `0` keeps it open. |
| `window` | `Number` | `0` | Milliseconds the action works for, from the moment the toast is shown. |
| `event` | `String` | `''` | Event dispatched on `window` by a button action. |
| `detail` | `Object` | `{}` | That event's `detail`. |

Events on the toast: `toast:action`, `toast:expired`, `toast:closed`.

---

## confirm and confirm-dialog

**Files:** `controllers/confirm_controller.js`, `controllers/confirm_dialog_controller.js`

Behind the [confirm dialog](./components/confirm-dialog.md). `confirm` guards the element it is on
(the submit of a form, the click of anything else) and replays it once the user confirms;
`confirm-dialog` drives `Ui:ConfirmDialog` from the `confirm-dialog:open` window event.

| Value (`confirm`) | Type | Default | Description |
|-------------------|------|---------|-------------|
| `title` | `String` | `''` | The question; the dialog's translated default without one. |
| `message` | `String` | `''` | A sentence under it. |
| `confirmLabel` | `String` | `''` | The confirm button's text. |
| `variant` | `String` | `'danger'` | `danger` or `primary`. |
| `text` | `String` | `''` | Text the user must type, exactly, before confirming. |
