---
title: "Translations"
description: "The languages the platform ships, how to turn them on, and how to reword or add one."
---

Every string the platform shows to a user goes through Symfony's Translator, in the
`SolidWorxPlatform` domain.

## Languages

The platform ships these languages, chosen from the most widely spoken in the world and the largest
software markets:

| Language | Files | Locale to enable |
| --- | --- | --- |
| Arabic (right to left) | `ar` | `ar` |
| Bengali | `bn` | `bn` |
| Chinese (Simplified) | `zh` | `zh_CN` |
| Chinese (Traditional) | `zh_TW` | `zh_TW` |
| Dutch | `nl` | `nl` |
| English | `en` | `en` |
| French | `fr` | `fr` |
| German | `de` | `de` |
| Hindi | `hi` | `hi` |
| Indonesian | `id` | `id` |
| Italian | `it` | `it` |
| Japanese | `ja` | `ja` |
| Korean | `ko` | `ko` |
| Polish | `pl` | `pl` |
| Portuguese (Brazil) | `pt` | `pt_BR` |
| Russian | `ru` | `ru` |
| Spanish | `es` | `es` |
| Turkish | `tr` | `tr` |
| Ukrainian | `uk` | `uk` |
| Vietnamese | `vi` | `vi` |

A regional locale uses its language's file: `es_MX` reads `es`, and `pt_PT` reads `pt`. Any other
language shows English. Hong Kong is an exception to watch for: `zh_HK` reads the Simplified Chinese
text, and Symfony picks `zh_CN` for a browser set to it. Set the locale to `zh_TW` for those users.

Enable `zh_CN` and `pt_BR` rather than `zh` and `pt`. Symfony ships its own validation and login
messages under those two names.

## Turn languages on

List the locales your application offers, and let Symfony pick one from the browser's
`Accept-Language` header:

```yaml
# config/packages/framework.yaml
framework:
    default_locale: en
    enabled_locales: [en, ar, bn, de, es, fr, hi, id, it, ja, ko, nl, pl, pt_BR, ru, tr, uk, vi, zh_CN, zh_TW]
    set_locale_from_accept_language: true
    set_content_language_from_locale: true
```

A visitor whose language is not in the list gets `default_locale`. To put the language in the URL
instead, use the `_locale` route parameter, which wins over the header. Only enable languages your
application is translated into as well, or users see two languages on one page.

Install the `intl` PHP extension: prices on the add-ons page are then written the way each language
writes them.

## Right-to-left languages

For Arabic, and for right-to-left languages you add yourself (such as Hebrew, Persian or Urdu), the
base layout sets `dir="rtl"` on `<html>`. The stylesheet built by the platform's
`webpack.config.js` holds the mirrored rules, so rebuild your assets after upgrading. In your own
code:

- Use the start and end utilities (`ms-2`, `text-end`), not left and right. Sides named in SCSS that
  goes through the platform's build are mirrored for you.
- Give an icon that points along the text, such as a "next" arrow, the class `swp-icon-directional`.
- If you replaced the base layout, set `lang` and `dir` on `<html>` yourself.

## Change a text

Create `translations/SolidWorxPlatform.<locale>.yaml` in your application with the keys you want to
change. Your file wins over the platform's, and the rest stays as it is:

```yaml
# translations/SolidWorxPlatform.de.yaml
login:
    title: Willkommen zurück
```

Use the locale from the "Files" column (`zh`, `pt`), or a regional one to change that region only.

## Add a language

Create the same file for a language the platform does not ship. Anything you leave out falls back to
English. List the keys, and see which are missing:

```bash
bin/console debug:translation sv --domain=SolidWorxPlatform
```

The source files are `Resources/translations/SolidWorxPlatform.en.yaml` in the Platform, Ui,
Licensing and Notification bundles.

## Validation messages

Symfony translates constraint messages in the `validators` domain, so the platform's are there,
under `solidworx_platform`:

```yaml
# translations/validators.de.yaml
solidworx_platform:
    password:
        mismatch: Die beiden Passwörter stimmen nicht überein.
```

Symfony itself has no messages in Bengali, Hindi or Korean. The platform supplies the ones its own
forms and login page show. For other constraints you use in those languages, add Symfony's message to
your own `validators` file, with the English text as the key:

```yaml
# translations/validators.ko.yaml
'This value should be positive.': '양수를 입력하세요.'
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

The text you pass to `EmailVerificationGateInterface::reason()` is placed inside a sentence of the
platform ("Please verify your email address before sending an invoice."), so translate it as well. Not
every language can use the same grammatical form there. French, Italian, Spanish, Portuguese, Dutch,
Indonesian, Vietnamese and Chinese need the plain verb (French `envoyer une facture`), the others a noun
phrase (German `Versand einer Rechnung`).

An email subject set in `platform.yaml` is translated in `messages` too. Leave it out to use the
platform's own subject.
