import { Controller } from '@hotwired/stimulus';
import { Modal } from '@tabler/core';

const VARIANTS = ['danger', 'primary'];

/**
 * Shows the `Ui:ConfirmDialog` for every `confirm-dialog:open` window event (sent by the `confirm`
 * controller) and runs the event's `confirm` callback only when the user confirms.
 *
 * The Tabler modal moves the focus into the dialog, keeps it there, and closes on Escape or a click on the
 * backdrop, which cancel. Focus goes to the typed-confirmation field when there is one, otherwise to
 * Cancel, the safe choice; it returns to the element that opened the dialog when it closes.
 *
 * With a `text` the confirm button stays disabled until the field holds exactly that text.
 */
export default class extends Controller {
    static targets = ['modal', 'status', 'title', 'message', 'typed', 'prompt', 'input', 'confirm', 'cancel'];

    static values = {
        title: String,
        confirmLabel: String,
        prompt: String,
    };

    #modal = null;
    #request = null;
    #trigger = null;
    #confirmed = false;
    #onShown = () => this.#shown();
    #onHidden = () => this.#hidden();

    connect() {
        this.#modal = Modal.getOrCreateInstance(this.modalTarget);
        this.modalTarget.addEventListener('shown.bs.modal', this.#onShown);
        this.modalTarget.addEventListener('hidden.bs.modal', this.#onHidden);
    }

    disconnect() {
        this.modalTarget.removeEventListener('shown.bs.modal', this.#onShown);
        this.modalTarget.removeEventListener('hidden.bs.modal', this.#onHidden);
    }

    open({ detail }) {
        if (!detail || this.#request) {
            return;
        }

        detail.handled = true;
        this.#request = detail;
        this.#confirmed = false;
        this.#trigger = detail.trigger ?? document.activeElement;

        const variant = VARIANTS.includes(detail.variant) ? detail.variant : 'danger';

        this.titleTarget.textContent = detail.title || this.titleValue;
        this.messageTarget.textContent = detail.message ?? '';
        this.messageTarget.hidden = !detail.message;
        this.confirmTarget.textContent = detail.confirmLabel || this.confirmLabelValue;

        for (const name of VARIANTS) {
            this.statusTarget.classList.toggle(`bg-${name}`, name === variant);
            this.confirmTarget.classList.toggle(`btn-${name}`, name === variant);
        }

        this.inputTarget.value = '';
        this.typedTarget.hidden = !detail.text;

        if (detail.text) {
            this.#renderPrompt(detail.text);
        }

        this.check();
        this.#modal.show();
    }

    check() {
        this.confirmTarget.disabled = !this.#matches();
    }

    submit(event) {
        event.preventDefault();
        this.confirm();
    }

    confirm() {
        if (!this.#request || !this.#matches()) {
            return;
        }

        this.#confirmed = true;
        this.#modal.hide();
    }

    #matches() {
        const text = this.#request?.text;

        return !text || this.inputTarget.value === text;
    }

    #renderPrompt(text) {
        const [before, ...after] = this.promptValue.split('%text%');
        const strong = document.createElement('strong');
        strong.textContent = text;

        this.promptTarget.replaceChildren(before, strong, after.join('%text%'));
    }

    #shown() {
        // Bootstrap sets role="dialog" while it opens the modal; this one asks a question.
        this.modalTarget.setAttribute('role', 'alertdialog');
        (this.#request?.text ? this.inputTarget : this.cancelTarget).focus();
    }

    #hidden() {
        const request = this.#request;
        const confirmed = this.#confirmed;

        this.#request = null;
        this.#confirmed = false;

        if (this.#trigger instanceof HTMLElement && this.#trigger.isConnected) {
            this.#trigger.focus();
        }

        this.#trigger = null;

        if (request && confirmed) {
            request.confirm?.();
        } else {
            request?.cancel?.();
        }
    }
}
