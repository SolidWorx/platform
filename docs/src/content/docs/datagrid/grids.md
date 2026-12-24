---
title: "Defining grids"
description: "Declare a data grid class, name it, and override the platform defaults."
---

Every grid is a class extending
`SolidWorx\Platform\DataGridBundle\Grid\AbstractDataGrid`, which extends
upstream's `Pentiminax\UX\DataTables\Model\AbstractDataTable`. Everything
upstream documents for a table applies to a grid. `AbstractDataGrid` adds two
things: the grid can be rendered by name, and it builds its columns from the
Doctrine mapping when it declares none (see [Columns](./columns.md)).

Grids are container services, registered by autoconfiguration. A grid needs no
constructor arguments: the Doctrine column factory is injected through a
setter.

## The `#[AsDataTable]` attribute

`#[AsDataTable(Client::class)]` names the class the grid reads its rows from.
It is upstream's attribute; there is no platform `#[AsDataGrid]`. A table with
an entity class is served page by page from the server unless it calls
`serverSide(false)`.

```php
use Pentiminax\UX\DataTables\Attribute\AsDataTable;
use SolidWorx\Platform\DataGridBundle\Grid\AbstractDataGrid;

#[AsDataTable(Client::class)]
final class ClientDataGrid extends AbstractDataGrid
{
}
```

When the rows are DTOs built in `projectPage()`, pass the DTO as `dataClass`
and the entity as `entityClass`: `#[AsDataTable(dataClass: ClientRow::class, entityClass: Client::class)]`.

## Naming a grid

The name used in `<twig:Platform:DataGrid name="…" />` comes from the grid's
short class name: a trailing `DataGrid` or `Grid` is removed and the rest is
converted to `snake_case`.

| Class | Name |
|-------|------|
| `ClientDataGrid` | `client` |
| `ClientsDataGrid` | `clients` |
| `App\Grid\InvoiceGrid` | `invoice` |

Set a `NAME` constant when the derived name is not what you want, or when two
grids would resolve to the same name (the container fails to compile, naming
both classes):

```php
#[AsDataTable(Client::class)]
final class ClientDataGrid extends AbstractDataGrid
{
    public const string NAME = 'customers';
}
```

A grid is a regular upstream table, so you can also inject it and render it
with `{{ render_datatable(grid) }}`.

## The defaults every table gets

The platform applies its defaults to **every** table, grid or not, before the
table's own `configureDataTable()` runs. A table overrides any of them by
calling the same method itself.

| Default | Where it comes from |
|---------|---------------------|
| Bootstrap 5 style (`styleFramework`) | `data_tables.style_framework`, set to `bs5` |
| Page length and length menu | `datagrid.page_length`, `datagrid.length_menu` |
| Table CSS class | `datagrid.table_class` |
| Bootstrap 5 edit modal templates | `data_tables.edit_modal` |
| `permission()` | `datagrid.security.default_permission`, see [Security](./security.md) |
| Responsive extension | `datagrid.responsive` |
| Column control (order and search in the header) | `datagrid.column_control` |
| Server-side CSV and XLSX export buttons | `datagrid.export` |
| Column chooser button (`colvis`) | `datagrid.column_chooser` |
| KeyTable cell navigation | `datagrid.keyboard` |

The first four are written into the `data_tables` bundle configuration. The
others are applied by `DataGridDefaultsConfigurator`, an upstream
`DataTableDefaultsConfiguratorInterface` service.

```php
use Override;
use Pentiminax\UX\DataTables\Model\DataTable;

#[Override]
public function configureDataTable(DataTable $table): DataTable
{
    return $table
        ->pageLength(50)
        ->permission('ROLE_ADMIN');
}
```

## Grid options

`#[GridOptions]` sits next to `#[AsDataTable]` and sets what the platform adds
to one grid:

```php
use Pentiminax\UX\DataTables\Attribute\AsDataTable;
use SolidWorx\Platform\DataGridBundle\Attribute\GridOptions;
use SolidWorx\Platform\DataGridBundle\Grid\AbstractDataGrid;

#[AsDataTable(Client::class)]
#[GridOptions(sortable: ['companyName', 'createdAt'], maxSelection: 1000)]
final class ClientDataGrid extends AbstractDataGrid
{
}
```

| Option | Effect |
|--------|--------|
| `sortable: list<string>` | Only these columns can be sorted. Every other column the grid builds is made unsortable, and a request that orders by one is ignored on the server. Without it, every column keeps its own `orderable()` setting (the Doctrine columns are all sortable). |
| `keyset: array<string, 'asc'\|'desc'>` | Page the grid by keyset instead of by offset; see below. |
| `maxSelection: int` | The most rows one bulk action may change on this grid, replacing `datagrid.bulk.max_selection`. |

`sortable` applies to the columns `AbstractDataGrid` builds: the Doctrine
columns and `#[DataTableColumn]` attributes. A `configureColumns()` that
returns its own columns without calling the parent sets `orderable()` on them
itself. The list only ever takes sorting away: a column that is not
`orderable()` stays unsortable even when it is listed.

### Keyset pagination

Offset paging (`LIMIT 25 OFFSET 5000`) makes the database walk every skipped
row, and a row inserted meanwhile shifts every later page by one. A grid over
a large, growing table, such as sessions or events, can page by keyset
instead: each page continues after the last row of the previous one.

```php
#[AsDataTable(Session::class)]
#[GridOptions(keyset: ['startedAt' => 'desc'])]
final class SessionDataGrid extends AbstractDataGrid
{
}
```

The grid then reads `WHERE (started_at, id) < (:last_started_at, :last_id)
ORDER BY started_at DESC, id DESC`:

- The entity's identifier is added as the last key when you do not list it, so
  rows that start at the same moment keep a stable order and none repeats or
  goes missing between pages. List it yourself only as the last key.
- Every key must be a non-nullable column of the entity, and the identifier a
  single column. Index the keys together (`(started_at, id)`) for the query to
  be fast.
- The order is fixed: no column is sortable, and the grid shows previous and
  next buttons instead of page numbers and the "Showing 1 to 25 of N" line.
  The page length menu, search, column control, SearchBuilder and the filters
  of `configureFilters()` work as usual. Filters declared only with
  `#[DataTableFilter]` are refused (HTTP 400) rather than ignored; declare them
  in `configureFilters()`.
- `customizeQueryBuilder()` still scopes the rows, but a `GROUP BY` cannot be
  paged by keyset.
- Selecting every matching row and exporting work as on any other grid.

The browser sends the cursor back as `keyset[cursor]` and
`keyset[direction]` (`next` or `prev`) on the data request, and the response
carries the neighbouring cursors under `summaries._keyset`. A cursor holds the
key values of a row; it is not signed, because it can only move the page
within the rows the grid's query already allows.

## Hooks you can override

Every hook of upstream's `AbstractDataTable` is available. The `configure*()`
methods run once per table instance and their result is kept, so they must
not read the request, the user, the session or the locale. Put anything that
depends on the request in `permission()` or `customizeQueryBuilder()`.

- `configureColumns(): iterable` returns your columns. When it returns none,
  and no `#[DataTableColumn]` attribute declares any, the grid builds them
  from the Doctrine mapping.
- `configureDataTable(DataTable $table): DataTable` changes options,
  extensions and the permission.
- `configureActions(Actions $actions): Actions` declares row actions (edit,
  delete, detail, links). See [Columns](./columns.md).
- `configureBulkActions(BulkActions $actions): BulkActions` declares actions on
  the selected rows. Declaring one turns on row selection.
- `configureFilters(Filters $filters): Filters` declares the filters shown
  above the table.
- `customizeQueryBuilder(QueryBuilder $qb, DataTableRequest $request): QueryBuilder`
  changes the base query (joins, an extra `WHERE`) before search, ordering and
  paging are applied.
- `projectPage(array $items): ?array` turns a page of entities into the rows
  the columns read, without an N+1.
- `mapRow(mixed $row): array` changes the row sent to the browser. Call
  `parent::mapRow($row)` to keep the mapped columns.
- `createDataProvider(): ?DataProviderInterface` replaces where the rows come
  from. `AbstractDataGrid` uses it to build the keyset provider; call the
  parent unless you replace the provider entirely.

## Rendering the same grid twice

Upstream derives the table's DOM id from the grid's short class name, so two
copies of a grid on one page share an id. Give the second one its own:

```twig
<twig:Platform:DataGrid name="client" id="archived-clients" />
```
