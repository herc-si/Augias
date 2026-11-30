import { Controller } from '@hotwired/stimulus';

/**
 * Keeps only digits in a SIRET or SIREN input, and no more than it has (14 or
 * 9; Rémi, 30/11/2026). Not a maxlength: a SIRET pasted with its spaces
 * (« 123 456 789 00012 ») would be cut before the spaces were taken out.
 */
/* stimulusFetch: 'lazy' */
export default class DigitsOnly extends Controller<HTMLInputElement> {
    static values = {
        max: Number,
    };

    declare maxValue: number;

    connect(): void {
        this.element.addEventListener('input', this.clean);
        this.clean();
    }

    disconnect(): void {
        this.element.removeEventListener('input', this.clean);
    }

    private clean = (): void => {
        const value = this.element.value;
        const digits = value.replace(/\D+/g, '').slice(0, this.maxValue || undefined);

        if (digits !== value) {
            this.element.value = digits;
        }
    };
}
