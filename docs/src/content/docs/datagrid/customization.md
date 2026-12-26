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

  # Add a "Columns" button that shows and hides columns.
  # Default: true
  column_chooser: true

  # Move between cells with the arrow keys (KeyTable). On a grid with bulk
  # actions, the space bar selects the focused row.
  # Default: true
  keyboard: true

  # Below 576px, list the columns that do not fit under each row, label and
  # value, so the row reads as a card. Needs responsive.
  # Default: true
  card_layout: true

  # Row density a grid starts with: comfortable or compact.
  # Default: comfortable
  density: comfortable

  preferences:
    # Save each user's column visibility and row density per grid, in the
    # user's preferences, and show a density switch above every grid.
    # Adds POST /datagrid/preferences/{grid}; see the Security page.
    # Default: false
    enabled: false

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

  bulk:
    # The most rows one bulk action may change. A larger selection is refused
    # with a message, never truncated. A grid overrides it with
    # #[GridOptions(maxSelection: ...)].
    # Default: 5000
    max_selection: 5000
```

The container refuses a `page_length` that is not in `length_menu`, an empty
`default_permission`, an export format other than `csv` and `xlsx`, a
`density` other than `comfortable` and `compact`, and a `max_selection` below 1.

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
| `density('comfortable'\|'compact')` | `density` |
| `preferences(bool $enabled = true)` | `preferences.enabled` |
| `maxBulkSelection(int)` | `bulk.max_selection` |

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

`build()` only writes the keys you set. `responsive`, `column_control`,
`column_chooser`, `keyboard`, `card_layout` and `export.enabled` have no
builder method; set them in the array.

## Saved columns and density

With `preferences.enabled`, a signed-in user's choices follow them to every
device:

- hiding or showing a column with the column chooser (or ColumnControl) is
  saved for that grid;
- the density switch above the grid saves `comfortable` or `compact`, and the
  grid renders with it on the next visit.

The values live in the user's preferences JSON (`UserPreferencesAwareInterface`,
which the platform's mapped `User` implements) under the `datagrid` key, then
the grid name: `{"datagrid": {"client": {"columns": {"notes": false}, "density":
"compact"}}}`. Do not register a preference of your own named `datagrid`. A
user class that does not implement the interface keeps the grid defaults and
sees no density switch. To keep the values elsewhere, alias
`SolidWorx\Platform\DataGridBundle\Preferences\GridPreferenceStorageInterface`
to a service of your own.

Without `preferences.enabled` the density is `datagrid.density` for everyone,
and DataTables keeps no column state.

## Frontend

The platform's frontend package depends on `@pentiminax/ux-datatables` from
npm. `assets/datatables.js` registers the DataTables packages a grid can use:
the Bootstrap 5 core, buttons, column control, KeyTable, responsive and select,
and Tabler's Bootstrap for the edit modal. ux-datatables 2 loads only packages that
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

The platform's controller extends upstream's and hooks `assets/datagrid.js`
onto the table before DataTables builds it (upstream's `datatables:pre-init`
event). It reads the options `<twig:Platform:DataGrid>` writes on the wrapper
around the table, and handles the saved column state, the density switch, the
keyset pager, keyboard row selection and the card layout. A table rendered
with `render_datatable()` alone has no wrapper and gets none of them.

The card layout is chosen when the table is built, from the width of the
screen at that moment; rotating a phone does not switch it.

## Styling

`assets/scss/_datagrid.scss` imports the DataTables Bootstrap 5 theme, the
stylesheets of the extensions above and ux-datatables' filter and bulk action
bar styles, and adjusts them for Tabler:

- the filter and bulk bars take their colours, borders and radii from
  Tabler's custom properties, so they follow the light and dark theme;
- the double border and padding from Tabler's `.card-table` and DataTables'
  `dt-container` wrapper are removed;
- the sort indicators use Tabler's muted colour;
- the bulk action band lines up with the card's padding, and its menu opens
  towards the end of the line in both writing directions;
- KeyTable's focus outline uses Tabler's primary colour;
- `.swp-datagrid-compact` gives the cells the vertical padding of Bootstrap's
  `.table-sm`, and `.swp-datagrid-cards` lays the Responsive details out as
  label and value pairs;
- `.swp-datagrid-toolbar` and `.swp-datagrid-pager` place the density switch
  and the keyset pager, at the end of the line.

It has no rules for the length menu `<select>` or the search `<input>`:
DataTables' Bootstrap 5 integration already gives them Bootstrap's
`form-select` and `form-control` classes, which handle dark mode and Tabler's
focus ring. Do not add rules for them.
