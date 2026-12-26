import { afterEach, beforeEach, describe, expect, jest, test } from 'bun:test';
import {
    KeysetPager,
    columnsFromState,
    configureGrid,
    installGridFeatures,
    stateFromColumns,
} from '../datagrid.js';

// The markup `Platform:DataGrid` renders, trimmed to what datagrid.js reads.
function grid(options, { keyset = false } = {}) {
    document.body.innerHTML = `
        <div class="swp-datagrid" data-datagrid-options='${JSON.stringify(options)}' data-datagrid-column-chooser-label="Columns">
            <div class="btn-group">
                <button type="button" class="btn active" aria-pressed="true" data-datagrid-density="comfortable">Comfortable</button>
                <button type="button" class="btn" aria-pressed="false" data-datagrid-density="compact">Compact</button>
            </div>
            <table></table>
            ${keyset ? pager() : ''}
        </div>`;

    return document.querySelector('table');
}

function pager() {
    return `
        <nav data-datagrid-pager hidden>
            <ul class="pagination">
                <li class="page-item"><button type="button" data-datagrid-page="prev" disabled>Previous</button></li>
                <li class="page-item"><button type="button" data-datagrid-page="next" disabled>Next</button></li>
            </ul>
        </nav>`;
}

function preInit(table, config, DataTable = {}) {
    table.dispatchEvent(new CustomEvent('datatables:pre-init', { detail: { config, DataTable } }));
}

const preferences = { url: '/datagrid/preferences/client', token: 'csrf-token', columns: null };

let requests;
const fetchStub = (url, init) => {
    requests.push({ url, init, body: JSON.parse(init.body) });

    return Promise.resolve(new Response(null, { status: 204 }));
};

beforeEach(() => {
    jest.useFakeTimers();
    requests = [];
});

afterEach(() => {
    jest.useRealTimers();
    document.body.innerHTML = '';
});

describe('column state', () => {
    test('only named columns are kept', () => {
        expect(columnsFromState({
            columns: [
                { name: '', visible: true },
                { name: 'companyName', visible: true },
                { name: 'notes', visible: false },
            ],
        })).toEqual({ companyName: true, notes: false });
    });

    test('nothing saved keeps the defaults', () => {
        expect(stateFromColumns(null)).toBeNull();
        expect(stateFromColumns({})).toBeNull();
    });

    test('saved columns restore by name', () => {
        expect(stateFromColumns({ notes: false }, 1000)).toEqual({ time: 1000, columns: [{ name: 'notes', visible: false }] });
    });
});

describe('saved column visibility', () => {
    test('the state the table starts with is not sent, a change is', async () => {
        const table = grid({ preferences });
        installGridFeatures(table, { fetch: fetchStub, matchMedia: () => ({ matches: false }) });

        const config = {};
        preInit(table, config);

        expect(config.stateSave).toBe(true);
        expect(config.stateLoadCallback()).toBeNull();

        config.stateSaveCallback({}, { columns: [{ name: 'notes', visible: true }] });
        config.stateSaveCallback({}, { columns: [{ name: 'notes', visible: true }] });
        jest.advanceTimersByTime(1000);
        expect(requests).toHaveLength(0);

        config.stateSaveCallback({}, { columns: [{ name: 'notes', visible: false }] });
        jest.advanceTimersByTime(1000);

        expect(requests).toHaveLength(1);
        expect(requests[0].url).toBe('/datagrid/preferences/client');
        expect(requests[0].init.headers['X-CSRF-Token']).toBe('csrf-token');
        expect(requests[0].init.headers['Content-Type']).toBe('application/json');
        expect(requests[0].body).toEqual({ columns: { notes: false } });
    });

    test('the saved columns are restored', () => {
        const table = grid({ preferences: { ...preferences, columns: { notes: false } } });
        installGridFeatures(table, { fetch: fetchStub, matchMedia: () => ({ matches: false }) });

        const config = {};
        preInit(table, config);

        expect(config.stateLoadCallback().columns).toEqual([{ name: 'notes', visible: false }]);
    });

    test('a grid without preferences keeps the state where DataTables keeps it', () => {
        const table = grid({ preferences: null });
        installGridFeatures(table, { fetch: fetchStub, matchMedia: () => ({ matches: false }) });

        const config = {};
        preInit(table, config);

        expect(config.stateSave).toBeUndefined();
    });
});

describe('density', () => {
    test('switching the density restyles the grid and saves it', () => {
        const table = grid({ preferences });
        installGridFeatures(table, { fetch: fetchStub, matchMedia: () => ({ matches: false }) });

        document.querySelector('[data-datagrid-density="compact"]').click();
        jest.advanceTimersByTime(1000);

        const wrapper = document.querySelector('.swp-datagrid');
        expect(wrapper.classList.contains('swp-datagrid-compact')).toBe(true);
        expect(document.querySelector('[data-datagrid-density="compact"]').getAttribute('aria-pressed')).toBe('true');
        expect(document.querySelector('[data-datagrid-density="comfortable"]').getAttribute('aria-pressed')).toBe('false');
        expect(requests.map((request) => request.body)).toEqual([{ density: 'compact' }]);
    });
});

describe('configuration', () => {
    const wrapper = () => document.createElement('div');

    test('the space bar selects the focused row when KeyTable is on', () => {
        const config = { keys: {}, select: { style: 'multi' } };
        configureGrid(config, {}, { options: {}, wrapper: wrapper(), save: null, smallScreen: false });

        expect(config.select.keys).toBe(true);
    });

    test('a keyset grid drops ordering and the native pager', () => {
        const config = { layout: { topStart: 'pageLength' } };
        configureGrid(config, {}, { options: { keyset: true }, wrapper: wrapper(), save: null, smallScreen: false });

        expect(config.ordering).toBe(false);
        expect(config.info).toBe(false);
        expect(config.layout).toEqual({ topStart: 'pageLength', bottomStart: null, bottomEnd: null });
    });

    test('a small screen lists the columns under each row', () => {
        const display = { childRowImmediate: () => {} };
        const config = { responsive: {} };
        const element = wrapper();

        configureGrid(config, { Responsive: { display } }, { options: { cardLayout: true }, wrapper: element, save: null, smallScreen: true });

        expect(config.responsive.details.display).toBe(display.childRowImmediate);
        expect(element.classList.contains('swp-datagrid-cards')).toBe(true);
    });

    test('a wide screen keeps the collapsed columns', () => {
        const config = { responsive: {} };
        configureGrid(config, { Responsive: { display: {} } }, { options: { cardLayout: true }, wrapper: wrapper(), save: null, smallScreen: false });

        expect(config.responsive).toEqual({});
    });
});

describe('keyset pager', () => {
    function setUp() {
        grid({}, { keyset: true });

        return {
            pager: new KeysetPager(document.querySelector('[data-datagrid-pager]')),
            nav: document.querySelector('[data-datagrid-pager]'),
            next: document.querySelector('[data-datagrid-page="next"]'),
            prev: document.querySelector('[data-datagrid-page="prev"]'),
        };
    }

    test('the buttons follow the cursors the server answers', () => {
        const { pager, nav, next, prev } = setUp();

        pager.update({ summaries: { _keyset: { next: 'n1', prev: null } } });

        expect(nav.hidden).toBe(false);
        expect(next.disabled).toBe(false);
        expect(prev.disabled).toBe(true);
    });

    test('the chosen cursor goes with the next request', () => {
        const { pager } = setUp();
        const first = { draw: 1, start: 0, length: 25, search: { value: '' } };

        pager.prepare(first);
        pager.update({ summaries: { _keyset: { next: 'n1', prev: null } } });

        expect(pager.go('prev')).toBe(false);
        expect(pager.go('next')).toBe(true);

        const second = { draw: 2, start: 0, length: 25, search: { value: '' } };
        pager.prepare(second);

        expect(second.keyset).toEqual({ cursor: 'n1', direction: 'next' });
    });

    test('the first click pages on when the pager missed the first request', () => {
        const { pager } = setUp();

        pager.update({ summaries: { _keyset: { next: 'n1', prev: null } } });
        pager.go('next');

        const second = { draw: 2, start: 0, length: 25, search: { value: '' } };
        pager.prepare(second);

        expect(second.keyset).toEqual({ cursor: 'n1', direction: 'next' });
    });

    test('a new search starts again from the first page', () => {
        const { pager } = setUp();

        pager.prepare({ draw: 1, length: 25, search: { value: '' } });
        pager.update({ summaries: { _keyset: { next: 'n1', prev: null } } });
        pager.go('next');

        const searched = { draw: 2, length: 25, search: { value: 'acme' } };
        pager.prepare(searched);

        expect(searched.keyset).toBeUndefined();
    });

    test('a grid with a single page hides the pager', () => {
        const { pager, nav } = setUp();

        pager.update({ summaries: { _keyset: { next: null, prev: null } } });

        expect(nav.hidden).toBe(true);
    });
});

test('a table rendered without the component is left alone', () => {
    document.body.innerHTML = '<table></table>';

    expect(installGridFeatures(document.querySelector('table'), { fetch: fetchStub })).toBe(false);
});
