import { Controller } from '@hotwired/stimulus';

/**
 * One toast: closes itself after `delay` milliseconds (0 keeps it open), and pauses that countdown
 * while the pointer or the keyboard focus is on it.
 *
 * An action (Undo) is live for `window` milliseconds from the moment the toast is shown. After that it
 * is removed and `act` refuses to run, even for a click that was already on its way. The window does
 * not pause: it is the promise made to the server, not a convenience for the reader.
 *
 * A form action submits normally. A button action dispatches `event` on window with `detail`, so a
 * Live Component can pick it up with `data-action="invoice:restore@window->live#action"`.
 *
 * Events: `toast:action` (the action ran), `toast:expired` (the window closed), `toast:closed`.
 */
export default class extends Controller {
    static targets = ['title', 'message', 'action', 'actionButton'];

    static values = {
        delay: { type: Number, default: 5000 },
        window: { type: Number, default: 0 },
        event: String,
        detail: Object,
    };

    #hideTimer = null;
    #windowTimer = null;
    #remaining = 0;
    #startedAt = 0;
    #shownAt = 0;
    #expired = false;
    #acted = false;

    connect() {
        this.#shownAt = Date.now();
        this.#remaining = this.delayValue;

        if (this.hasActionTarget && this.windowValue > 0) {
            this.#windowTimer = setTimeout(() => this.expire(), this.windowValue);
        }

        this.#startHideTimer();
    }

    disconnect() {
        clearTimeout(this.#hideTimer);
        clearTimeout(this.#windowTimer);
    }

    act(event) {
        if (!this.isActionAvailable()) {
            event.preventDefault();
            event.stopImmediatePropagation();

            return;
        }

        this.#acted = true;
        clearTimeout(this.#windowTimer);

        if (event.type === 'submit') {
            // The form posts on its own; only stop a second submit while the first is in flight.
            event.target.querySelector('[type="submit"]')?.setAttribute('disabled', '');
            this.dispatch('action', { detail: { url: event.target.action } });

            return;
        }

        if (this.eventValue) {
            window.dispatchEvent(new CustomEvent(this.eventValue, { detail: this.detailValue }));
        }

        this.dispatch('action', { detail: { event: this.eventValue, detail: this.detailValue } });
        this.close();
    }

    /**
     * Whether the action may still run: not used yet, and inside its window. The clock is checked as well
     * as the timer, because a background tab can run the timer late.
     */
    isActionAvailable() {
        if (this.#expired || this.#acted || !this.hasActionTarget) {
            return false;
        }

        return this.windowValue <= 0 || Date.now() - this.#shownAt < this.windowValue;
    }

    expire() {
        if (this.#expired) {
            return;
        }

        this.#expired = true;

        if (this.hasActionTarget) {
            this.actionTarget.querySelectorAll('button').forEach((button) => button.setAttribute('disabled', ''));
            this.actionTarget.remove();
        }

        this.dispatch('expired');
    }

    pause() {
        if (this.#hideTimer === null) {
            return;
        }

        clearTimeout(this.#hideTimer);
        this.#hideTimer = null;
        this.#remaining = Math.max(0, this.#remaining - (Date.now() - this.#startedAt));
    }

    resume(event) {
        // Moving between the buttons of the toast is not leaving it.
        if (event?.relatedTarget instanceof Node && this.element.contains(event.relatedTarget)) {
            return;
        }

        this.#startHideTimer();
    }

    close() {
        clearTimeout(this.#hideTimer);
        clearTimeout(this.#windowTimer);
        this.#expired = true;
        this.element.classList.remove('show');
        this.dispatch('closed');
        this.element.remove();
    }

    #startHideTimer() {
        if (this.delayValue <= 0 || this.#hideTimer !== null) {
            return;
        }

        this.#startedAt = Date.now();
        this.#hideTimer = setTimeout(() => this.close(), this.#remaining);
    }
}
