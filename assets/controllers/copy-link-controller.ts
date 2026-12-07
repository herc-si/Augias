import { Controller } from '@hotwired/stimulus';

/**
 * Copies a link and says so on the button. Browsers only give the clipboard to
 * pages served over HTTPS: elsewhere (an instance on a local network), or when
 * they refuse it, the link is shown to be copied by hand.
 */
/* stimulusFetch: 'lazy' */
export default class CopyLink extends Controller<HTMLButtonElement> {
    static targets = ['label'];

    static values = {
        url: String,
        copied: String,
        prompt: String,
    };

    declare readonly labelTarget: HTMLElement;

    declare urlValue: string;

    declare copiedValue: string;

    declare promptValue: string;

    private label = '';

    private timeout?: number;

    connect(): void {
        this.label = this.labelTarget.textContent ?? '';
    }

    disconnect(): void {
        window.clearTimeout(this.timeout);
        this.labelTarget.textContent = this.label;
    }

    async copy(): Promise<void> {
        try {
            await navigator.clipboard.writeText(this.urlValue);
        } catch {
            window.prompt(this.promptValue, this.urlValue);

            return;
        }

        this.labelTarget.textContent = this.copiedValue;
        window.clearTimeout(this.timeout);
        this.timeout = window.setTimeout(() => {
            this.labelTarget.textContent = this.label;
        }, 2500);
    }
}
