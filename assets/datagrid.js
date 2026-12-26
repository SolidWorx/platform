// What the platform adds to a ux-datatables table rendered by <twig:Platform:DataGrid>: saved
// column visibility, the density switch, keyset paging, keyboard row selection and the card
// layout on small screens. The wrapper the component renders around the table carries the
// options (`data-datagrid-options`), the translated labels and the controls; a table rendered
// with render_datatable() alone has no wrapper and is left as it is.

export const SMALL_SCREEN = '(max-width: 575.98px)';

const SAVE_DELAY = 400;

export function readOptions(wrapper) {
    try {
        const options = JSON.parse(wrapper?.dataset.datagridOptions ?? 'null');

        return options !== null && typeof options === 'object' ? options : {};
    } catch {
        return {};
    }
}

/**
 * Column visibility in a DataTables state, by column name. A column without a name, such as the
 * selection checkbox, is left out: there is nothing to match it with on the next page load.
 */
export function columnsFromState(state) {
    const columns = {};

    for (const column of state?.columns ?? []) {
        if (typeof column?.name === 'string' && column.name !== '' && typeof column.visible === 'boolean') {
            columns[column.name] = column.visible;
        }
    }

    return columns;
}

/**
 * A DataTables state restoring only the saved column visibility, or null to keep the defaults.
 * DataTables matches the columns by name, so a column added since is shown and one removed is
 * ignored.
 */
export function stateFromColumns(columns, now = Date.now()) {
    if (columns === null || typeof columns !== 'object' || Object.keys(columns).length === 0) {
        return null;
    }

    return {
        time: now,
        columns: Object.entries(columns).map(([name, visible]) => ({ name, visible })),
    };
}

/**
 * Sends preference changes to the grid's endpoint, a moment after the last one, merged.
 */
export function createSaver(preferences, fetchImpl, delay = SAVE_DELAY) {
    let pending = {};
    let timer = null;

    const flush = () => {
        const body = pending;
        pending = {};
        timer = null;

        return Promise.resolve(fetchImpl(preferences.url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-Token': preferences.token,
            },
            body: JSON.stringify(body),
        })).catch(() => {
            // A preference that did not save is not worth interrupting the user for.
        });
    };

    return (changes) => {
        Object.assign(pending, changes);
        clearTimeout(timer);
        timer = setTimeout(flush, delay);
    };
}

export function applyDensity(wrapper, density) {
    wrapper.classList.toggle('swp-datagrid-compact', density === 'compact');

    for (const button of wrapper.querySelectorAll('[data-datagrid-density]')) {
        const active = button.dataset.datagridDensity === density;
        button.classList.toggle('active', active);
        button.setAttribute('aria-pressed', String(active));
    }
}

/**
 * The parts of a data request that pick the rows. A cursor only applies while they stay the
 * same; a new search, filter or page length starts again from the first page.
 */
function requestSignature(data) {
    const rest = { ...data };

    delete rest.draw;
    delete rest.start;
    delete rest.keyset;

    return JSON.stringify(rest);
}

/**
 * Drives the previous and next buttons of a keyset grid from the cursors the server answers
 * under `summaries._keyset`, and sends the chosen cursor with the next data request.
 */
export class KeysetPager {
    #nav;
    #buttons;
    #cursors = { next: null, prev: null };
    #requested = null;
    #signature = null;

    constructor(nav) {
        this.#nav = nav;
        this.#buttons = {
            prev: nav?.querySelector('[data-datagrid-page="prev"]') ?? null,
            next: nav?.querySelector('[data-datagrid-page="next"]') ?? null,
        };
    }

    attach(table) {
        table.on('preXhr.dt', (event, settings, data) => this.prepare(data));
        table.on('xhr.dt', (event, settings, json) => this.update(json));

        for (const [direction, button] of Object.entries(this.#buttons)) {
            button?.addEventListener('click', () => {
                if (this.go(direction)) {
                    table.ajax.reload(null, false);
                }
            });
        }
    }

    /**
     * Adds the chosen cursor to a data request, unless the request now asks for other rows.
     */
    prepare(data) {
        const signature = requestSignature(data);

        // The table sends its first request before the pager is attached, so there may be no
        // earlier signature to compare with. The cursor then belongs to that first page.
        if (this.#signature !== null && signature !== this.#signature) {
            this.#requested = null;
        }

        this.#signature = signature;

        if (this.#requested !== null) {
            data.keyset = { ...this.#requested };
        }
    }

    update(json) {
        const meta = json?.summaries?._keyset ?? null;

        this.#cursors = {
            next: typeof meta?.next === 'string' ? meta.next : null,
            prev: typeof meta?.prev === 'string' ? meta.prev : null,
        };

        for (const [direction, button] of Object.entries(this.#buttons)) {
            if (button) {
                button.disabled = this.#cursors[direction] === null;
                button.closest('.page-item')?.classList.toggle('disabled', button.disabled);
            }
        }

        if (this.#nav) {
            this.#nav.hidden = this.#cursors.next === null && this.#cursors.prev === null;
        }
    }

    /**
     * Chooses the page a direction leads to; false when there is none.
     */
    go(direction) {
        const cursor = this.#cursors[direction] ?? null;

        if (cursor === null) {
            return false;
        }

        this.#requested = { cursor, direction };

        return true;
    }
}

/**
 * Adjusts the DataTables configuration before the table is built, from the `pre-init` event.
 */
export function configureGrid(config, DataTable, { options, wrapper, save, smallScreen }) {
    // KeyTable moves the focus between cells; let the space bar select the focused row too.
    if (config.keys && config.select !== null && typeof config.select === 'object') {
        config.select.keys = true;
    }

    if (options.keyset) {
        // A keyset grid pages with its own buttons, in a fixed order, and cannot tell which rows
        // a page shows out of how many.
        config.ordering = false;
        config.info = false;
        config.layout = { ...(config.layout ?? {}), bottomStart: null, bottomEnd: null };
    }

    if (options.cardLayout && smallScreen && config.responsive && DataTable?.Responsive?.display) {
        // Every column that does not fit is listed under its row, label and value, instead of
        // behind a toggle: the row reads as a card.
        config.responsive = {
            ...(typeof config.responsive === 'object' ? config.responsive : {}),
            details: {
                display: DataTable.Responsive.display.childRowImmediate,
                type: 'none',
                target: '',
            },
        };
        wrapper.classList.add('swp-datagrid-cards');
    }

    if (save) {
        let saved = null;

        config.stateSave = true;
        config.stateDuration = 0;
        config.stateLoadCallback = () => stateFromColumns(options.preferences?.columns ?? null);
        config.stateSaveCallback = (settings, state) => {
            const columns = columnsFromState(state);
            const json = JSON.stringify(columns);

            // DataTables saves the state it starts with too; only a change the user made is sent.
            if (saved !== null && json !== saved) {
                save({ columns });
            }

            saved = json;
        };
    }
}

const installed = new WeakSet();

/**
 * Hooks the platform's additions onto a ux-datatables table element, once. Returns false when the
 * table was not rendered by <twig:Platform:DataGrid>.
 */
export function installGridFeatures(table, {
    fetch: fetchImpl = globalThis.fetch?.bind(globalThis),
    matchMedia = globalThis.matchMedia?.bind(globalThis),
} = {}) {
    const wrapper = table.closest('[data-datagrid-options]');

    if (wrapper === null || installed.has(table)) {
        return false;
    }

    installed.add(table);

    const options = readOptions(wrapper);
    const save = options.preferences?.url && fetchImpl ? createSaver(options.preferences, fetchImpl) : null;
    const pager = options.keyset ? new KeysetPager(wrapper.querySelector('[data-datagrid-pager]')) : null;
    let api = null;

    for (const button of wrapper.querySelectorAll('[data-datagrid-density]')) {
        button.addEventListener('click', () => {
            const density = button.dataset.datagridDensity;

            applyDensity(wrapper, density);
            save?.({ density });
            api?.columns?.adjust?.();
        });
    }

    table.addEventListener('datatables:pre-init', (event) => {
        configureGrid(event.detail.config, event.detail.DataTable, {
            options,
            wrapper,
            save,
            smallScreen: matchMedia?.(SMALL_SCREEN)?.matches === true,
        });
    });

    table.addEventListener('datatables:connect', (event) => {
        api = event.detail.table;
        pager?.attach(api);

        const label = wrapper.dataset.datagridColumnChooserLabel;

        if (label) {
            try {
                api.button?.('.buttons-colvis')?.text?.(label);
            } catch {
                // No column chooser on this grid.
            }
        }
    });

    return true;
}
