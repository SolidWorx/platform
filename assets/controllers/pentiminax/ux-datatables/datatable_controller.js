/* stimulusFetch: 'lazy' */

// Registers ux-datatables' controller under the identifier render_datatable() puts on the table,
// `pentiminax--ux-datatables--datatable`, which this file's path produces. Lazy, so a page
// without a grid never downloads DataTables.
import '../../../datatables.js';

export { default } from '@pentiminax/ux-datatables';
