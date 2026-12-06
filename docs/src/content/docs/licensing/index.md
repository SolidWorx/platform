---
title: "Licensing & add-ons"
description: "Sell add-ons through the licensing service, bound to the install or to a subject such as a template."
---

The licensing bundle lists add-ons on `/add-ons`, sends buyers to checkout and stores the keys they get back.

## Products

Declare each add-on under `platform.licensing.products`, keyed by entitlement:

```yaml
platform:
    licensing:
        products:
            remove_branding:
                feature: branding
                label: licensing.product.remove_branding.label
                description: licensing.product.remove_branding.description
            template_modern:
                scope: subject
                label: licensing.product.template_modern.label
                description: licensing.product.template_modern.description
```

`scope` is `install` (default) or `subject`:

- `install`: one purchase unlocks `feature` for the whole installation. It gets a card on `/add-ons`.
- `subject`: one purchase unlocks the entitlement for a single subject, for example one template. It has no card
  on `/add-ons`; the app sells it from its own page. A key bought this way shows under "other keys" on `/add-ons`,
  where it can still be removed.

## Subject resolver

Subject-scoped products need to know which subject is being bought. Implement `SubjectResolver` and register it
as a service; the bundle uses it when one exists:

```php
use SolidWorx\Platform\LicensingBundle\SubjectResolver;

final class TemplateSubjectResolver implements SubjectResolver
{
    public function current(): ?string
    {
        // The identifier of the subject the current request is about, or null.
    }
}
```

Buying a subject-scoped product returns 404 when there is no resolver or `current()` returns `null`.

## Buying from your own page

Post to the buy route from any page, with the CSRF token for `solidworx_licensing`:

```twig
<form method="post" action="{{ path('solidworx_licensing_buy', {entitlement: 'template_modern'}) }}">
    <input type="hidden" name="_token" value="{{ csrf_token('solidworx_licensing') }}">
    <input type="hidden" name="return_to" value="{{ path('app_settings') ~ '#design' }}">
    <button type="submit">Buy</button>
</form>
```

| Field       | Required | Meaning                                                                        |
|-------------|----------|--------------------------------------------------------------------------------|
| `_token`    | yes      | `csrf_token('solidworx_licensing')`                                            |
| `product`   | no       | Which of the entitlement's products to buy (for example monthly or yearly)     |
| `return_to` | no       | Local path to come back to after checkout, instead of `/add-ons`               |

`return_to` is only used when it starts with a single `/` and contains no backslash or control character. Anything
else, including absolute URLs, is ignored and the buyer returns to `/add-ons`.

The buy route refuses with an error message when the installation already stores the maximum number of keys (100).
