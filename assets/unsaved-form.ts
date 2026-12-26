/**
 * Asks before a form being filled in is left: on a phone, the bar at the foot
 * of the screen is one stray tap away, and what was typed went with the page.
 *
 * Two ways out are watched. A link is asked about here, everywhere the same.
 * The browser asks by itself for the others (its back button, a closed tab),
 * where it can: an iPhone does not.
 *
 * "Cancel", saving, and any button of the page are meant: nothing is asked.
 */
const FORMS = '.form-page form, .billing-form-container, form[data-controller~="unsaved-changes"]';
const CANCEL = '.form-page-actions a, .billing-form-actions a, a[data-unsaved-cancel]';

let typed = false;
let meant = false;

const typing = (event: Event): void => {
    const field = event.target;

    // What a script fills in was not typed, nor is a search a value to lose.
    if (!event.isTrusted || !(field instanceof HTMLElement) || !field.closest(FORMS) || field.matches('[type="search"]')) {
        return;
    }

    typed = true;
    meant = false;
};

const leavesThePage = (link: HTMLAnchorElement, event: MouseEvent): boolean => {
    if (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
        return false;
    }

    if ((link.target !== '' && link.target !== '_self') || link.hasAttribute('download') || !link.protocol.startsWith('http')) {
        return false;
    }

    // A place in this same page.
    return link.hash === '' && !link.href.endsWith('#') || link.pathname !== window.location.pathname;
};

export const watchUnsavedForms = (): void => {
    const question = document.querySelector<HTMLMetaElement>('meta[name="unsaved-form"]')?.content;

    if (!question) {
        return;
    }

    document.addEventListener('input', typing, true);
    document.addEventListener('change', typing, true);
    document.addEventListener('submit', () => {
        meant = true;
    }, true);

    // On the window, before any other script acts on the click.
    window.addEventListener('click', (event) => {
        const target = event.target instanceof Element ? event.target : null;

        if (target?.closest('button, input[type="submit"]')) {
            meant = true;

            return;
        }

        const link = target?.closest<HTMLAnchorElement>('a[href]');

        if (!typed || !link || !leavesThePage(link, event)) {
            return;
        }

        if (link.matches(CANCEL) || window.confirm(question)) {
            typed = false;

            return;
        }

        event.preventDefault();
        event.stopImmediatePropagation();
    }, true);

    window.addEventListener('beforeunload', (event) => {
        if (typed && !meant) {
            event.preventDefault();
        }
    });
};
