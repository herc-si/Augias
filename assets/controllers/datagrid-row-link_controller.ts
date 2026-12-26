import { Controller } from '@hotwired/stimulus';

/**
 * Opens a list's row wherever it is clicked. What is clickable in the row
 * keeps its own job, and text being selected is not a click.
 *
 * Not lazy: until it is there, a tap on a row does nothing.
 */
export default class DatagridRowLink extends Controller<HTMLElement> {
    open(event: MouseEvent): void {
        const target = event.target as HTMLElement;

        if (event.defaultPrevented || target.closest('a, button, input, select, textarea, label, .dropdown-menu, .col-checkbox, .modal')) {
            return;
        }

        const href = target.closest<HTMLElement>('tr[data-href]')?.dataset.href;

        if (!href || window.getSelection()?.toString()) {
            return;
        }

        if (event.ctrlKey || event.metaKey) {
            window.open(href, '_blank', 'noopener');

            return;
        }

        window.location.assign(href);
    }
}
