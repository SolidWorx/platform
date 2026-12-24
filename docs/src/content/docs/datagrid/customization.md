---
title: "Customization"
description: "The datagrid configuration reference, the frontend, and where the styling lives."
---

## Configuration reference

`datagrid:` is a top-level section of `platform.yaml`, next to `platform:`,
not inside it. Every key is optional.

```yaml
datagrid:
  # Register the data grid bundle, pentiminax/ux-datatables and the
  # /datatables/ajax/* routes.
  # Default: false
  enabled: true

  # Rows shown per page. Must be one of length_menu.
  # Default: 25
  page_length: 25

  # Page sizes offered to the user.
  # Default: [10, 25, 50, 100]
  length_menu: [10, 25, 50, 100]

  # Collapse overflowing columns into an expandable child row on narrow screens.
  # Default: true
  responsive: true

  # Show per-column ordering and search controls in the header.
  # Default: true
  column_control: true

  # CSS classes of every rendered <table> element.
  # Default: 'table table-vcenter card-table'
  table_class: 'table table-vcenter card-table'

  security:
    # Attribute (a role or a voter attribute) a user needs to render a table
    # and to reach its Ajax routes, unless the table calls permission() itself.
    # See the Security page.
    # Default: 'IS_AUTHENTICATED_FULLY'
    default_permission: 'IS_AUTHENTICATED_FULLY'

  export:
    # Add server-side export buttons to every table.
    # Default: true
    enabled: true

    # Export formats offered: csv, xlsx or both.
    # Default: ['csv', 'xlsx']
    formats: ['csv', 'xlsx']
```

The container refuses a `page_length` that is not in `length_menu`, an empty
`default_permission`, and an export format other than `csv` and `xlsx`.

Anything else is upstream's `data_tables:` configuration, in
`config/packages/data_tables.yaml`, for example `max_page_length` (default
`1000`, the largest page the Ajax route serves). The platform prepends its
values to that section, so your own file wins.

## The PHP builder

`DataGridConfigBuilder` builds the same array for a `platform.php`
configuration:

| Method | Sets |
|--------|------|
| `enabled(bool $enabled = true)` | `enabled` |
| `pageLength(int)` | `page_length` |
| `lengthMenu(list<int>)` | `length_menu` |
| `tableClass(string)` | `table_class` |
| `defaultPermission(string)` | `security.default_permission` |
| `exportFormats(list<'csv'\|'xlsx'>)` | `export.formats` |

```php
use SolidWorx\Platform\DataGridBundle\Config\Builder\DataGridConfigBuilder;

return [
    'datagrid' => DataGridConfigBuilder::create()
        ->enabled()
        ->pageLength(50)
        ->defaultPermission('ROLE_ADMIN')
        ->build(),
];
```

`build()` only writes the keys you set. `responsive`, `column_control` and
`export.enabled` have no builder method; set them in the array.

## Frontend

The platform's frontend package depends on `@pentiminax/ux-datatables` from
npm. `assets/datatables.js` registers the DataTables packages a grid can use:
the Bootstrap 5 core, buttons, column control, responsive and select, and
Tabler's Bootstrap for the edit modal. ux-datatables 2 loads only packages that
are registered, so an extension that is not in that file (for example
`fixedHeader` or `rowGroup`) needs its package installed and a line of your
own:

```js
import { packageLoaders } from '@pentiminax/ux-datatables/dist/core.js';

packageLoaders.register('fixedHeader', () => import('datatables.net-fixedheader-bs5'), 'bs5');
```

The Stimulus controller is lazy: a page without a grid does not download
DataTables. Do not also enable ux-datatables' own `datatable` controller in
your `controllers.json`: the platform already registers it under the same
identifier.

## Styling

`assets/scss/_datagrid.scss` imports the DataTables Bootstrap 5 theme, the
stylesheets of the extensions above and ux-datatables' filter and bulk action
bar styles, and adjusts them for Tabler:

- the filter and bulk bars take their colours, borders and radii from
  Tabler's custom properties, so they follow the light and dark theme;
- the double border and padding from Tabler's `.card-table` and DataTables'
  `dt-container` wrapper are removed;
- the sort indicators use Tabler's muted colour.

It has no rules for the length menu `<select>` or the search `<input>`:
DataTables' Bootstrap 5 integration already gives them Bootstrap's
`form-select` and `form-control` classes, which handle dark mode and Tabler's
focus ring. Do not add rules for them.
