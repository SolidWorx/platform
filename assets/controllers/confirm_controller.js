import { Controller } from '@hotwired/stimulus';

/**
 * Asks before a button, link or form goes ahead. On a form it guards the submit, on anything else the click:
 *
 *     <button type="submit" data-controller="confirm"
 *             data-confirm-title-value="Delete invoice?"
 *             data-confirm-message-value="This cannot be undone."
 *             data-confirm-confirm-label-value="Delete"
 *             data-confirm-variant-value="danger"
 *             data-confirm-text-value="INV-0042">…</button>
 *
 * Every text is already translated by the template. The page's `Ui:ConfirmDialog` shows the question;
 * without one on the page the browser's own confirm() does.
 *
 * The guard listens in the capture phase, so it runs before other listeners on the element (a Live
 * Component action, Turbo), and replays the click or the submit once the user confirms.
 */
export default class extends Controller {
    static values = {
        title: String,
        message: String,
        confirmLabel: String,
        variant: { type: String, default: 'danger' },
        text: String,
    };

    #confirmed = false;
    #type = 'click';
    #guard = (event) => this.guard(event);

    connect() {
        this.#type = this.element instanceof HTMLFormElement ? 'submit' : 'click';
        this.element.addEventListener(this.#type, this.#guard, { capture: true });
    }

    disconnect() {
        this.element.removeEventListener(this.#type, this.#guard, { capture: true });
    }

    guard(event) {
        if (this.#confirmed) {
            return;
        }

        event.preventDefault();
        event.stopImmediatePropagation();

        const submitter = event.submitter ?? null;
        const detail = {
            title: this.titleValue,
            message: this.messageValue,
            confirmLabel: this.confirmLabelValue,
            variant: this.variantValue,
            text: this.textValue,
            trigger: this.element instanceof HTMLFormElement ? (submitter ?? this.element) : this.element,
            confirm: () => this.#proceed(submitter),
            handled: false,
        };

        window.dispatchEvent(new CustomEvent('confirm-dialog:open', { detail }));

        if (!detail.handled && this.#askTheBrowser()) {
            this.#proceed(submitter);
        }
    }

    #askTheBrowser() {
        const question = [this.titleValue, this.messageValue].filter(Boolean).join('\n\n');

        if (this.textValue) {
            return window.prompt(`${question}\n\n${this.textValue}`) === this.textValue;
        }

        return window.confirm(question);
    }

    #proceed(submitter) {
        this.#confirmed = true;

        try {
            if (this.element instanceof HTMLFormElement) {
                this.element.requestSubmit(submitter ?? undefined);
            } else {
                this.element.click();
            }
        } finally {
            this.#confirmed = false;
        }
    }
}
