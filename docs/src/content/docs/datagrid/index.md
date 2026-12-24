---
title: "Data grids"
description: "Render a Doctrine entity as a server-side, sortable, Tabler-styled table."
---

A data grid renders a Doctrine entity as a paginated, sortable, searchable
table, styled to match Tabler. It is built on
[`pentiminax/ux-datatables`](https://github.com/pentiminax/ux-datatables) 2.1
and adds the platform's defaults on top of it: Tabler styling, server-side
CSV and XLSX export, a permission every grid needs by default, columns read
from the Doctrine mapping, and grids you render by name.

The data grid is **off by default**. Turn it on in `platform.yaml`:

```yaml
datagrid:
  enabled: true
```

Then declare a grid and render it:

```php
use Pentiminax\UX\DataTables\Attribute\AsDataTable;
use SolidWorx\Platform\DataGridBundle\Grid\AbstractDataGrid;

#[AsDataTable(Client::class)]
final class ClientDataGrid extends AbstractDataGrid
{
}
```

```twig
<twig:Platform:DataGrid name="client" />
```

That is all: no controller, no route, no Ajax wiring. The columns come from
the `Client` entity's Doctrine mapping, the rows are fetched page by page from
the server, and only users who signed in during this session (`IS_AUTHENTICATED_FULLY`) can see the grid. Grids are container
services, so `ClientDataGrid` needs no constructor arguments and no manual
registration.

- [Defining grids](./grids.md): naming, the `#[AsDataTable]` attribute, the platform defaults, and the hooks that override them
- [Columns](./columns.md): the Doctrine column rules, `#[DataTableColumn]`, row actions and the Tabler icon column
- [Security](./security.md): the default permission, per-grid and per-action permissions, and tenant isolation
- [Customization](./customization.md): the full `datagrid:` configuration reference, the frontend, and where the Tabler styling lives

## What `enabled` registers

With `datagrid.enabled: true` the platform kernel registers
`SolidWorxPlatformDataGridBundle`, `Pentiminax\UX\DataTables\PentiminaxDataTablesBundle`
and Symfony's `StimulusBundle`, and imports the `/datatables/ajax/*` routes.
With it off, none of them is registered.

If Symfony Flex added `PentiminaxDataTablesBundle` to `config/bundles.php` and
created `config/routes/data_tables.yaml` when you installed the platform,
remove both: the kernel registers them itself when the grid is on.

## Out of scope

Mercure-based live updates (`#[AsDataTable(mercure: ...)]` upstream) are not
part of this integration. Nothing in the platform configures a Mercure hub for
grids, and using the option is unsupported.
