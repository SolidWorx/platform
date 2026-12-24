---
title: "Form Types"
description: "The platform ships a small set of opinionated, reusable Symfony form types that any application can use."
---

The platform ships a small set of opinionated, reusable Symfony form types that any application can use.

## Contents

- [TextEditorType](./text-editor.md) — a Tiptap-powered rich text editor with server-side HTML sanitization.
- [CountryType](./country.md) — Symfony's country field, extended into a searchable dropdown with Tabler flags.
- [Date, time and range pickers](./date-pickers.md) — `DatePickerType`, `TimePickerType` and `DateRangePickerType`, typed in the user's locale and timezone, with a calendar, a time list and range presets.
- [Grouped autocomplete](./grouped-autocomplete.md) — Recent and Favourites sections, colour dots, secondary labels and cascading fields on any searchable dropdown, preloaded or over Ajax.
- [Searchable dropdowns](#searchable-dropdowns) — every `ChoiceType`, `EntityType` and `EnumType` field, through Symfony UX Autocomplete.

## Form extensions

### Searchable dropdowns

Every field built on `ChoiceType` (`EntityType`, `EnumType`, `TimezoneType`, `LocaleType` and so on)
renders as a searchable [tom-select](https://tom-select.js.org/) dropdown. The platform installs
[Symfony UX Autocomplete](https://symfony.com/bundles/ux-autocomplete/current/index.html), registers its
bundle and turns its `autocomplete` option on. Expanded choices (radios and checkboxes) are left alone,
and [`CountryType`](./country.md) keeps its own dropdown with flags.

All of UX Autocomplete's options work, such as `tom_select_options`, `max_options` and
`allow_options_create`. Turn it off for one field to get the browser's select:

```php
$builder->add('status', ChoiceType::class, [
    'choices' => $choices,
    'autocomplete' => false,
]);
```

The JavaScript is enabled in your `assets/controllers.json`, which Symfony Flex normally updates for
you. The platform already ships Tabler's tom-select styles, so turn off the stylesheets there:

```json
{
  "controllers": {
    "@symfony/ux-autocomplete": {
      "autocomplete": {
        "enabled": true,
        "fetch": "eager",
        "autoimport": {
          "tom-select/dist/css/tom-select.default.css": false,
          "tom-select/dist/css/tom-select.bootstrap4.css": false,
          "tom-select/dist/css/tom-select.bootstrap5.css": false
        }
      }
    }
  }
}
```

Without that entry the fields stay plain selects and keep working.

For sections, groups, colour dots and cascading fields on these dropdowns, see
[Grouped autocomplete](./grouped-autocomplete.md).

Fields that load their options over AJAX (`#[AsEntityAutocompleteField]`) also need the bundle's
route. Flex adds it; otherwise create it:

```yaml
# config/routes/ux_autocomplete.yaml
ux_autocomplete:
    resource: '@AutocompleteBundle/config/routes.php'
    prefix: '/autocomplete'
```

### Loading overlay

Every form is wired to the [`loading` Stimulus controller](../frontend/controllers.md#loading) so that a spinner
overlay covers the form while it is being submitted. Nothing has to be added to your templates — the
`data-controller` and `data-action` attributes are rendered onto the root `<form>` element automatically.

Only the root form is wired up. Child forms render inside the same `<form>` element, so wiring them as well
would stack an overlay onto every nested widget.

Set the `loader` option to `false` to opt a form out:

```php
$form = $this->createForm(ProfileType::class, $profile, [
    'loader' => false,
]);
```

Or, to disable it for every instance of a form type:

```php
public function configureOptions(OptionsResolver $resolver): void
{
    $resolver->setDefault('loader', false);
}
```

Forms that declare their own `data-controller` or `data-action` attributes keep them — the loader
attributes are appended rather than overwritten.
