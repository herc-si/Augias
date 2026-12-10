import { Controller } from '@hotwired/stimulus';

/**
 * Asks before a form is sent: `data-controller="confirm"` and
 * `data-confirm-message-value` on the form, `data-action="confirm#ask"`
 * (a form's default event is submit). Replaces `onsubmit="return confirm()"`,
 * which the CSP refuses.
 */
export default class Confirm extends Controller<HTMLElement> {
    static values = { message: String };

    declare messageValue: string;

    ask(event: Event): void {
        if (!window.confirm(this.messageValue)) {
            event.preventDefault();
            event.stopImmediatePropagation();
        }
    }
}
