import { Controller } from '@hotwired/stimulus';

/**
 * Says that a form holds changes nobody saved. A setting looks switched the
 * moment it is clicked, long before the button that saves it.
 *
 * Compared with the values as they were, so undoing a change takes the notice
 * away again.
 */
/* stimulusFetch: 'lazy' */
export default class UnsavedChanges extends Controller<HTMLFormElement> {
    static targets = ['notice'];

    declare readonly noticeTargets: HTMLElement[];

    private initial: string | null = null;

    connect(): void {
        // Read at the first touch rather than now: the select boxes and
        // editors rewrite their field while the page settles.
        this.element.addEventListener('pointerdown', this.remember, true);
        this.element.addEventListener('focusin', this.remember, true);
        this.element.addEventListener('input', this.compare);
        this.element.addEventListener('change', this.compare);
    }

    disconnect(): void {
        this.element.removeEventListener('pointerdown', this.remember, true);
        this.element.removeEventListener('focusin', this.remember, true);
        this.element.removeEventListener('input', this.compare);
        this.element.removeEventListener('change', this.compare);
    }

    private remember = (): void => {
        this.initial ??= this.values();
    };

    private compare = (): void => {
        if (this.initial === null) {
            return;
        }

        const changed = this.values() !== this.initial;

        this.noticeTargets.forEach((notice) => {
            notice.hidden = !changed;
        });
    };

    private values(): string {
        return JSON.stringify(Array.from(
            new FormData(this.element),
            ([name, value]) => [name, value instanceof File ? `${value.name}:${value.size}` : value]
        ));
    }
}
