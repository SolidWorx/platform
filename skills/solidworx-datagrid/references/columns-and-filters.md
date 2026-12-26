# Columns and filters

Columns live in `Pentiminax\UX\DataTables\Column\`, filters in `Pentiminax\UX\DataTables\Filter\`. Both
start with `::new('name', ...)`; the name is the entity property unless `->field()` says otherwise.

## Column types

| Column | Use for | Useful methods |
|---|---|---|
| `TextColumn` | Strings | |
| `NumberColumn` | Integers, floats | `formatted()` |
| `MoneyColumn` | Amounts | `currency('EUR')`, `decimals(2)`; **assumes cents**, so add `storedAsCents(false)` when the field holds whole units |
| `DateColumn` | Dates and times | `format('Y-m-d H:i')` (default `Y-m-d`), `relative()` for "3 minutes ago" |
| `BooleanColumn` | Flags | `renderAsSwitch()` lets the user change it in place; needs a voter for `DT_EDIT_ROW` |
| `ChoiceColumn` | Backed enums, fixed values | `choices(Status::class)`, `renderAsBadges(['paid' => 'success'])` |
| `EmailColumn`, `UrlColumn` | Links | `UrlColumn` has `linkToRoute()` |
| `TemplateColumn` | A cell drawn by the app's Twig | `template('grid/_client.html.twig')` |

For an icon per value use the platform's column, which draws Tabler icons; the library's own
`IconColumn` draws a different set:

```php
use SolidWorx\Platform\DataGridBundle\Column\IconColumn;

IconColumn::new('status', 'Status')
    ->icons(['active' => 'tabler:circle-check', 'suspended' => 'tabler:circle-x'])
    ->fallbackIcon('tabler:help-circle');
```

Every column has `orderable()`, `searchable()`, `exportable()`, `visible()`, `permission()` and
`defaultContent('-')` for null values. In an array of choices, labels are the keys:
`choices(['Paid' => 'paid'])`.

Doctrine returns decimals as text, so Excel cannot add them up. To export real numbers, and keep the
currency in the table:

```php
MoneyColumn::new('total', 'Total (EUR)')->currency('EUR')->storedAsCents(false)
    ->formatValueUsing(static fn (mixed $value): ?float => $value === null ? null : (float) $value)
    ->customOption('formatted', false);
```

## Relations and computed values

- **A field of a related entity**: `->field('client.name')`. Display, search and sort follow it.
- **Shown one way, searched another**: `->searchField('client.name')`.
- **Search across several fields**: `->searchPredicate(fn (QueryBuilder $qb, string $alias, string $value, string $param): string => ...)`.
  Bind the value with `$qb->setParameter($param, ...)` and return the condition.
- **A computed column**: add it to the query with `addSelect('... AS HIDDEN total')` in
  `customizeQueryBuilder()` and sort with `->orderExpression('total')`. Mark it `searchable(false)` when
  no database field matches it.
- **A value that needs a query per row**: load the whole page at once in
  `projectPage(array $items): ?array` and return one item per input, in the same order. The export calls
  it once per batch. When it returns DTOs, use
  `#[AsDataTable(dataClass: ClientRow::class, entityClass: Client::class)]`.

## Automatic columns

A grid that declares no columns builds them from `#[DataTableColumn]` attributes on the entity or,
without those, from every readable mapped field whose name does not look like a secret (`password`,
`token`, `apiKey`, …). Only rely on the second for an entity where each field,
including ones added later, is fine to show and export. Otherwise declare the columns in the grid. Automatic columns also
show every `decimal` field as an amount in euros, so declare the ones that are something else.

## Filters

```php
$filters
    ->add(TextFilter::new('email')->label('Email'))
    ->add(ChoiceFilter::new('status')->label('Status')->options(InvoiceStatus::class)->multiple())
    ->add(EntityFilter::new('client')->label('Client')->entity(Client::class)->optionLabel('name'))
    ->add(TernaryFilter::new('enabled')->label('Enabled'))
    ->add(DateRangeFilter::new('issuedAt')->label('Issued'))
    ->add(NumberRangeFilter::new('total')->label('Total'));
```

- `->field('client.name')` filters on a related field.
- `->query(fn (QueryBuilder $qb, mixed $value, string $alias): void => ...)` replaces the condition; use
  it for a `CheckboxFilter`, such as "overdue only".
- An `EntityFilter` lists every entity. When a user may not know about all of them, limit the options
  with `->optionsQuery()`.
