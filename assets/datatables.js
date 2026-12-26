// The DataTables.net packages the data grid loads, in the form `ux-datatables:install --style=bs5`
// writes. ux-datatables 2.x imports none of them itself: a table can only use a package registered
// here. Their stylesheets are part of scss/_datagrid.scss instead, so they go through the same
// PostCSS steps as the rest of the platform's CSS.
import { packageLoaders } from '@pentiminax/ux-datatables/dist/core.js';
import './datatables_bootstrap_modal.js';

packageLoaders
    .register('dataTables', () => import('datatables.net-bs5'), 'bs5')
    .register('buttons', () => import('datatables.net-buttons-bs5'), 'bs5')
    .register('columnControl', () => import('datatables.net-columncontrol-bs5'), 'bs5')
    .register('keyTable', () => import('datatables.net-keytable-bs5'), 'bs5')
    .register('responsive', () => import('datatables.net-responsive-bs5'), 'bs5')
    .register('select', () => import('datatables.net-select-bs5'), 'bs5')
    // Tabler bundles Bootstrap and exports its components, Modal included.
    .register('bootstrap', () => import('@tabler/core'));
