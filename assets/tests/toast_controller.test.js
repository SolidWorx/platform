import { afterEach, beforeEach, describe, expect, jest, test } from 'bun:test';
import { Application } from '@hotwired/stimulus';
import ToastController from '../controllers/toast_controller.js';
import ToastContainerController from '../controllers/toast_container_controller.js';

// The markup `Ui:Toast` renders, trimmed to what the controller reads.
function toast({ delay = 5000, window: actionWindow = 5000, form = false } = {}) {
    const action = form
        ? `<form method="post" action="/invoices/42/restore" data-action="submit->toast#act"><button type="submit">Undo</button></form>`
        : `<button type="button" data-action="toast#act">Undo</button>`;

    return `
        <div class="toast show" role="status" data-controller="toast"
             data-toast-delay-value="${delay}" data-toast-window-value="${actionWindow}"
             data-toast-event-value="invoice:restore" data-toast-detail-value='{"id":42}'
             data-action="mouseenter->toast#pause mouseleave->toast#resume">
            <div data-toast-target="message">Invoice deleted</div>
            <div data-toast-target="action">${action}</div>
            <button type="button" class="btn-close" data-action="toast#close"></button>
        </div>`;
}

const tick = () => Promise.resolve().then(() => Promise.resolve());

let application;
let restores;

function onRestore(event) {
    restores.push(event.detail);
}

async function mount(html) {
    document.body.innerHTML = html;
    await tick();
}

beforeEach(async () => {
    jest.useFakeTimers();
    restores = [];
    window.addEventListener('invoice:restore', onRestore);
    application = Application.start();
    application.register('toast', ToastController);
    application.register('toast-container', ToastContainerController);
    await tick();
});

afterEach(() => {
    application.stop();
    window.removeEventListener('invoice:restore', onRestore);
    document.body.innerHTML = '';
    jest.useRealTimers();
});

describe('toast action window', () => {
    test('the undo action fires within the window', async () => {
        await mount(toast({ delay: 0, window: 5000 }));

        jest.advanceTimersByTime(4999);
        document.querySelector('[data-action="toast#act"]').click();

        expect(restores).toEqual([{ id: 42 }]);
        // Acting closes the toast.
        expect(document.querySelector('.toast')).toBeNull();
    });

    test('the undo action does not fire after the window', async () => {
        await mount(toast({ delay: 0, window: 5000 }));
        const button = document.querySelector('[data-action="toast#act"]');

        jest.advanceTimersByTime(5000);

        // The action is gone from the toast…
        expect(document.querySelector('[data-toast-target="action"]')).toBeNull();
        expect(button.disabled).toBe(true);

        // …and a click that still reaches the detached button does nothing.
        button.click();
        expect(restores).toEqual([]);
        expect(document.querySelector('.toast')).not.toBeNull();
    });

    test('the action runs once', async () => {
        await mount(toast({ delay: 0, window: 5000 }));
        const button = document.querySelector('[data-action="toast#act"]');

        button.click();
        button.click();

        expect(restores).toEqual([{ id: 42 }]);
    });

    test('a form action submits within the window and is blocked after it', async () => {
        await mount(toast({ delay: 0, window: 5000, form: true }));
        const form = document.querySelector('form');

        const early = new Event('submit', { bubbles: true, cancelable: true });
        form.dispatchEvent(early);
        expect(early.defaultPrevented).toBe(false);

        await mount(toast({ delay: 0, window: 5000, form: true }));
        const lateForm = document.querySelector('form');
        jest.advanceTimersByTime(5000);

        // A form outside the document cannot be submitted, and its button is disabled as well.
        expect(lateForm.isConnected).toBe(false);
        expect(lateForm.querySelector('button').disabled).toBe(true);
    });

    test('a click that arrives late is refused even before the timer has run', async () => {
        await mount(toast({ delay: 0, window: 5000 }));
        const controller = application.getControllerForElementAndIdentifier(document.querySelector('.toast'), 'toast');

        // A background tab runs timers late: the clock has passed the window, the timer has not fired yet.
        const now = Date.now();
        const spy = jest.spyOn(Date, 'now').mockReturnValue(now + 5000);

        const click = new Event('click', { bubbles: true, cancelable: true });
        controller.act(click);
        spy.mockRestore();

        expect(click.defaultPrevented).toBe(true);
        expect(restores).toEqual([]);
    });
});

describe('toast auto-dismiss', () => {
    test('closes after the delay', async () => {
        await mount(toast({ delay: 3000, window: 3000 }));

        jest.advanceTimersByTime(2999);
        expect(document.querySelector('.toast')).not.toBeNull();

        jest.advanceTimersByTime(1);
        expect(document.querySelector('.toast')).toBeNull();
    });

    test('a delay of 0 keeps the toast open', async () => {
        await mount(toast({ delay: 0, window: 1000 }));

        jest.advanceTimersByTime(60000);
        expect(document.querySelector('.toast')).not.toBeNull();
    });

    test('the close button removes the toast and its action', async () => {
        await mount(toast({ delay: 0, window: 5000 }));

        document.querySelector('.btn-close').click();
        expect(document.querySelector('.toast')).toBeNull();

        jest.advanceTimersByTime(10000);
        expect(restores).toEqual([]);
    });
});

describe('toast container', () => {
    const blueprint = (type, role) => `
        <template data-toast-container-target="blueprint" data-type="${type}">
            <div class="toast show" role="${role}" data-controller="toast" data-toast-delay-value="5000" data-toast-window-value="5000">
                <div data-toast-target="title" hidden></div>
                <div data-toast-target="message"></div>
                <div data-toast-target="action"><button type="button" data-action="toast#act">Undo</button></div>
            </div>
        </template>`;

    const container = (pending = '') => `
        <div data-controller="toast-container" data-action="toast:show@window->toast-container#show">
            <div data-toast-container-target="assertive" aria-live="assertive"></div>
            <div data-toast-container-target="polite" aria-live="polite"></div>
            <template data-toast-container-target="pending">${pending}</template>
            ${blueprint('success', 'status')}${blueprint('error', 'alert')}${blueprint('info', 'status')}
        </div>`;

    test('server-rendered toasts move into their live region', async () => {
        await mount(container(`<div class="toast show" role="alert" data-controller="toast" data-toast-delay-value="5000"><div data-toast-target="message">Failed</div></div>`));

        const region = document.querySelector('[data-toast-container-target="assertive"]');
        expect(region.textContent).toContain('Failed');
        expect(document.querySelector('[data-toast-container-target="pending"]')).toBeNull();
    });

    test('a toast:show event renders a toast as text, without the action', async () => {
        await mount(container());

        window.dispatchEvent(new CustomEvent('toast:show', { detail: { type: 'success', message: '<b>Saved</b>' } }));
        await tick();

        const shown = document.querySelector('[data-toast-container-target="polite"] .toast');
        expect(shown).not.toBeNull();
        expect(shown.querySelector('[data-toast-target="message"]').textContent).toBe('<b>Saved</b>');
        expect(shown.querySelector('b')).toBeNull();
        expect(shown.querySelector('[data-toast-target="action"]')).toBeNull();
    });

    test('a toast:show event with an action honours its window', async () => {
        await mount(container());

        window.dispatchEvent(new CustomEvent('toast:show', { detail: {
            type: 'error',
            message: 'Deleted',
            delay: 0,
            action: { event: 'invoice:restore', detail: { id: 7 }, window: 2000 },
        } }));
        await tick();

        const shown = document.querySelector('[data-toast-container-target="assertive"] .toast');
        expect(shown.querySelector('button').textContent).toBe('Undo');

        jest.advanceTimersByTime(2000);
        expect(shown.querySelector('[data-toast-target="action"]')).toBeNull();
        expect(restores).toEqual([]);
    });
});
