---
title: "Money"
description: "One float-free way to store, enter, format and serialise money: integer minor units plus an ISO 4217 currency, rounded HALF_EVEN."
---

The platform has one shared way to handle money, in every layer, without a `float` anywhere:

- **Database:** an integer number of minor units (`amount_minor BIGINT`) and an ISO 4217 code (`currency CHAR(3)`).
- **PHP:** `SolidWorx\Platform\PlatformBundle\Money\Money`, built on [`brick/money`](https://github.com/brick/money).
- **Forms:** `MoneyType` parses what a person types, in their locale, straight into minor units.
- **Templates:** the `|money` Twig filter.
- **JSON:** `{"amount_minor": 1050, "currency": "ZAR"}`.

There is nothing to enable. The embeddable, form type, Twig filter and normalizer are registered by the
bundle, and `ext-intl` is required.

## The `Money` value object

`Money` is immutable. It holds the amount as an `int` of minor units (1050 for 10.50 ZAR) and the currency code.

```php
use SolidWorx\Platform\PlatformBundle\Money\Money;

$price = Money::ofMinor(1050, 'ZAR');   // from minor units
$price = Money::of('10.50', 'ZAR');     // from a decimal string (floats are rejected by the type)
$price->getAmountMinor();               // 1050
$price->getAmount();                    // "10.50"
$price->getCurrency()->getMinorDigits(); // 2
```

Currencies use the number of digits ISO 4217 gives them, so `JPY` has 0 (`Money::of('1', 'JPY')` is 1 minor unit),
`ZAR` has 2 and `KWD` has 3. An unknown code throws an `InvalidArgumentException`.

### Rounding

Every operation that can produce a fraction of a minor unit rounds, and the default is **HALF_EVEN** (banker's
rounding): a tie goes to the even digit, so `2.345 ZAR` becomes `2.34` and `2.355 ZAR` becomes `2.36`. Pass a
`Brick\Math\RoundingMode` to change it, including `RoundingMode::Unnecessary` to throw instead of rounding.

```php
$price->multipliedBy('1.15');          // exact decimal strings or ints, never floats
$price->dividedBy(3);
$price->percentage('7.5');             // 7.5% of the amount
$price->plus($other)->minus($third);   // throws when the currencies differ
```

### Allocating without losing a cent

`allocate()` and `split()` hand out every minor unit; the parts always add up to the original and the remainder
goes to the first parts.

```php
Money::ofMinor(100, 'ZAR')->allocate(1, 1, 1);  // 0.34, 0.33, 0.33
Money::ofMinor(1000, 'KWD')->split(3);          // 1.000 -> 0.334, 0.333, 0.333
```

### Limits

The amount has to fit a 64-bit signed integer, because that is what `BIGINT` holds. Larger amounts throw an
`InvalidArgumentException` instead of being stored wrongly.

## Doctrine

`Money` is a Doctrine embeddable. The bundle registers its mapping, so embed it in any entity:

```php
use Doctrine\ORM\Mapping as ORM;
use SolidWorx\Platform\PlatformBundle\Money\Money;

#[ORM\Entity]
class Invoice
{
    #[ORM\Embedded(class: Money::class, columnPrefix: 'total_')]
    private Money $total;
}
```

This creates `total_amount_minor BIGINT` and `total_currency CHAR(3)`. Use `columnPrefix: false` to get plain
`amount_minor` and `currency` columns. It works the same on PostgreSQL, MySQL/MariaDB and SQLite, since it uses only
the portable `bigint` and fixed-length string types.

An embedded `Money` cannot be `null` (a Doctrine limit for embeddables). Model "no amount" as `Money::zero()`, or keep
the amount on a nullable related entity.

## Forms: `MoneyType`

```php
use SolidWorx\Platform\PlatformBundle\Money\Form\MoneyType;

$builder->add('price', MoneyType::class);                          // amount and a currency choice
$builder->add('price', MoneyType::class, ['currency' => 'ZAR']);   // fixed currency, amount only
```

| Option | Default | Meaning |
|--------|---------|---------|
| `currency` | `null` | Fix the currency. The currency field is then not rendered. |
| `currencies` | all ISO 4217 | The currencies offered, as codes. |
| `locale` | the request locale | The locale the amount is typed in. |
| `amount_attr` | `[]` | Extra attributes for the amount input. |

The amount is parsed from text into minor units with no float step:

- The decimal and grouping separators are the locale's: `1.234,50` in `de_DE`, `1,234.50` in `en_US`, `1 234,50`
  (any space, including non-breaking) in `fr_FR`.
- It is strict, because a guess silently changes an amount. `1.5` in `de_DE` is an error rather than 15, a grouping
  separator is only accepted before exactly three digits, and `$10` or `1e3` are errors.
- More decimals than the currency has (`1.234` USD, `1.5` JPY) is a validation error, not a rounding.
- An empty amount gives `null`.

Digits other than `0-9` (for example Arabic-Indic digits) are not accepted.

## Twig: `|money`

```twig
{{ invoice.total|money }}              {# the request locale: $1,234.50 #}
{{ invoice.total|money('de_DE') }}     {# 1.234,50 € #}
{{ invoice.total|money('en_US', true) }} {# $1,235 when the amount is whole #}
```

A `null` value renders an empty string. The same formatting is available in PHP as `MoneyFormatter::format()`.

## Serializer

`MoneyNormalizer` turns a `Money` into `{"amount_minor": 1050, "currency": "ZAR"}` and back. It is registered
automatically, so it applies to Money in any serialized object.

Reading is strict: `amount_minor` must be a JSON integer. A float (`10.5`, even `10.0`), a numeric string, a missing
or unknown key, or an unknown currency is a `NotNormalizableValueException`. Nothing is ever converted through a float.

## Differences from SolidInvoice's `MoneyBundle`

The semantics match: integer minor units, ISO 4217 subunits, HALF_EVEN rounding and locale-based formatting. These
differences are deliberate:

| | SolidInvoice | Platform |
|---|---|---|
| Library | `moneyphp/money` and `brick/math` | `brick/money` |
| Unknown currency | Falls back to 2 minor digits | Throws, so a typo cannot silently store a wrong amount |
| Form value | Converts to a `float` for the form view | Locale-formatted text, parsed exactly |
| Form input with too many decimals | Keeps the fraction | Validation error |
| Locale separators | Used for display only | Used to parse, strictly |
| JSON | Serialises a currency as a string, with no money object | `{amount_minor, currency}` object, integer only |
