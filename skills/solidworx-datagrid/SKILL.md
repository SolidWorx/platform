---
name: solidworx-datagrid
description: Builds and fixes data grids in a Symfony app on SolidWorx Platform - server-side, sortable, searchable tables of Doctrine entities on the DataGridBundle (AbstractDataGrid, #[AsDataTable], #[GridOptions], Platform:DataGrid, the datagrid section of platform.yaml, ux-datatables). Covers columns, filters, status badges, row and bulk actions, CSV/XLSX export, who may see a grid and which rows, keyset paging for huge tables, and saved columns and density. Use it whenever someone wants to list, browse, search, sort, filter, paginate or export records on a page (an invoice list, an admin user table, an audit log), select rows and act on them, or asks why a grid is empty, shows too much, answers 403, is slow on later pages or forgets hidden columns, even if they only say table or list. Do not use it for a short static table or the page around the grid (solidworx-ui), for setting up tenants (solidworx-multi-tenancy), or for the first install (solidworx-install).
license: MIT
compatibility: solidworx/platform 0.5+, PHP 8.4+, Symfony 8.1+, Doctrine ORM; the platform's Webpack Encore frontend.
---

# Data grids on SolidWorx Platform

A grid is one PHP class that names an entity, plus one Twig tag. The platform supplies the Ajax
routes, paging, search, sorting, export, CSRF checks and Tabler styling, so do not write a controller
that returns JSON, a paginator, an export action or DataTables JavaScript.

It is built on `pentiminax/ux-datatables` 2.1. Classes under `Pentiminax\UX\DataTables\` are that
library's; when you need a method this skill does not show, read
`vendor/pentiminax/ux-datatables/src/`, because examples for older versions found online do not work.

The two mistakes that matter most leak data, and neither raises an error:

- **A grid without declared columns shows every readable field of the entity**, in the page and in the
  export. Only fields named like a secret (`password`, `apiKey`, `backupCodes`) are left out; a `User`
  still shows roles, email and phone number. Declare the columns.
- **A grid shows every row to every signed-in user** until you give it a permission and scope its
  query. Hiding the page or the menu link does not protect the Ajax routes.

## 1. Inspect first

- `composer show solidworx/platform`, and that `vendor/solidworx/platform/src/Bundle/DataGrid/` exists.
  No platform: use `solidworx-install`. No such folder: the version is too old, so say so and stop.
- `platform.yaml` (or `.yml` / `.php`): a root-level `datagrid:` section, and
  `platform.multi_tenancy.enabled`.
- `src/` for classes extending `AbstractDataGrid`: follow their folder and naming.
- The entity: which fields may this audience see, and who owns a row? If neither the request nor the
  code (voters, existing queries, the detail page's access check) answers the second question, ask.
- The detail page's access rule. The grid must list exactly the rows that page would open.

## 2. Turn it on

```yaml
# platform.yaml: at the root, next to `platform:`, not inside it
datagrid:
  enabled: true
```

The kernel then registers the bundles and imports the routes. Remove what Symfony Flex may have added,
since it duplicates them:

- the `PentiminaxDataTablesBundle` line in `config/bundles.php`;
- `config/routes/data_tables.yaml`;
- the `@pentiminax/ux-datatables` block in `assets/controllers.json`. The platform registers that
  controller itself, with the Tabler theme. While this block is there the table stays empty, with
  `The "dataTables" package is not registered` in the browser console. Rebuild the assets after removing
  it, or tell the user to.

`bin/console debug:router | grep datatables` should list the `/datatables/ajax/*` routes once each.

## 3. Write the grid

This one lists each user's own invoices:

```php
<?php

declare(strict_types=1);

namespace App\Grid;

use App\Entity\Invoice;
use App\Enum\InvoiceStatus;
use Doctrine\ORM\QueryBuilder;
use Override;
use Pentiminax\UX\DataTables\Attribute\AsDataTable;
use Pentiminax\UX\DataTables\Column\ChoiceColumn;
use Pentiminax\UX\DataTables\Column\DateColumn;
use Pentiminax\UX\DataTables\Column\MoneyColumn;
use Pentiminax\UX\DataTables\Column\TextColumn;
use Pentiminax\UX\DataTables\DataTableRequest\DataTableRequest;
use Pentiminax\UX\DataTables\Filter\ChoiceFilter;
use Pentiminax\UX\DataTables\Filter\DateRangeFilter;
use Pentiminax\UX\DataTables\Model\Action;
use Pentiminax\UX\DataTables\Model\Actions;
use Pentiminax\UX\DataTables\Model\DataTable;
use Pentiminax\UX\DataTables\Model\Filters;
use SolidWorx\Platform\DataGridBundle\Grid\AbstractDataGrid;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Bundle\SecurityBundle\Security;

#[AsDataTable(Invoice::class)]
final class InvoiceDataGrid extends AbstractDataGrid
{
    public function __construct(
        private readonly Security $security,
    ) {
    }

    #[Override]
    public function configureColumns(): iterable
    {
        yield TextColumn::new('number', 'Number');
        // A related entity: display, search and sort all follow the path.
        yield TextColumn::new('client', 'Client')->field('client.name');
        yield ChoiceColumn::new('status', 'Status')
            ->choices(InvoiceStatus::class)
            ->renderAsBadges(['paid' => 'success', 'overdue' => 'danger']);
        // MoneyColumn assumes cents. This column holds euros.
        yield MoneyColumn::new('total', 'Total')->currency('EUR')->storedAsCents(false);
        yield DateColumn::new('issuedAt', 'Issued');
    }

    #[Override]
    public function configureDataTable(DataTable $table): DataTable
    {
        return $table->order([['name' => 'issuedAt', 'dir' => 'desc']]);
    }

    #[Override]
    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(ChoiceFilter::new('status')->label('Status')->options(InvoiceStatus::class))
            ->add(DateRangeFilter::new('issuedAt')->label('Issued'));
    }

    #[Override]
    public function configureActions(Actions $actions): Actions
    {
        return $actions->add(
            Action::new('show', 'View', 'btn btn-sm btn-ghost-secondary')
                ->linkToRoute('app_invoice_show', static fn (Invoice $invoice): array => ['id' => $invoice->getId()]),
        );
    }

    #[Override]
    protected function customizeQueryBuilder(QueryBuilder $qb, DataTableRequest $request): QueryBuilder
    {
        return $qb
            ->andWhere($qb->getRootAliases()[0] . '.owner = :owner')
            ->setParameter('owner', $this->security->getUser()?->getId(), UlidType::NAME);
    }
}
```

Render it by name in the page. The card's `body` slot has no padding, which a table needs:

```twig
<twig:Ui:Card title="{{ 'Invoices'|trans }}">
    <twig:block name="body">
        <twig:Platform:DataGrid name="invoice" />
    </twig:block>
</twig:Ui:Card>
```

- **Name**: the class name without `DataGrid` or `Grid`, in snake case (`LoginEventDataGrid` is
  `login_event`). Set `public const string NAME = '...'` when two grids would clash.
- **Use the tag, not `render_datatable()`**. Only the tag adds saved columns, the density switch, the
  keyset pager, keyboard selection and phone cards.
- **`configure*()` methods run once and are kept**, so they must not read the user, request, session or
  locale; the first visitor's answer would be served to everyone. Per-user logic goes in
  `customizeQueryBuilder()` or a `permission()`.
- **Pass the type when you compare a ULID or UUID.** Platform users have ULID ids.
  `setParameter('owner', $user)` or an id without its type compares text with binary: the grid is
  empty and nothing is logged. Use `$user->getId()` with `UlidType::NAME`.
- **`MoneyColumn` divides by 100 unless you call `storedAsCents(false)`**, in the table and the export.
  Check how the entity stores the amount, then compare one row with the database.
- Titles and filter labels are translated in the `messages` domain; action labels are not.

Other column types, filters, computed columns and DTO rows:
[references/columns-and-filters.md](references/columns-and-filters.md). Read it when a column is not a
plain field, a relation or an enum, or shows the wrong thing.

## 4. Decide who sees what

**The whole grid.** `$table->permission('ROLE_ADMIN')` in `configureDataTable()`. It is checked when the
page renders and on every Ajax route, export included. It **replaces** the default,
`IS_AUTHENTICATED_FULLY`, so `PUBLIC_ACCESS` really opens the grid to signed-out visitors.

That default asks for a login in this session. Someone returning through "remember me" gets sent to the
login page by any page with a grid. If that is not wanted, use `IS_AUTHENTICATED_REMEMBERED` for the
grid, or for all grids with `datagrid.security.default_permission`.

Protect the page as well (`#[IsGranted]` or `access_control`), or a user without the permission gets
an error page from the middle of the template.

**The rows.** Scope them in `customizeQueryBuilder()`. Counts, search, export, "select all matching" and
the check before a row is edited or deleted all use that query. With multi-tenancy on, entities that
implement `TenantAwareInterface` are already limited to the current tenant; add nothing for that.
Array providers and native SQL are not, so scope those yourself.

**A column.** `->permission('ROLE_ADMIN')` on the column removes its values from the response too.
`->visible(false)` only hides it: the value is still in the page and in the export.

## 5. Row and bulk actions

Put the rule about who may change which row in a voter, and point both actions at it:

```php
use Pentiminax\UX\DataTables\Security\Permission;

/** @extends Voter<string, User> */
final class MemberVoter extends Voter
{
    public const string DISABLE = 'MEMBER_DISABLE';

    public function __construct(
        private readonly AccessDecisionManagerInterface $decisions,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $subject instanceof User && in_array($attribute, [Permission::DT_DELETE_ROW, self::DISABLE], true);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();

        return $user instanceof User
            && $this->decisions->decide($token, ['ROLE_ADMIN'])
            && ! $subject->getId()->equals($user->getId());
    }
}
```

```php
use Pentiminax\UX\DataTables\Model\BulkAction;
use Pentiminax\UX\DataTables\Model\BulkActions;
use Pentiminax\UX\DataTables\Mutation\BulkActionContext;
use Pentiminax\UX\DataTables\Mutation\BulkRecords;

#[Override]
public function configureActions(Actions $actions): Actions
{
    return $actions->add(
        Action::delete('Delete', 'btn btn-sm btn-ghost-danger')
            ->askConfirmation('Delete')                       // the confirm button's label
            ->permission(Permission::DT_DELETE_ROW, static fn (User $user): User => $user),
    );
}

#[Override]
public function configureBulkActions(BulkActions $actions): BulkActions
{
    return $actions->add(
        BulkAction::new('disable', 'Disable')
            ->askConfirmation('Disable {count} members?', 'Disable')   // message, then the label
            ->permission(MemberVoter::DISABLE, static fn (User $user): User => $user)
            ->handler(static function (BulkRecords $records, BulkActionContext $context): void {
                foreach ($records as $user) {
                    if (! $user->isEnabled()) {
                        $context->skip();   // reported to the user as skipped
                        continue;
                    }
                    $user->setEnabled(false);
                }
            }),
    );
}
```

- **The built-in row actions need a voter, or they always answer 403**, even for an admin and even with
  a `permission()` on the action. The library asks about the entity itself: `DT_DELETE_ROW` for
  `Action::delete()`, `DT_EDIT_ROW` for `Action::edit()` and switch columns, `DT_VIEW_ROW_DETAILS` for
  `Action::detail()`. The button still shows, so only a real delete reveals it. Links and bulk actions
  do not need this.
- `permission()` with the subject resolver, as above, also takes the button away on rows the user may
  not touch. `displayIf()` only hides a button and enforces nothing.
- The handler receives entities and must not flush: rows are loaded, checked and flushed in chunks.
  `$records` can be iterated once. If a chunk fails, the earlier ones stay saved.
- `Action::delete()` removes the entity through Doctrine. Look for other entities that point at it: the
  delete fails, or leaves orphans on SQLite. If the app has a delete service or archives instead, link to the app's own route with `linkToRoute()`.
- `Action::edit()` builds a form from the grid's columns, without the app's form type. It suits simple
  fields; for anything else link to the app's edit page.
- One bulk action may change 5000 rows (`datagrid.bulk.max_selection`). A larger selection is refused,
  never cut short. Per grid: `#[GridOptions(maxSelection: 200)]`.

## 6. Large tables: keyset paging

For logs, events and sessions, later pages get slow and rows repeat while new ones arrive. Page by
keyset:

```php
use SolidWorx\Platform\DataGridBundle\Attribute\GridOptions;

#[AsDataTable(LoginEvent::class)]
#[GridOptions(keyset: ['occurredAt' => 'desc'])]
final class LoginEventDataGrid extends AbstractDataGrid
```

- Tell the user what it costs: the order is fixed, and previous/next buttons replace the page numbers
  and the total. If people need to sort by any column, keep normal paging and limit sorting to indexed
  columns with `#[GridOptions(sortable: ['occurredAt', 'email'])]`.
- Every key is a non-nullable column of the entity, and the id a single column. The id is added as the
  last key for you.
- Add the index, or it is no faster: `#[ORM\Index(columns: ['occurred_at', 'id'])]` on the entity, then
  a migration.
- Every page still runs two `COUNT` queries for totals the grid does not show, and an export first loads
  every matching id. With millions of rows, tell the user, and suggest filtering before an export.
- Declare filters in `configureFilters()`. `#[DataTableFilter]` attributes answer 400 on a keyset grid.
- `customizeQueryBuilder()` may not add a `GROUP BY`.

## 7. Settings for every grid

All keys are optional and sit under `datagrid:` in `platform.yaml`:

| Key | Default | Effect |
|---|---|---|
| `page_length`, `length_menu` | `25`, `[10, 25, 50, 100]` | The first must be in the second |
| `preferences.enabled` | `false` | Saves each user's hidden columns and row density, and shows the density switch. The user class must implement `UserPreferencesAwareInterface`; the platform's `User` does |
| `density` | `comfortable` | Or `compact`, as the starting density |
| `export.enabled`, `export.formats` | `true`, `[csv, xlsx]` | Export buttons on every grid |
| `column_chooser`, `column_control` | `true` | The "Columns" button; sort and search in the header |
| `responsive`, `card_layout`, `keyboard` | `true` | Phone layout, cards under 576px, arrow keys |
| `security.default_permission` | `IS_AUTHENTICATED_FULLY` | See section 4 |
| `bulk.max_selection` | `5000` | See section 5 |

Export is on by default and exports every matching row. For sensitive data, turn it off for one grid
with `$table->buttons([])` in `configureDataTable()`; this also removes the column chooser.

Do not style the grid with CSS of your own; it already follows Tabler and dark mode.

## 8. Test it

Extend `Pentiminax\UX\DataTables\Test\DataTableTestCase` (a `WebTestCase`). It sends the request the
browser would, through the firewall and the query:

```php
$client = static::createClient();
$client->loginUser($anna);

$this->dataTable(InvoiceDataGrid::class)->length(100)->fetch()->assertRecordsTotal(40);
$this->dataTable(InvoiceDataGrid::class)->search('Acme')->orderBy('client')->fetch()->assertRecordsFiltered(10);
```

For a user who may not see the grid, the helper throws `AccessDeniedException` instead of returning a
403, so use `expectException()`. Test the row scope with two users: a count above zero for one proves
the parameter type is right, and it catches the empty-grid mistake that no error reports.

## Troubleshooting

| Symptom | Cause and fix |
|---|---|
| The grid is empty, no error | A ULID or UUID parameter without its type (section 3), or a tenant-aware entity with no tenant in scope. |
| `UnknownDataGridException` | The name does not match the class (section 3), or the class is excluded from `services.yaml`. |
| The page redirects to login although the user is signed in | A "remember me" session and `IS_AUTHENTICATED_FULLY` (section 4). |
| Unknown `Platform:DataGrid` component, or no `datatables` service | `datagrid.enabled` is off, or nested inside `platform:`. |
| The table stays empty in the browser, but the data request in a test returns rows | The `@pentiminax/ux-datatables` block in `controllers.json` (section 2), or assets older than the platform. Fix, rebuild, check the browser console. |
| Delete or edit answers 403 for everyone | No voter for `DT_DELETE_ROW` or `DT_EDIT_ROW` (section 5). |
| Amounts are 100 times too small | `->storedAsCents(false)` (section 3). |
| A relation column is missing | Automatic columns skip relations that are not `Stringable`. Declare it with `->field('client.name')`. |
| A date column shows no time | `->format('Y-m-d H:i')`; the default is the date only. |
| Hidden columns come back on reload | `preferences.enabled` is off, or the page uses `render_datatable()`. |
| Two copies of a grid on one page misbehave | Give the second an id: `<twig:Platform:DataGrid name="client" id="archived-clients" />`. |

## Before you say it is done

1. `cache:clear`, `lint:container` and `lint:twig templates` pass, and the `/datatables/ajax/*` routes
   exist once.
2. Columns are declared, and none holds a secret or an internal field the audience should not see.
3. The grid's `permission()` and the page's access rule agree, and the rows match what the detail page
   allows.
4. The rows were fetched as two different users, through a test or the browser, and the counts were
   checked against the database.
5. Each row and bulk action was executed once, by a user who may and on a row they may not touch.
6. A keyset grid has its index, and the user knows about the fixed order.
