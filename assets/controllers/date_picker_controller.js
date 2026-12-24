import { Controller } from '@hotwired/stimulus';

/**
 * Behaviour for the platform DatePickerType, TimePickerType and DateRangePickerType.
 *
 * The fields are real text inputs; this controller adds the popup the server-rendered button opens:
 *
 * - `date` and `range` modes: a dialog holding a calendar grid (the WAI-ARIA date picker dialog
 *   pattern). Arrow keys move by day and week, PageUp/PageDown by month (with Shift, by year),
 *   Home/End to the start and end of the week, Enter or Space selects, Escape closes and returns
 *   focus to the button. In `range` mode the first pick is the start and the second the end, and
 *   the presets fill in both.
 * - `time` mode: a list of times every `step` minutes, driven from the input (the combobox
 *   pattern): ArrowDown opens it and moves down, ArrowUp moves up, Enter picks, Escape closes.
 *
 * Typed text is read with the same rules as the server's DateInputPattern and TimeInputPattern
 * (ported below), and rewritten in the locale's pattern once it is understood. Every name and
 * pattern comes from the server, so the controller carries no locale data of its own. Dates are
 * handled as `Y-m-d` strings, so the browser's timezone never comes into it.
 */
/* stimulusFetch: 'lazy' */
export default class extends Controller {
    static targets = ['input', 'end', 'toggle', 'popup', 'heading', 'grid', 'preset'];

    static values = {
        mode: { type: String, default: 'date' },
        datePattern: { type: String, default: 'y-MM-dd' },
        monthYearPattern: { type: String, default: 'MMMM y' },
        dayLabelPattern: { type: String, default: 'EEEE, d MMMM y' },
        months: { type: Array, default: [] },
        monthsInDates: { type: Array, default: [] },
        weekdays: { type: Array, default: [] },
        weekStart: { type: Number, default: 1 },
        today: { type: String, default: '' },
        referenceYear: { type: Number, default: 0 },
        min: { type: String, default: '' },
        max: { type: String, default: '' },
        timePattern: { type: String, default: 'HH:mm' },
        am: { type: String, default: 'AM' },
        pm: { type: String, default: 'PM' },
        step: { type: Number, default: 30 },
    };

    #datePattern = null;
    #timePattern = null;
    #isOpen = false;
    /** The first day of the month on show, `Y-m-d`. */
    #month = '';
    /** The day that has (or gets) keyboard focus in the grid, `Y-m-d`. */
    #focused = '';
    #start = null;
    #end = null;
    #activeOption = -1;
    #onPointerDown = (event) => this.#closeIfOutside(event);
    #onFocusOut = (event) => this.#focusLeft(event);
    #onInputChange = (event) => this.#normalise(event.currentTarget);
    #onInputKeydown = (event) => this.#inputKeydown(event);
    #onGridClick = (event) => this.#gridClick(event);
    #onOptionClick = (event) => this.#optionClick(event);

    connect() {
        if (this.#isTime()) {
            this.#timePattern = new TimePattern(this.timePatternValue, this.amValue, this.pmValue);
        } else {
            this.#datePattern = new DatePattern(this.datePatternValue);
        }

        const popupId = this.popupTarget.id || `${this.inputTarget.id || 'date-picker'}_popup`;
        this.popupTarget.id = popupId;

        for (const input of this.#inputs()) {
            input.addEventListener('change', this.#onInputChange);
            input.addEventListener('keydown', this.#onInputKeydown);
        }

        if (this.#isTime()) {
            this.#buildTimes();
            this.inputTarget.setAttribute('role', 'combobox');
            this.inputTarget.setAttribute('aria-autocomplete', 'none');
            this.inputTarget.setAttribute('aria-expanded', 'false');
            this.inputTarget.setAttribute('aria-controls', popupId);
            this.popupTarget.addEventListener('click', this.#onOptionClick);
            // The input drives the list; the button is a pointer convenience.
            this.toggleTarget.tabIndex = -1;
        } else {
            this.gridTarget.addEventListener('click', this.#onGridClick);
        }

        this.toggleTarget.setAttribute('aria-controls', popupId);
        this.toggleTarget.hidden = false;
        document.addEventListener('pointerdown', this.#onPointerDown);
        this.element.addEventListener('focusout', this.#onFocusOut);
    }

    disconnect() {
        for (const input of this.#inputs()) {
            input.removeEventListener('change', this.#onInputChange);
            input.removeEventListener('keydown', this.#onInputKeydown);
        }

        if (this.hasGridTarget) {
            this.gridTarget.removeEventListener('click', this.#onGridClick);
        }

        this.popupTarget.removeEventListener('click', this.#onOptionClick);
        document.removeEventListener('pointerdown', this.#onPointerDown);
        this.element.removeEventListener('focusout', this.#onFocusOut);
    }

    toggle() {
        if (this.#isOpen) {
            this.close();
        } else {
            this.open();
        }
    }

    open() {
        if (this.#isOpen || this.inputTarget.disabled || this.inputTarget.readOnly) {
            return;
        }

        this.#isOpen = true;
        this.popupTarget.classList.add('show');
        this.toggleTarget.setAttribute('aria-expanded', 'true');

        if (this.#isTime()) {
            this.inputTarget.setAttribute('aria-expanded', 'true');
            this.#activate(this.#optionForInput());
            this.inputTarget.focus();
            return;
        }

        this.#readInputs();
        this.#focused = this.#clamp(this.#start ?? (this.todayValue || isoToday()));
        this.#month = firstOfMonth(this.#focused);
        this.#render();
        this.#focusDay();
    }

    close(event = null) {
        this.#hide();

        if (event !== false) {
            (this.#isTime() ? this.inputTarget : this.toggleTarget).focus();
        }
    }

    previousMonth() {
        this.#moveFocus(addMonths(this.#focused, -1), false);
    }

    nextMonth() {
        this.#moveFocus(addMonths(this.#focused, 1), false);
    }

    goToToday() {
        this.#moveFocus(this.todayValue || isoToday(), true);
    }

    applyPreset(event) {
        const { start, end } = event.currentTarget.dataset;

        this.#start = start;
        this.#end = end;
        this.#write(this.inputTarget, start);
        this.#write(this.endTarget, end);
        this.#hide();
        this.inputTarget.focus();
    }

    popupKeydown(event) {
        if (event.key === 'Escape') {
            event.preventDefault();
            this.close();
            return;
        }

        const day = event.target.closest('[data-date]');

        if (day === null || !this.gridTarget.contains(day)) {
            return;
        }

        const date = day.dataset.date;
        const rtl = getComputedStyle(this.element).direction === 'rtl';
        const offset = (isoDay(date) - this.weekStartValue + 7) % 7;
        const moves = {
            ArrowLeft: () => addDays(date, rtl ? 1 : -1),
            ArrowRight: () => addDays(date, rtl ? -1 : 1),
            ArrowUp: () => addDays(date, -7),
            ArrowDown: () => addDays(date, 7),
            PageUp: () => addMonths(date, event.shiftKey ? -12 : -1),
            PageDown: () => addMonths(date, event.shiftKey ? 12 : 1),
            Home: () => addDays(date, -offset),
            End: () => addDays(date, 6 - offset),
        };

        if (moves[event.key] !== undefined) {
            event.preventDefault();
            this.#moveFocus(moves[event.key](), true);
            return;
        }

        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            this.#select(date);
        }
    }

    // --- Calendar -------------------------------------------------------------------------------

    #render() {
        const [year, month] = parts(this.#month);
        this.headingTarget.textContent = this.#formatIcu(this.monthYearPatternValue, year, month, 1);

        const head = document.createElement('thead');
        const headRow = head.insertRow();

        for (const weekday of this.weekdaysValue) {
            const th = document.createElement('th');
            th.scope = 'col';
            th.abbr = weekday.long;
            th.textContent = weekday.short;
            headRow.append(th);
        }

        const body = document.createElement('tbody');
        const offset = (isoDay(this.#month) - this.weekStartValue + 7) % 7;
        let date = addDays(this.#month, -offset);

        // Always six weeks, so the popup keeps its height from month to month.
        for (let week = 0; week < 6; week++) {
            const row = body.insertRow();

            for (let weekday = 0; weekday < 7; weekday++) {
                row.append(this.#dayCell(date, month));
                date = addDays(date, 1);
            }
        }

        this.gridTarget.replaceChildren(head, body);
    }

    #dayCell(date, month) {
        const [y, m, d] = parts(date);
        const cell = document.createElement('td');
        const range = this.#isRange() && this.#start !== null && this.#end !== null;
        const selected = range ? date >= this.#start && date <= this.#end : date === this.#start || date === this.#end;

        cell.setAttribute('role', 'gridcell');
        cell.className = 'swp-date-picker__day';
        cell.dataset.date = date;
        cell.tabIndex = date === this.#focused ? 0 : -1;
        cell.textContent = String(d);
        cell.setAttribute('aria-label', this.#formatIcu(this.dayLabelPatternValue, y, m, d));
        cell.setAttribute('aria-selected', selected ? 'true' : 'false');
        cell.classList.toggle('is-outside', m !== month);
        cell.classList.toggle('is-today', date === this.todayValue);
        cell.classList.toggle('is-in-range', range && date > this.#start && date < this.#end);

        if (date === this.todayValue) {
            cell.setAttribute('aria-current', 'date');
        }

        if (!this.#allowed(date)) {
            cell.setAttribute('aria-disabled', 'true');
        }

        return cell;
    }

    #moveFocus(date, focus) {
        this.#focused = date;

        if (firstOfMonth(date) !== this.#month) {
            this.#month = firstOfMonth(date);
            this.#render();
        } else {
            for (const cell of this.gridTarget.querySelectorAll('[data-date]')) {
                cell.tabIndex = cell.dataset.date === date ? 0 : -1;
            }
        }

        if (focus) {
            this.#focusDay();
        }
    }

    #focusDay() {
        this.gridTarget.querySelector(`[data-date="${this.#focused}"]`)?.focus();
    }

    #gridClick(event) {
        const day = event.target.closest('[data-date]');

        if (day !== null) {
            this.#focused = day.dataset.date;
            this.#select(day.dataset.date);
        }
    }

    #select(date) {
        if (!this.#allowed(date)) {
            return;
        }

        if (!this.#isRange()) {
            this.#start = date;
            this.#write(this.inputTarget, date);
            this.#hide();
            this.inputTarget.focus();
            return;
        }

        if (this.#start === null || this.#end !== null) {
            this.#start = date;
            this.#end = null;
            this.#write(this.inputTarget, date);
            this.#write(this.endTarget, null);
            this.#focused = date;
            this.#render();
            this.#focusDay();
            return;
        }

        [this.#start, this.#end] = date < this.#start ? [date, this.#start] : [this.#start, date];
        this.#write(this.inputTarget, this.#start);
        this.#write(this.endTarget, this.#end);
        this.#hide();
        this.endTarget.focus();
    }

    #readInputs() {
        this.#start = this.#readDate(this.inputTarget);
        this.#end = this.#isRange() ? this.#readDate(this.endTarget) : null;
    }

    #readDate(input) {
        const date = this.#datePattern.parse(input.value, this.#referenceYear());

        return date === null ? null : ymd(...date);
    }

    #write(input, date) {
        input.value = date === null ? '' : this.#datePattern.formatParts(...parts(date));
        input.dispatchEvent(new Event('input', { bubbles: true }));
        input.dispatchEvent(new Event('change', { bubbles: true }));
    }

    #allowed(date) {
        return (this.minValue === '' || date >= this.minValue) && (this.maxValue === '' || date <= this.maxValue);
    }

    #clamp(date) {
        if (this.minValue !== '' && date < this.minValue) {
            return this.minValue;
        }

        return this.maxValue !== '' && date > this.maxValue ? this.maxValue : date;
    }

    #referenceYear() {
        return this.referenceYearValue || Number((this.todayValue || isoToday()).slice(0, 4));
    }

    /**
     * Formats a day with an ICU pattern from the server, such as `EEEE, MMMM d, y`.
     */
    #formatIcu(pattern, year, month, day) {
        const weekday = this.weekdaysValue.find((candidate) => candidate.iso === isoDay(ymd(year, month, day)));

        return pattern.replace(/'(?:[^']|'')*'|([A-Za-z])\1*/g, (token) => {
            if (token[0] === "'") {
                return token === "''" ? "'" : token.slice(1, -1).replace(/''/g, "'");
            }

            const length = token.length;

            switch (token[0]) {
                case 'y':
                case 'Y':
                case 'u':
                    return length === 2 ? pad(year % 100, 2) : String(year);
                case 'M':
                case 'L':
                    if (length >= 3) {
                        return (token[0] === 'L' ? this.monthsValue : this.monthsInDatesValue)[month - 1] ?? String(month);
                    }

                    return pad(month, length);
                case 'd':
                    return pad(day, length);
                case 'E':
                case 'c':
                case 'e':
                    return (length >= 4 ? weekday?.long : weekday?.short) ?? '';
                default:
                    return '';
            }
        });
    }

    // --- Times ----------------------------------------------------------------------------------

    #buildTimes() {
        const options = [];
        const step = Math.max(1, this.stepValue);

        for (let minutes = 0; minutes < 24 * 60; minutes += step) {
            const option = document.createElement('div');
            const hour = Math.floor(minutes / 60);
            const minute = minutes % 60;

            option.id = `${this.popupTarget.id}_${options.length}`;
            option.className = 'dropdown-item';
            option.setAttribute('role', 'option');
            option.setAttribute('aria-selected', 'false');
            option.dataset.minutes = String(minutes);
            option.textContent = this.#timePattern.format(hour, minute);
            options.push(option);
        }

        this.popupTarget.replaceChildren(...options);
    }

    #options() {
        return Array.from(this.popupTarget.querySelectorAll('[role="option"]'));
    }

    #optionForInput() {
        const time = this.#timePattern.parse(this.inputTarget.value);
        const options = this.#options();

        if (time === null) {
            return -1;
        }

        const minutes = time[0] * 60 + time[1];
        const index = options.findIndex((option) => Number(option.dataset.minutes) >= minutes);

        return index === -1 ? options.length - 1 : index;
    }

    #activate(index) {
        const options = this.#options();
        this.#activeOption = Math.min(Math.max(index, -1), options.length - 1);

        options.forEach((option, position) => {
            const active = position === this.#activeOption;
            option.classList.toggle('active', active);
            option.setAttribute('aria-selected', active ? 'true' : 'false');
        });

        const active = options[this.#activeOption];

        if (active === undefined) {
            this.inputTarget.removeAttribute('aria-activedescendant');
            return;
        }

        this.inputTarget.setAttribute('aria-activedescendant', active.id);
        active.scrollIntoView({ block: 'nearest' });
    }

    #optionClick(event) {
        const option = event.target.closest('[role="option"]');

        if (option !== null) {
            this.#pickOption(option);
        }
    }

    #pickOption(option) {
        this.inputTarget.value = option.textContent;
        this.inputTarget.dispatchEvent(new Event('input', { bubbles: true }));
        this.inputTarget.dispatchEvent(new Event('change', { bubbles: true }));
        this.close();
    }

    // --- Inputs ---------------------------------------------------------------------------------

    #inputKeydown(event) {
        if (!this.#isTime()) {
            if (event.key === 'ArrowDown' && event.altKey) {
                event.preventDefault();
                this.open();
            } else if (event.key === 'Escape' && this.#isOpen) {
                // Focus is back in the input (it was clicked while the calendar was open).
                event.preventDefault();
                this.#hide();
            }

            return;
        }

        const options = this.#options();

        switch (event.key) {
            case 'ArrowDown':
            case 'ArrowUp':
                event.preventDefault();

                if (!this.#isOpen) {
                    this.open();

                    if (this.#activeOption === -1) {
                        this.#activate(event.key === 'ArrowDown' ? 0 : options.length - 1);
                    }

                    return;
                }

                if (this.#activeOption === -1) {
                    this.#activate(event.key === 'ArrowDown' ? 0 : options.length - 1);
                    return;
                }

                this.#activate((this.#activeOption + (event.key === 'ArrowDown' ? 1 : -1) + options.length) % options.length);
                break;
            case 'Enter':
                if (this.#isOpen && options[this.#activeOption] !== undefined) {
                    event.preventDefault();
                    this.#pickOption(options[this.#activeOption]);
                }
                break;
            case 'Escape':
                if (this.#isOpen) {
                    event.preventDefault();
                    this.close();
                }
                break;
            case 'Tab':
                this.#hide();
                break;
            default:
                break;
        }
    }

    /**
     * Rewrites typed text the pattern understands in the locale's own form (`3-9-26` becomes
     * `3/9/2026`). Text it does not understand is left alone for the server to reject.
     */
    #normalise(input) {
        if (this.#isTime()) {
            const time = this.#timePattern.parse(input.value);

            if (time !== null) {
                input.value = this.#timePattern.format(...time);
            }

            return;
        }

        const date = this.#datePattern.parse(input.value, this.#referenceYear());

        if (date !== null) {
            input.value = this.#datePattern.formatParts(...date);
        }
    }

    // --- Popup ----------------------------------------------------------------------------------

    #hide() {
        if (!this.#isOpen) {
            return;
        }

        this.#isOpen = false;
        this.popupTarget.classList.remove('show');
        this.toggleTarget.setAttribute('aria-expanded', 'false');

        if (this.#isTime()) {
            this.inputTarget.setAttribute('aria-expanded', 'false');
            this.#activate(-1);
        }
    }

    #closeIfOutside(event) {
        if (this.#isOpen && !this.element.contains(event.target)) {
            this.#hide();
        }
    }

    #focusLeft(event) {
        if (this.#isOpen && event.relatedTarget !== null && !this.element.contains(event.relatedTarget)) {
            this.#hide();
        }
    }

    #inputs() {
        return this.#isRange() && this.hasEndTarget ? [this.inputTarget, this.endTarget] : [this.inputTarget];
    }

    #isTime() {
        return this.modeValue === 'time';
    }

    #isRange() {
        return this.modeValue === 'range';
    }
}

// --- Typed text ---------------------------------------------------------------------------------
//
// Ports of the server's LocalDigits, DateInputPattern and TimeInputPattern: change them together.

/**
 * Digits of any script become 0-9; direction marks go and no-break spaces become spaces.
 */
function normaliseDigits(text) {
    return String(text)
        .replace(/[\u200E\u200F\u061C]/g, '')
        .replace(/[\u00A0\u202F\u2009]/g, ' ')
        .replace(/\p{Nd}/gu, (digit) => String(digitValue(digit)));
}

/**
 * Unicode lays each script's digits out as a run of ten, zero first.
 */
function digitValue(digit) {
    const codePoint = digit.codePointAt(0);
    let distance = 0;

    while (distance < 100 && /\p{Nd}/u.test(String.fromCodePoint(codePoint - distance - 1))) {
        distance++;
    }

    return distance % 10;
}

class DatePattern {
    constructor(pattern) {
        this.pattern = normaliseDigits(pattern).replace(/'/g, '');
    }

    order() {
        return this.pattern.replace(/([yMd])\1+/g, '$1').match(/[yMd]/g) ?? [];
    }

    formatParts(year, month, day) {
        return this.pattern.replace(/y+|M+|d+/g, (token) => {
            switch (token) {
                case 'yy':
                    return pad(year % 100, 2);
                case 'MM':
                    return pad(month, 2);
                case 'dd':
                    return pad(day, 2);
                default:
                    if (token[0] === 'y') {
                        return pad(year, 4);
                    }

                    return String(token[0] === 'M' ? month : day);
            }
        });
    }

    /**
     * @returns {number[]|null} The year, month and day, or null when the text is not a date
     */
    parse(text, referenceYear) {
        text = normaliseDigits(text);

        const iso = text.match(/^\s*(\d{4})-(\d{1,2})-(\d{1,2})\s*$/);

        if (iso !== null) {
            return valid(Number(iso[1]), Number(iso[2]), Number(iso[3]));
        }

        let groups = text.match(/\d+/g) ?? [];
        let order = this.order();

        if (groups.length === 1 && (groups[0].length === 6 || groups[0].length === 8)) {
            groups = DatePattern.#split(groups[0], order);
        }

        if (groups.length === 2) {
            order = [...order.filter((field) => field !== 'y'), 'y'];
            groups = [...groups, String(referenceYear)];
        }

        if (groups.length !== 3) {
            return null;
        }

        const fields = {};
        order.forEach((field, index) => {
            fields[field] = groups[index];
        });

        let year = Number(fields.y);

        if (fields.y.length <= 2) {
            year += 2000;
        }

        return valid(year, Number(fields.M), Number(fields.d));
    }

    static #split(digits, order) {
        const yearLength = digits.length - 4;
        const groups = [];
        let offset = 0;

        for (const field of order) {
            const length = field === 'y' ? yearLength : 2;
            groups.push(digits.substring(offset, offset + length));
            offset += length;
        }

        return groups;
    }
}

class TimePattern {
    constructor(pattern, am, pm) {
        this.pattern = normaliseDigits(pattern).replace(/'/g, '').replace(/[Bb]+/g, 'a');
        this.am = normaliseDigits(am);
        this.pm = normaliseDigits(pm);
    }

    format(hour, minute) {
        return this.pattern
            .replace(/H+|h+|K+|k+|m+|a+/g, (token) => {
                switch (token[0]) {
                    case 'H':
                        return pad(hour, token.length);
                    case 'k':
                        return pad(hour === 0 ? 24 : hour, token.length);
                    case 'h':
                        return pad(hour % 12 === 0 ? 12 : hour % 12, token.length);
                    case 'K':
                        return pad(hour % 12, token.length);
                    case 'm':
                        return pad(minute, 2);
                    default:
                        return hour < 12 ? this.am : this.pm;
                }
            })
            .trim();
    }

    /**
     * @returns {number[]|null} The hour (0-23) and minute, or null when the text is not a time
     */
    parse(text) {
        text = normaliseDigits(text);
        const period = this.#period(text);
        let groups = text.match(/\d+/g) ?? [];

        if (groups.length === 1 && groups[0].length > 2) {
            groups = [groups[0].slice(0, -2), groups[0].slice(-2)];
        }

        if (groups.length === 1) {
            groups = [groups[0], '0'];
        }

        if (groups.length !== 2 || groups[0].length > 2 || groups[1].length > 2) {
            return null;
        }

        const hour = Number(groups[0]);
        const minute = Number(groups[1]);

        if (minute > 59) {
            return null;
        }

        if (period === null) {
            return hour <= 23 ? [hour, minute] : null;
        }

        if (hour > 12) {
            return null;
        }

        return [(hour % 12) + (period === 'pm' ? 12 : 0), minute];
    }

    #period(text) {
        const letters = squash(text.replace(/[\d:.\s]+/gu, ''));

        if (letters === '') {
            return null;
        }

        for (const [period, marker] of [['pm', this.pm], ['am', this.am]]) {
            const squashed = squash(marker);

            if (squashed !== '' && letters.includes(squashed)) {
                return period;
            }
        }

        if (letters.includes('p')) {
            return 'pm';
        }

        return letters.includes('a') ? 'am' : null;
    }
}

function squash(text) {
    return text.replace(/[\s.]+/gu, '').toLowerCase();
}

function valid(year, month, day) {
    return year >= 1 && month >= 1 && month <= 12 && day >= 1 && day <= daysInMonth(year, month) ? [year, month, day] : null;
}

// --- Calendar arithmetic on `Y-m-d` strings -----------------------------------------------------

function pad(number, length) {
    return String(number).padStart(length, '0');
}

function ymd(year, month, day) {
    return `${pad(year, 4)}-${pad(month, 2)}-${pad(day, 2)}`;
}

function parts(date) {
    return date.split('-').map(Number);
}

function utc(date) {
    const [year, month, day] = parts(date);
    const value = new Date(0);
    value.setUTCFullYear(year, month - 1, day);

    return value;
}

function fromUtc(value) {
    return ymd(value.getUTCFullYear(), value.getUTCMonth() + 1, value.getUTCDate());
}

function addDays(date, days) {
    const value = utc(date);
    value.setUTCDate(value.getUTCDate() + days);

    return fromUtc(value);
}

function addMonths(date, months) {
    const [year, month, day] = parts(date);
    const index = year * 12 + (month - 1) + months;
    const newYear = Math.floor(index / 12);
    const newMonth = (index % 12) + 1;

    return ymd(newYear, newMonth, Math.min(day, daysInMonth(newYear, newMonth)));
}

function firstOfMonth(date) {
    return `${date.slice(0, 7)}-01`;
}

function daysInMonth(year, month) {
    const value = new Date(0);
    value.setUTCFullYear(year, month, 0);

    return value.getUTCDate();
}

/**
 * The ISO-8601 weekday of a `Y-m-d` date: 1 for Monday up to 7 for Sunday.
 */
function isoDay(date) {
    return ((utc(date).getUTCDay() + 6) % 7) + 1;
}

function isoToday() {
    const now = new Date();

    return ymd(now.getFullYear(), now.getMonth() + 1, now.getDate());
}
