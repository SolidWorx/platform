---
title: "Translations"
description: "Translate or reword the text the platform shows to users."
---

Every string the platform shows to a user goes through Symfony's Translator, in the
`SolidWorxPlatform` domain. English ships with the platform.

## Add a language or change a text

Create `translations/SolidWorxPlatform.<locale>.yaml` in your application. Your file wins over the
platform's, and anything you leave out falls back to English:

```yaml
# translations/SolidWorxPlatform.de.yaml
action:
    cancel: Abbrechen
    save_changes: Änderungen speichern

login:
    title: Bei Ihrem Konto anmelden
```

List the keys, and see which are missing in a language:

```bash
bin/console debug:translation de --domain=SolidWorxPlatform
```

The source files are `Resources/translations/SolidWorxPlatform.en.yaml` in the Platform, Ui,
Licensing and Notification bundles.

If you set `framework.enabled_locales`, include `en`. Without it Symfony does not load the English
strings, and untranslated text shows as its key.

## Validation messages

Symfony translates constraint messages in the `validators` domain, so the platform's are there,
under `solidworx_platform`:

```yaml
# translations/validators.de.yaml
solidworx_platform:
    password:
        mismatch: Die beiden Passwörter stimmen nicht überein.
```

## Text you supply

Text that comes from your application, such as menu labels, card titles and add-on names, is
translated in your own `messages` domain. For a menu item whose text is a key in another domain, set
the label:

```php
$menu->addChild('Billing', Options::create()
    ->label('menu.billing', 'admin')
    ->route('app_billing')
    ->build());
```

An email subject set in `platform.yaml` is translated in `messages` too. Leave it out to use the
platform's own subject.
