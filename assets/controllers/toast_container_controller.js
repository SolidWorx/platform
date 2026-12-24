import { Controller } from '@hotwired/stimulus';

const TYPES = ['success', 'info', 'warning', 'error'];

/**
 * The page's toast stack. It moves the toasts rendered by the server into its live regions, and shows a
 * new one for every `toast:show` event on window, so any script can raise one:
 *
 *     window.dispatchEvent(new CustomEvent('toast:show', { detail: {
 *         type: 'success',            // success, info, warning or error
 *         title: '',                  // optional
 *         message: 'Invoice deleted', // plain text, already translated
 *         delay: 5000,                // optional; 0 keeps it open
 *         action: { label: 'Undo', event: 'invoice:restore', detail: { id: 42 }, window: 8000 }, // optional
 *     } }));
 *
 * Text is set as text, never as HTML. Without an action label the blueprint's (a translated "Undo") is kept.
 */
export default class extends Controller {
    static targets = ['polite', 'assertive', 'pending', 'blueprint'];

    connect() {
        if (!this.hasPendingTarget) {
            return;
        }

        for (const toast of [...this.pendingTarget.content.children]) {
            this.#place(document.importNode(toast, true));
        }

        this.pendingTarget.remove();
    }

    show({ detail = {} }) {
        const type = TYPES.includes(detail.type) ? detail.type : (detail.type === 'danger' ? 'error' : 'info');
        const blueprint = this.blueprintTargets.find((template) => template.dataset.type === type);

        if (!blueprint || !blueprint.content.firstElementChild) {
            return null;
        }

        const toast = document.importNode(blueprint.content.firstElementChild, true);
        const title = toast.querySelector('[data-toast-target="title"]');
        const message = toast.querySelector('[data-toast-target="message"]');
        const action = toast.querySelector('[data-toast-target="action"]');

        if (title) {
            title.textContent = detail.title ?? '';
            title.hidden = !detail.title;
        }

        if (message) {
            message.textContent = detail.message ?? '';
        }

        if (detail.delay !== undefined) {
            toast.dataset.toastDelayValue = String(detail.delay);
        }

        if (detail.action?.event) {
            const button = action.querySelector('button');

            if (detail.action.label) {
                button.textContent = detail.action.label;
            }

            toast.dataset.toastEventValue = detail.action.event;
            toast.dataset.toastDetailValue = JSON.stringify(detail.action.detail ?? {});

            const delay = Number(toast.dataset.toastDelayValue);
            toast.dataset.toastWindowValue = String(detail.action.window ?? (delay > 0 ? delay : 10000));
        } else {
            action?.remove();
            delete toast.dataset.toastWindowValue;
        }

        this.#place(toast);

        return toast;
    }

    #place(toast) {
        const region = toast.getAttribute('role') === 'alert' ? this.assertiveTarget : this.politeTarget;

        region.append(toast);
    }
}
