import { Controller } from '@hotwired/stimulus';

/**
 * Dismisses notifications without a page reload.
 *
 * Every × is a small POST form, so dismissing works without JavaScript. This controller intercepts the
 * submit, posts the form with fetch and, on 204, removes the notification everywhere it is shown (bell,
 * card, banner) and counts the bell badge down. Any other outcome falls back to the plain form submit.
 *
 *     <div data-controller="notification"
 *          data-notification-count-value="3"
 *          data-action="submit->notification#dismiss notification:dismissed@window->notification#forget">
 *         <span data-notification-target="badge">3<span class="visually-hidden"> unread</span></span>
 *         <div data-notification-target="item"><form method="post" action="/notifications/…/dismiss">…</form></div>
 *     </div>
 */
export default class extends Controller {
    static targets = ['item', 'badge'];

    static values = { count: Number };

    async dismiss(event) {
        const form = event.target;

        if (!(form instanceof HTMLFormElement)) {
            return;
        }

        event.preventDefault();

        if (!(await this.#post(form))) {
            // Let the server handle it the no-JavaScript way (redirect back), so the user is never stuck.
            form.submit();

            return;
        }

        this.dispatch('dismissed', { detail: { url: form.action } });
    }

    forget({ detail: { url } }) {
        for (const item of this.itemTargets) {
            if (item.querySelector('form')?.action === url) {
                item.remove();
                this.countValue = Math.max(0, this.countValue - 1);
            }
        }
    }

    countValueChanged(count) {
        if (!this.hasBadgeTarget) {
            return;
        }

        this.badgeTarget.firstChild.nodeValue = String(count);
        this.badgeTarget.hidden = count < 1;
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
