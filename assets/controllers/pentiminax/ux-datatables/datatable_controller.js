/* stimulusFetch: 'lazy' */

// Registers ux-datatables' controller under the identifier render_datatable() puts on the table,
// `pentiminax--ux-datatables--datatable`, which this file's path produces. Lazy, so a page
// without a grid never downloads DataTables.
//
// It extends upstream's controller only to hook the platform's grid features (datagrid.js) onto
// the table before upstream builds it, so they see its `pre-init` event.
import '../../../datatables.js';
import DataTableController from '@pentiminax/ux-datatables';
import { installGridFeatures } from '../../../datagrid.js';

export default class extends DataTableController {
    connect() {
        installGridFeatures(this.element);

        return super.connect();
    }
}
