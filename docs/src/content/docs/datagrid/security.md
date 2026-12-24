---
title: "Security"
description: "Who can see a data grid, run its actions, and which rows it reads."
---

Grids have no controllers of your own to secure: the browser talks to the
`/datatables/ajax/*` routes `pentiminax/ux-datatables` registers. Upstream
checks four things on them, and the platform sets the defaults.

## Who can see a grid

Every table has a `permission()`. Upstream checks it when
`render_datatable()` (or `<twig:Platform:DataGrid>`) renders the table, and
again whenever an Ajax route resolves the table's token: the data, export,
edit, delete, detail and bulk routes. A user without it gets an
`AccessDeniedException`, so the page or the request answers 403 (or sends a
signed-out visitor to the login).

The platform gives every table `datagrid.security.default_permission`
(default `IS_AUTHENTICATED_FULLY`, see [Customization](./customization.md)).
A grid that calls `permission()` itself replaces it:

```php
use Override;
use Pentiminax\UX\DataTables\Model\DataTable;
use Symfony\Component\ExpressionLanguage\Expression;

#[Override]
public function configureDataTable(DataTable $table): DataTable
{
    return $table->permission('ROLE_ADMIN');
    // or: $table->permission(new Expression('is_granted("ROLE_ADMIN") and user.isVerified()'));
}
```

The attribute is voted on with the table as its subject, so a voter of your
own can decide per grid. The replacement is not added to the default: a grid
open to `PUBLIC_ACCESS` is open to signed-out visitors.

The table token in the page only says which grid a request is for. Because
the permission is checked on every route that resolves a token, a user who
holds the token of one grid cannot read another grid they are not allowed to
see.

## Columns, actions and rows

- `permission()` on a column hides the column, its values and its search and
  ordering from users without the attribute.
- `permission()` on a row or bulk action hides the action and refuses it on
  the server. Pass a subject resolver to decide per row:
  `->permission('CLIENT_EDIT', static fn (Client $client): Client => $client)`.
- Before an edit, delete, toggle or detail request touches a row, upstream
  checks the row is one the grid would show to this user (its *row scope*):
  the Doctrine provider runs the grid's query, `customizeQueryBuilder()`
  included, for that identifier. A row outside the scope answers 404.
- The edit, delete, toggle and bulk routes also check a CSRF token sent in the
  `X-CSRF-Token` header. CSRF proves the request came from your page; it says
  nothing about who may do what, which is what the checks above are for.

## Tenant isolation

With multi-tenancy on, the platform enables its Doctrine `TenantFilter` for
the tenant in scope on every main request, the Ajax routes included. The
grid's Doctrine provider queries through the same entity manager, so the
rows, the counts, the export, the row scope check and the "select all
matching" of a bulk action only see the current tenant's rows of every entity
implementing `TenantAwareInterface`. Nothing in the grid needs to filter by
tenant itself.

The filter does not cover a grid that reads rows another way: an
`ArrayDataProvider`, a custom provider, inline `rows`, or native SQL. Scope
those yourself.
