import { afterEach, beforeAll, beforeEach, describe, expect, mock, test } from 'bun:test';
import { Application } from '@hotwired/stimulus';

// A stand-in for Tabler's modal: opens and closes at once, with the same events.
class FakeModal {
    static instances = new Map();

    static getOrCreateInstance(element) {
        if (!FakeModal.instances.has(element)) {
            FakeModal.instances.set(element, new FakeModal(element));
        }

        return FakeModal.instances.get(element);
    }

    constructor(element) {
        this.element = element;
    }

    show() {
        this.element.classList.add('show');
        this.element.dispatchEvent(new Event('shown.bs.modal'));
    }

    hide() {
        this.element.classList.remove('show');
        this.element.dispatchEvent(new Event('hidden.bs.modal'));
    }
}

mock.module('@tabler/core', () => ({ Modal: FakeModal }));

let ConfirmController;
let ConfirmDialogController;

beforeAll(async () => {
    ConfirmController = (await import('../controllers/confirm_controller.js')).default;
    ConfirmDialogController = (await import('../controllers/confirm_dialog_controller.js')).default;
});

// The markup `Ui:ConfirmDialog` renders, trimmed to what the controller reads.
const dialog = `
    <div data-controller="confirm-dialog"
         data-action="confirm-dialog:open@window->confirm-dialog#open"
         data-confirm-dialog-title-value="Are you sure?"
         data-confirm-dialog-confirm-label-value="Confirm"
         data-confirm-dialog-prompt-value="Type %text% to confirm">
        <div class="modal" role="alertdialog" tabindex="-1" data-confirm-dialog-target="modal">
            <div class="modal-status bg-danger" data-confirm-dialog-target="status"></div>
            <h5 data-confirm-dialog-target="title"></h5>
            <p data-confirm-dialog-target="message"></p>
            <div data-confirm-dialog-target="typed" hidden>
                <label data-confirm-dialog-target="prompt"></label>
                <input type="text" data-confirm-dialog-target="input"
                       data-action="input->confirm-dialog#check keydown.enter->confirm-dialog#submit">
            </div>
            <button type="button" data-confirm-dialog-target="cancel" id="cancel">Cancel</button>
            <button type="button" class="btn btn-danger" data-confirm-dialog-target="confirm" data-action="confirm-dialog#confirm">Confirm</button>
        </div>
    </div>`;

const tick = () => Promise.resolve().then(() => Promise.resolve());

let application;
let clicks;

function onClick() {
    clicks += 1;
}

async function mount(trigger) {
    document.body.innerHTML = trigger + dialog;
    await tick();
    document.querySelector('#target')?.addEventListener('click', onClick);
}

const $ = (selector) => document.querySelector(selector);
const modal = () => $('[data-confirm-dialog-target="modal"]');

function type(value) {
    const input = $('[data-confirm-dialog-target="input"]');
    input.value = value;
    input.dispatchEvent(new Event('input', { bubbles: true }));
}

beforeEach(async () => {
    clicks = 0;
    FakeModal.instances.clear();
    application = Application.start();
    application.register('confirm', ConfirmController);
    application.register('confirm-dialog', ConfirmDialogController);
    await tick();
});

afterEach(() => {
    application.stop();
    document.body.innerHTML = '';
});

describe('confirm guard', () => {
    test('a guarded click waits for the dialog and runs once confirmed', async () => {
        await mount(`<button type="button" id="target" data-controller="confirm"
            data-confirm-title-value="Delete invoice?" data-confirm-message-value="This cannot be undone."
            data-confirm-confirm-label-value="Delete">Delete</button>`);

        $('#target').click();

        expect(clicks).toBe(0);
        expect(modal().classList.contains('show')).toBe(true);
        expect($('[data-confirm-dialog-target="title"]').textContent).toBe('Delete invoice?');
        expect($('[data-confirm-dialog-target="message"]').textContent).toBe('This cannot be undone.');
        expect($('[data-confirm-dialog-target="confirm"]').textContent).toBe('Delete');
        // Focus goes to Cancel, the safe choice.
        expect(document.activeElement).toBe($('#cancel'));

        $('[data-confirm-dialog-target="confirm"]').click();

        expect(modal().classList.contains('show')).toBe(false);
        expect(clicks).toBe(1);
        // …and returns to the element that opened the dialog.
        expect(document.activeElement).toBe($('#target'));
    });

    test('cancelling never runs the action', async () => {
        await mount(`<button type="button" id="target" data-controller="confirm">Delete</button>`);

        $('#target').click();
        // Escape, the backdrop and Cancel all close the modal without confirming.
        FakeModal.getOrCreateInstance(modal()).hide();

        expect(clicks).toBe(0);
        expect(document.activeElement).toBe($('#target'));
        // The default title and label come from the server.
        expect($('[data-confirm-dialog-target="title"]').textContent).toBe('Are you sure?');
    });

    test('a guarded form is submitted once confirmed', async () => {
        await mount(`<form id="form" data-controller="confirm" data-confirm-variant-value="primary"><button type="submit" id="submit">Go</button></form>`);
        const submitted = [];
        $('#form').addEventListener('submit', (event) => {
            submitted.push(event.defaultPrevented);
            event.preventDefault();
        });

        $('#submit').click();
        expect(submitted).toEqual([]);
        expect($('[data-confirm-dialog-target="confirm"]').classList.contains('btn-primary')).toBe(true);
        expect($('[data-confirm-dialog-target="confirm"]').classList.contains('btn-danger')).toBe(false);

        $('[data-confirm-dialog-target="confirm"]').click();
        expect(submitted).toEqual([false]);
    });

    test('without a dialog on the page the browser asks', async () => {
        document.body.innerHTML = `<button type="button" id="target" data-controller="confirm" data-confirm-title-value="Delete?">Delete</button>`;
        await tick();
        $('#target').addEventListener('click', onClick);

        const original = window.confirm;
        window.confirm = () => false;
        $('#target').click();
        expect(clicks).toBe(0);

        window.confirm = () => true;
        $('#target').click();
        expect(clicks).toBe(1);
        window.confirm = original;
    });
});

describe('typed confirmation', () => {
    beforeEach(async () => {
        await mount(`<button type="button" id="target" data-controller="confirm" data-confirm-text-value="acme-prod">Delete</button>`);
        $('#target').click();
    });

    test('shows the prompt with the text to type and focuses the field', () => {
        expect($('[data-confirm-dialog-target="typed"]').hidden).toBe(false);
        expect($('[data-confirm-dialog-target="prompt"]').innerHTML).toBe('Type <strong>acme-prod</strong> to confirm');
        expect(document.activeElement).toBe($('[data-confirm-dialog-target="input"]'));
    });

    test('confirm stays disabled until the text matches exactly', () => {
        const confirm = $('[data-confirm-dialog-target="confirm"]');
        expect(confirm.disabled).toBe(true);

        type('acme-pro');
        expect(confirm.disabled).toBe(true);

        type('ACME-PROD');
        expect(confirm.disabled).toBe(true);

        type('acme-prod ');
        expect(confirm.disabled).toBe(true);

        type('acme-prod');
        expect(confirm.disabled).toBe(false);
    });

    test('confirming without the text does nothing, with it runs the action', () => {
        const controller = application.getControllerForElementAndIdentifier($('[data-controller="confirm-dialog"]'), 'confirm-dialog');

        type('wrong');
        controller.confirm();
        expect(clicks).toBe(0);
        expect(modal().classList.contains('show')).toBe(true);

        type('acme-prod');
        $('[data-confirm-dialog-target="input"]').dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));
        expect(clicks).toBe(1);
    });

    test('the field is cleared for the next question', () => {
        type('acme-prod');
        FakeModal.getOrCreateInstance(modal()).hide();
        $('#target').click();

        expect($('[data-confirm-dialog-target="input"]').value).toBe('');
        expect($('[data-confirm-dialog-target="confirm"]').disabled).toBe(true);
    });
});
