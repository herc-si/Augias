import { Controller } from '@hotwired/stimulus';

/**
 * Small page gestures that used to be inline handlers, which the CSP refuses:
 * `page#print`, `page#back`, and `page#submit` on a field whose change sends
 * its form.
 */
export default class Page extends Controller<HTMLElement> {
    print(): void {
        window.print();
    }

    back(): void {
        window.history.back();
    }

    submit(event: Event): void {
        const field = event.currentTarget as HTMLInputElement | HTMLSelectElement;
        field.form?.requestSubmit();
    }
}
