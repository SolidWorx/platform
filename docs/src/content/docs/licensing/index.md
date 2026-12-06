---
title: "Licensing & add-ons"
description: "Sell add-ons through the licensing service, bound to the install or to a subject such as a company."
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
- `subject`: one purchase unlocks the entitlement for a single subject: what the licence is bound to, for example
  one company or workspace (the product, for example a template, is the entitlement). It has no card
  on `/add-ons`; the app sells it from its own page. A key bought this way shows under "other keys" on `/add-ons`,
  where it can still be removed.

## Subject resolver

Subject-scoped products need to know which subject (company, workspace, …) they are being bought for. Implement
`SubjectResolver` and register it as a service; the bundle uses it when one exists:

```php
use SolidWorx\Platform\LicensingBundle\SubjectResolver;

final class CompanySubjectResolver implements SubjectResolver
{
    public function current(): ?string
    {
        // The identifier of the company the current request is about, or null.
    }
}
```

Buying a subject-scoped product returns 404 when there is no resolver or `current()` returns `null`.

## Checking a subject-scoped entitlement

`Entitlements::has()` answers for install-scoped products. For a subject-scoped one, ask for the subject:

```php
$entitlements->hasFor('template_modern', $companyId); // true once this company owns the template
```

The token grants it as `<entitlement>@<subject>` (for example `template_modern@01J9ZQ…`); `hasFor()` builds that
name and returns `false` for an empty subject.

## Buying from your own page

Post to the buy route from any page, with the CSRF token for `solidworx_licensing`:

```twig
<form method="post" action="{{ path('solidworx_licensing_buy', {entitlement: 'template_modern'}) }}">
    <input type="hidden" name="_token" value="{{ csrf_token('solidworx_licensing') }}">
    <input type="hidden" name="return_to" value="{{ path('app_settings') ~ '#design' }}">
    <input type="hidden" name="subject" value="{{ company.id }}">
    <button type="submit">Buy</button>
</form>
```

| Field       | Required | Meaning                                                                        |
|-------------|----------|--------------------------------------------------------------------------------|
| `_token`    | yes      | `csrf_token('solidworx_licensing')`                                            |
| `product`   | no       | Which of the entitlement's products to buy (for example monthly or yearly)     |
| `return_to` | no       | Local path to come back to after checkout, instead of `/add-ons`               |
| `subject`   | no       | The subject the page showed; refused if it is no longer `current()`            |

`return_to` is only used when it starts with a single `/` and contains no backslash or control character. Anything
else, including absolute URLs, is ignored and the buyer returns to `/add-ons`.

When `subject` is posted for a subject-scoped product and differs from `SubjectResolver::current()` (the user
switched company in another tab), the route starts no checkout and returns to `return_to` with a warning, so the key
cannot bind to a subject the buyer did not see. Without the field, the current subject is used.

The buy route refuses with an error message when the installation already stores the maximum number of keys (100).
