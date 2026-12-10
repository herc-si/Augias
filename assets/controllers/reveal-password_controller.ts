import { Controller } from '@hotwired/stimulus';

const MASK = '••••••••';

/**
 * Shows or hides a password printed on the installation review. Was an
 * inline script: the CSP refuses those.
 */
/* stimulusFetch: 'lazy' */
export default class RevealPassword extends Controller<HTMLElement> {
    toggle(event: Event): void {
        const button = event.currentTarget as HTMLElement;
        const password = this.element.querySelector<HTMLElement>('.password-masked');

        if (!password) {
            return;
        }

        const hidden = password.textContent === MASK;
        password.textContent = hidden ? (password.dataset.password ?? '') : MASK;
        button.querySelector('.icon-eye')?.classList.toggle('d-none', hidden);
        button.querySelector('.icon-eye-off')?.classList.toggle('d-none', !hidden);
    }
}
