import { Controller } from '@hotwired/stimulus';

/**
 * Dismisses notifications without a page reload.
 *
 * Every × is a small POST form, so dismissing works without JavaScript. This controller intercepts the
 * submit, posts the form with fetch and, on 204, tells every notification controller on the page (bells,
 * card, banner) through a `notification:dismissed` window event: each removes its copy of the item, and
 * each bell counts its badge down once per notification, listed in the bell or not. Any other outcome
 * falls back to the plain form submit.
 *
 *     <div data-controller="notification"
 *          data-notification-count-value="3"
 *          data-action="submit->notification#dismiss notification:dismissed@window->notification#forget">
 *         <span class="badge bg-red" data-notification-target="badge"></span>
 *         <span class="visually-hidden" data-notification-target="unread"><span data-notification-target="unreadCount">3</span> unread</span>
 *         <div data-notification-target="empty" hidden>No new notifications</div>
 *         <div data-notification-target="item"><form method="post" action="/notifications/…/dismiss">…</form></div>
 *     </div>
 */
export default class extends Controller {
    static targets = ['item', 'badge', 'unread', 'unreadCount', 'empty'];

    static values = { count: Number };

    #forgotten = new Set();

    async dismiss(event) {
        const form = event.target;

        if (!(form instanceof HTMLFormElement)) {
            return;
        }

        event.preventDefault();

        // A second click while the first request is in flight would dismiss (and count down) twice.
        if (form.dataset.pending) {
            return;
        }

        form.dataset.pending = 'true';

        if (!(await this.#post(form))) {
            delete form.dataset.pending;
            // Let the server handle it the no-JavaScript way (redirect back), so the user is never stuck.
            form.submit();

            return;
        }

        this.dispatch('dismissed', { detail: { url: form.action } });
    }

    forget({ detail: { url } }) {
        // The URL identifies the notification; the card and the bell may both show it.
        if (this.#forgotten.has(url)) {
            return;
        }

        this.#forgotten.add(url);

        for (const item of this.itemTargets) {
            if (item.querySelector('form')?.action === url) {
                item.remove();
            }
        }

        this.countValue = Math.max(0, this.countValue - 1);

        if (this.hasEmptyTarget && this.itemTargets.length === 0) {
            this.emptyTarget.hidden = false;
        }
    }

    countValueChanged(count) {
        if (this.hasUnreadCountTarget) {
            this.unreadCountTarget.textContent = String(count);
        }

        for (const element of [...this.badgeTargets, ...this.unreadTargets]) {
            element.hidden = count < 1;
        }
    }

    async #post(form) {
        try {
            const response = await fetch(form.action, {
                method: 'POST',
                headers: { Accept: 'application/json' },
                body: new FormData(form),
            });

            return response.status === 204;
        } catch {
            return false;
        }
    }
}
