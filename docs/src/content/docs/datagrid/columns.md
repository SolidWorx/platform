---
title: "Columns"
description: "Columns from the Doctrine mapping or #[DataTableColumn], row actions, and the Tabler icon column."
---

A grid takes its columns from the first of these that declares any:

1. `configureColumns()` on the grid.
2. `#[DataTableColumn]` attributes, on the grid class or on the members of the
   class named by `#[AsDataTable]` (upstream).
3. API Platform metadata, when the grid opts into it (upstream).
4. The entity's Doctrine mapping (the platform's `DoctrineColumnFactory`).

Upstream stops at step 3, so without the last step a plain Doctrine entity
would render no columns at all.

```php
use Pentiminax\UX\DataTables\Attribute\DataTableColumn;
use Pentiminax\UX\DataTables\Column\DateColumn;

final class Client
{
    #[DataTableColumn(options: ['title' => 'client.company_name'])]
    private string $companyName = '';

    #[DataTableColumn(type: DateColumn::class, options: ['orderable' => true])]
    private DateTimeImmutable $createdAt;
}
```

Upstream translates column titles in the default `messages` domain when it
renders the table, so a title can be a translation key of your application.

## Columns from the Doctrine mapping

Each mapped field becomes a column, chosen by its Doctrine type:

| Doctrine type | Column |
|---------------|--------|
| `boolean` | `BooleanColumn` |
| `integer`, `smallint`, `bigint`, `float` | `NumberColumn` |
| `decimal` | `MoneyColumn`, read as whole units (`storedAsCents(false)`) and shown in euros |
| any type whose property holds a `DateTimeInterface` | `DateColumn` |
| anything else (`string`, `text`, `json`, …) | `TextColumn` |

The date rule reads the property's PHP type, so DBAL's mutable and immutable
date types, and the platform's UTC date type, all become date columns.

- **A field with no public reader is skipped.** Values are read through the
  property accessor, so a field without a public `get<Field>()`,
  `is<Field>()`, `has<Field>()` or property would be `null` on every row.
- **A field named like a secret is skipped**: a name containing `password`,
  `secret`, `token`, `credential`, `apiKey`, `backupCode` and the like. A
  column's value is sent to the browser and exported, even when the column is
  hidden. The rule only knows names, so declare the columns yourself for an
  entity that holds anything not every user of the grid may read.
- **A to-many association is skipped.** A collection cannot be ordered or
  searched in one SQL statement.
- **A to-one association is skipped unless its target implements `Stringable`.**
- **The identifier is shown and orderable, but not searchable.** A substring
  match on an id rarely finds what the user meant.

Column titles are humanized from the property name (`companyName` becomes
"Company Name") and go through the translator like any other title.

## Row actions

Row actions are upstream's `configureActions()`. Upstream renders the
buttons, checks each action's `permission()` per row, checks the row is in
the grid's scope before it edits or deletes it, and sends the CSRF token.

```php
use Override;
use Pentiminax\UX\DataTables\Enum\Icon;
use Pentiminax\UX\DataTables\Model\Action;
use Pentiminax\UX\DataTables\Model\Actions;
use Pentiminax\UX\DataTables\Security\Permission;

#[Override]
public function configureActions(Actions $actions): Actions
{
    return $actions
        ->add(Action::new('show', 'View', 'btn btn-sm btn-ghost-secondary')
            ->linkToRoute('app_client_show', static fn (Client $client): array => ['id' => $client->getId()]))
        ->add(Action::edit('Edit', 'btn btn-sm btn-ghost-secondary')->icon(Icon::Pencil))
        ->add(Action::delete('Delete', 'btn btn-sm btn-ghost-danger')
            // The label of the confirm button in the confirmation dialog.
            ->askConfirmation('Delete')
            ->permission(Permission::DT_DELETE_ROW, static fn (Client $client): Client => $client));
}
```

`Action::delete()` and `Action::edit()` answer 403 for everyone until a voter
grants `Permission::DT_DELETE_ROW` or `Permission::DT_EDIT_ROW` on the entity.
Upstream checks that attribute on the server whatever the action's own
`permission()` says; passing the same attribute to `permission()`, as above,
also hides the button on the rows it would refuse.

```php
use App\Entity\Client;
use Override;
use Pentiminax\UX\DataTables\Security\Permission;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

final class ClientRowVoter extends Voter
{
    public function __construct(
        private readonly AccessDecisionManagerInterface $decisions,
    ) {
    }

    #[Override]
    protected function supports(string $attribute, mixed $subject): bool
    {
        return $subject instanceof Client
            && in_array($attribute, [Permission::DT_EDIT_ROW, Permission::DT_DELETE_ROW], true);
    }

    #[Override]
    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        return $this->decisions->decide($token, ['ROLE_ADMIN']);
    }
}
```

Upstream renders action labels as given: it does not pass them through the
translator. `configureActions()` runs once per table, not per request, so it
cannot translate them for the user's locale either. Keep that in mind for an
application with more than one language.

`Action::icon()` takes a CSS class string or a Lucide `Icon` case; Lucide
icons need the `lucide` package registered in `assets/datatables.js`, which the
platform does not do. For Tabler icons in a cell, use the `IconColumn` below.

## `IconColumn`

`SolidWorx\Platform\DataGridBundle\Column\IconColumn` renders one Tabler icon
per cell, chosen by the cell's value, through `ux_icon()`, so it matches the
rest of the UI. Upstream's own `IconColumn` draws Lucide icons in the browser.

```php
use SolidWorx\Platform\DataGridBundle\Column\IconColumn;

IconColumn::new('status', 'client.status')
    ->icons(['active' => 'tabler:circle-check', 'suspended' => 'tabler:circle-x'])
    ->fallbackIcon('tabler:help-circle');
```

`icons()` maps a cell value to a `ux_icon()` name. `fallbackIcon()` is used
when the value matches no entry; `null` renders nothing for an unmapped value.
The column is neither searchable nor orderable.
