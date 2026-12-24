import { Controller } from '@hotwired/stimulus';

const UX_CONTROLLER = 'symfony--ux-autocomplete--autocomplete';
const URL_ATTRIBUTE = `data-${UX_CONTROLLER}-url-value`;

// The colours ChoiceRenderData lets through: a hex code, or the name of a Tabler colour.
const COLOR = /^(#(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})|[a-z]+(?:-lt)?)$/i;

// The tom-select instances and configurations this controller has already enhanced.
const enhanced = new WeakSet();
const configured = new WeakSet();

/**
 * Behaviour for grouped and dependent choice fields (see GroupedAutocompleteTypeExtension and
 * DependentChoiceTypeExtension), mounted next to Symfony UX Autocomplete's controller.
 *
 * - Draws every option with its colour dot and secondary label, and keeps the groups in the order
 *   the server sends them, so "Recent" and "Favourites" stay on top while searching.
 * - Makes the field depend on another one: changing or clearing the parent clears this field and
 *   only offers the choices of the new parent. A preloaded field filters its options with the
 *   `parents` map; a remote field sends the parent value to its endpoint.
 */
/* stimulusFetch: 'lazy' */
export default class extends Controller {
    static values = {
        dependsOn: String,
        parents: Object,
        parentParameter: String,
    };

    #tomSelect = null;
    #parentElement = null;
    #allOptions = null;
    #disabledByServer = false;

    #onPreConnect = (event) => {
        this.#configure(event.detail.options);
        this.#keepClearButton(event.detail.options);
        configured.add(event.detail.options);
    };

    #onConnect = (event) => {
        this.#attach(event.detail.tomSelect, !configured.has(event.detail.options));
    };

    #onParentChange = () => {
        this.#applyParent(true);
    };

    connect() {
        // A field this controller disabled (it has no parent yet) is not disabled by the server.
        this.#disabledByServer = this.element.disabled && !('autocompleteNoParent' in this.element.dataset);
        this.element.addEventListener('autocomplete:pre-connect', this.#onPreConnect);
        this.element.addEventListener('autocomplete:connect', this.#onConnect);

        if (this.dependsOnValue) {
            this.#parentElement = document.getElementById(this.dependsOnValue);
            this.#parentElement?.addEventListener('change', this.#onParentChange);
        }

        // This controller loads lazily: tom-select may already be mounted.
        if (this.element.tomselect) {
            this.#attach(this.element.tomselect, true);
        } else {
            this.#applyParent(false);
        }
    }

    disconnect() {
        this.element.removeEventListener('autocomplete:pre-connect', this.#onPreConnect);
        this.element.removeEventListener('autocomplete:connect', this.#onConnect);
        this.#parentElement?.removeEventListener('change', this.#onParentChange);
        this.#parentElement = null;
        this.#tomSelect = null;
        this.#allOptions = null;
    }

    /**
     * Wraps the option and item renderers of a tom-select configuration (the options before
     * tom-select mounts, or its settings after), keeping the ones UX Autocomplete set.
     */
    #configure(settings) {
        const render = settings.render ?? {};
        const labelField = settings.labelField ?? 'text';
        const optgroupLabelField = settings.optgroupLabelField ?? 'label';
        const fallback = (data, escape) => `<div>${escape(data[labelField] ?? '')}</div>`;
        const option = render.option ?? fallback;
        const item = render.item ?? fallback;

        settings.render = {
            ...render,
            option: (data, escape) => this.#render(data, escape, option),
            item: (data, escape) => this.#render(data, escape, item),
            optgroup_header: (data, escape) => `<div class="optgroup-header swp-autocomplete-group">${escape(data[optgroupLabelField] ?? '')}</div>`,
        };
        settings.lockOptgroupOrder = true;
    }

    /**
     * UX Autocomplete leaves the clear button out of a field that is disabled when it mounts. A
     * field this controller disabled only waits for its parent: it gets one like any other field.
     */
    #keepClearButton(options) {
        const select = this.element;

        if (!(select instanceof HTMLSelectElement) || select.multiple || !('autocompleteNoParent' in select.dataset)) {
            return;
        }

        const plugins = options.plugins;

        if (plugins === null || typeof plugins !== 'object' || Array.isArray(plugins) || 'clear_button' in plugins) {
            return;
        }

        if (Array.from(select.options).some((option) => option.value === '')) {
            plugins.clear_button = { title: '' };
        }
    }

    #render(data, escape, render) {
        const label = render(data, escape);
        const color = typeof data.color === 'string' && COLOR.test(data.color) ? data.color : null;
        const secondary = typeof data.secondaryLabel === 'string' && data.secondaryLabel !== '' ? data.secondaryLabel : null;

        if (color === null && secondary === null) {
            return label;
        }

        let dot = '';

        if (color !== null) {
            dot = color.startsWith('#')
                ? `<span class="swp-autocomplete-option__dot" style="background-color: ${color}"></span>`
                : `<span class="swp-autocomplete-option__dot bg-${color}"></span>`;
        }

        const code = secondary === null ? '' : `<span class="swp-autocomplete-option__secondary">${escape(secondary)}</span>`;

        return `<div class="swp-autocomplete-option">${dot}<div class="swp-autocomplete-option__label">${label}</div>${code}</div>`;
    }

    #attach(tomSelect, late) {
        if (!enhanced.has(tomSelect)) {
            if (late) {
                this.#configure(tomSelect.settings);
            }

            enhanced.add(tomSelect);
        }

        this.#tomSelect = tomSelect;
        this.#unhideOptions(tomSelect);
        this.#readOptionData(tomSelect);
        this.#allOptions = { ...tomSelect.options };
        this.#rerender(tomSelect);
        this.#applyParent(false);
    }

    /**
     * Undoes the filtering of the <option> elements done before tom-select mounted: tom-select read
     * them as disabled, and a disabled <option> is not submitted even when it is selected. From now
     * on the filtering happens in tom-select's options.
     */
    #unhideOptions(tomSelect) {
        if (!(this.element instanceof HTMLSelectElement)) {
            return;
        }

        for (const option of this.element.options) {
            if (!('autocompleteHidden' in option.dataset)) {
                continue;
            }

            const disabled = option.dataset.autocompleteHidden === 'disabled';
            option.hidden = false;
            option.disabled = disabled;
            delete option.dataset.autocompleteHidden;

            const data = tomSelect.options[option.value];

            if (data) {
                data.disabled = disabled;
                delete data.autocompleteHidden;
            }
        }
    }

    /**
     * Preloaded options carry their colour and secondary label as data attributes.
     */
    #readOptionData(tomSelect) {
        if (!(this.element instanceof HTMLSelectElement)) {
            return;
        }

        for (const option of this.element.options) {
            const data = tomSelect.options[option.value];

            if (!data) {
                continue;
            }

            if (option.dataset.color) {
                data.color = option.dataset.color;
            }

            if (option.dataset.secondaryLabel) {
                data.secondaryLabel = option.dataset.secondaryLabel;
            }
        }
    }

    #rerender(tomSelect) {
        tomSelect.clearCache();

        for (const value of [...tomSelect.items]) {
            if (tomSelect.options[value]) {
                tomSelect.updateOption(value, tomSelect.options[value]);
            }
        }
    }

    #applyParent(clear) {
        if (!this.dependsOnValue) {
            return;
        }

        const parents = this.#parentValues();

        if (clear) {
            this.#clear();
        }

        if (this.#isRemote()) {
            this.#updateUrl(parents[0] ?? '');
        } else {
            this.#filter(parents);
        }

        this.#setDisabled(parents.length === 0);
    }

    #parentValues() {
        const element = this.#parentElement;

        if (!element) {
            return [];
        }

        let values;

        if (element instanceof HTMLSelectElement) {
            values = Array.from(element.selectedOptions, (option) => option.value);
        } else if (element instanceof HTMLInputElement || element instanceof HTMLTextAreaElement) {
            values = [element.value];
        } else {
            // Expanded choices: radios or checkboxes in a container.
            values = Array.from(element.querySelectorAll('input:checked'), (input) => input.value);
        }

        return values.filter((value) => value !== '');
    }

    #isRemote() {
        return this.parentParameterValue !== '' && this.element.hasAttribute(URL_ATTRIBUTE);
    }

    #clear() {
        if (this.#tomSelect) {
            this.#tomSelect.clear();
        } else {
            if (this.element instanceof HTMLSelectElement) {
                for (const option of this.element.options) {
                    option.selected = false;
                }
            } else {
                this.element.value = '';
            }

            this.element.dispatchEvent(new Event('change', { bubbles: true }));
        }

        if (this.#isRemote() && this.element instanceof HTMLSelectElement) {
            // The remote choices of the previous parent must not come back when tom-select remounts.
            for (const option of Array.from(this.element.options)) {
                if (option.value !== '') {
                    option.remove();
                }
            }
        }
    }

    /**
     * Changing the URL makes UX Autocomplete remount tom-select, which then loads the new results.
     */
    #updateUrl(parentValue) {
        const current = this.element.getAttribute(URL_ATTRIBUTE) ?? '';
        const url = new URL(current, window.location.href);
        url.searchParams.set(this.parentParameterValue, parentValue);

        const next = /^[a-z][a-z0-9+.-]*:/i.test(current) ? url.toString() : `${url.pathname}${url.search}${url.hash}`;

        if (next !== current) {
            this.element.setAttribute(URL_ATTRIBUTE, next);
        }
    }

    #filter(parents) {
        const map = this.parentsValue;
        const belongs = (value) => value === '' || (map[value] !== undefined && map[value] !== null && parents.includes(String(map[value])));
        const tomSelect = this.#tomSelect;

        if (!tomSelect) {
            if (this.element instanceof HTMLSelectElement) {
                for (const option of this.element.options) {
                    const hidden = !belongs(option.value);
                    const marked = 'autocompleteHidden' in option.dataset;

                    if (hidden && !marked) {
                        // Remember whether the server disabled it, to restore that when it shows again.
                        option.dataset.autocompleteHidden = option.disabled ? 'disabled' : '';
                    } else if (!hidden && marked) {
                        option.disabled = option.dataset.autocompleteHidden === 'disabled';
                        delete option.dataset.autocompleteHidden;
                    }

                    option.hidden = hidden;

                    if (hidden) {
                        option.disabled = true;
                    }
                }
            }

            return;
        }

        // tom-select's options are changed in place: adding or removing them would also change the
        // <option> elements, which UX Autocomplete answers by remounting tom-select.
        for (const [value, data] of Object.entries(this.#allOptions ?? {})) {
            if (belongs(value)) {
                tomSelect.options[value] ??= data;
            } else if (!tomSelect.items.includes(value)) {
                delete tomSelect.options[value];
                // Drop its rendered element, or it comes back stale (still marked active or selected).
                data.$div?.remove();
                delete data.$div;
            }
        }

        tomSelect.clearCache();
        tomSelect.lastQuery = null;
        tomSelect.isDropdownContentStale = true;

        if (tomSelect.isOpen) {
            tomSelect.refreshOptions(false);
        }
    }

    #setDisabled(disabled) {
        if (this.#disabledByServer) {
            return;
        }

        this.element.disabled = disabled;

        if (disabled) {
            this.element.dataset.autocompleteNoParent = '';
        } else {
            delete this.element.dataset.autocompleteNoParent;
        }

        if (this.#tomSelect) {
            if (disabled) {
                this.#tomSelect.disable();
            } else {
                this.#tomSelect.enable();
            }
        }
    }
}
