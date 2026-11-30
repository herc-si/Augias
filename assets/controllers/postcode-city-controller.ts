import { Controller } from '@hotwired/stimulus';

/**
 * A French address's city is one of its postcode's towns (Rémi, 30/11/2026).
 *
 * On the postcode input, this finds the city input of the same address by name
 * (`…[zip]` → `…[city]`). Once a known postcode is typed, the city becomes a
 * list of its towns — the one town chosen already, or one to pick — and
 * nothing else can be typed; changing the postcode empties it. The server says
 * no to any other city too (CityOfPostcode).
 *
 * Left free: an address abroad, a postcode the list does not know (a CEDEX
 * one, mostly), and, until its postcode is changed, an address saved before
 * whose city is not one of the list.
 *
 * The towns come from the application (`_clients_towns`): nothing typed
 * leaves the server.
 */
/* stimulusFetch: 'lazy' */
export default class PostcodeCity extends Controller<HTMLInputElement> {
    static values = {
        url: String,
        choose: String,
        unknown: String,
    };

    declare urlValue: string;
    declare chooseValue: string;
    declare unknownValue: string;

    private select: HTMLSelectElement | null = null;

    private note: HTMLElement | null = null;

    private lastPostcode: string | null = null;

    private country: Element | null = null;

    connect(): void {
        this.element.addEventListener('input', this.changed);
        this.country = this.sibling('country');
        this.country?.addEventListener('change', this.changed);
        void this.lookUp(true);
    }

    disconnect(): void {
        this.element.removeEventListener('input', this.changed);
        this.country?.removeEventListener('change', this.changed);
        this.unlock();
    }

    private changed = (): void => {
        void this.lookUp(false);
    };

    private async lookUp(initial: boolean): Promise<void> {
        const city = this.sibling('city');
        if (!(city instanceof HTMLInputElement)) {
            return;
        }

        const country = this.country;
        if (country instanceof HTMLSelectElement && country.value !== '' && country.value !== 'FR') {
            this.lastPostcode = null;
            this.unlock();
            this.warn(false);

            return;
        }

        const postcode = this.element.value.replace(/\s+/g, '');

        if (!/^\d{5}$/.test(postcode)) {
            // The postcode is being changed: the town chosen for the old one goes.
            if (!initial && this.select) {
                this.unlock();
                this.set(city, '');
            }
            this.lastPostcode = null;
            this.warn(false);

            return;
        }

        // The same postcode, unless the city was changed beside the list
        // (an address picked from the national base).
        if (postcode === this.lastPostcode && (!this.select || this.select.value === city.value)) {
            return;
        }

        this.lastPostcode = postcode;

        let towns: string[];
        try {
            const response = await fetch(this.urlValue.replace('00000', postcode), { headers: { Accept: 'application/json' } });
            const type = response.headers.get('Content-Type') ?? '';
            if (!response.ok || !type.includes('json')) {
                return;
            }
            towns = await response.json();
        } catch {
            return;
        }

        // Typed further while the answer came.
        if (this.element.value.replace(/\s+/g, '') !== postcode) {
            return;
        }

        if (towns.length === 0) {
            this.unlock();
            this.warn(!initial);

            return;
        }

        this.warn(false);

        const current = city.value.trim();
        const match = towns.find((town) => normalise(town) === normalise(current));

        // Saved before, with a city the list does not have: left as it is
        // until the postcode is changed.
        if (initial && current !== '' && match === undefined) {
            return;
        }

        this.lock(city, towns, match ?? (towns.length === 1 ? towns[0] : ''));
    }

    private lock(city: HTMLInputElement, towns: string[], value: string): void {
        if (!this.select || !this.select.isConnected) {
            this.select = document.createElement('select');
            this.select.className = 'form-select';
            this.select.setAttribute('data-live-ignore', '');
            if (city.id) {
                const label = document.querySelector(`label[for="${CSS.escape(city.id)}"]`);
                if (label) {
                    this.select.setAttribute('aria-label', label.textContent?.trim() ?? '');
                }
            }
            this.select.addEventListener('change', () => {
                if (this.select) {
                    this.set(city, this.select.value);
                }
            });
            city.insertAdjacentElement('afterend', this.select);
        }

        const options: HTMLOptionElement[] = [];
        if (towns.length > 1) {
            options.push(new Option(this.chooseValue || '…', ''));
        }
        towns.forEach((town) => options.push(new Option(town, town)));
        this.select.replaceChildren(...options);
        this.select.value = value;

        // Kept out of the way, and out of Live's re-renders, while the list
        // stands in for it.
        city.hidden = true;
        city.setAttribute('data-live-ignore', '');

        if (city.value !== value) {
            this.set(city, value);
        }
    }

    private unlock(): void {
        const city = this.sibling('city');

        if (city instanceof HTMLInputElement) {
            city.hidden = false;
            city.removeAttribute('data-live-ignore');
        }

        this.select?.remove();
        this.select = null;
    }

    private warn(on: boolean): void {
        const city = this.sibling('city');

        if (!on || !(city instanceof HTMLInputElement)) {
            this.note?.remove();
            this.note = null;

            return;
        }

        if (!this.note || !this.note.isConnected) {
            this.note = document.createElement('div');
            this.note.className = 'form-hint text-warning small mt-1';
            this.note.setAttribute('data-live-ignore', '');
            city.insertAdjacentElement('afterend', this.note);
        }

        this.note.textContent = this.unknownValue;
    }

    private set(city: HTMLInputElement, value: string): void {
        city.value = value;
        // Live components and validation listen to these.
        city.dispatchEvent(new Event('input', { bubbles: true }));
        city.dispatchEvent(new Event('change', { bubbles: true }));
    }

    private sibling(field: string): Element | null {
        const name = this.element.name;
        const target = name.replace(/\[zip\]$/, `[${field}]`);

        if (target === name) {
            return null;
        }

        const scope = this.element.form ?? document;

        return scope.querySelector(`[name="${CSS.escape(target)}"]`);
    }
}

/** As the server compares towns (Towns::normalise). */
function normalise(name: string): string {
    return name
        .normalize('NFD')
        .replace(/[̀-ͯ]/g, '')
        .toLowerCase()
        .replace(/[\s'’-]+/g, ' ')
        .trim()
        .replace(/\bst\b/g, 'saint')
        .replace(/\bste\b/g, 'sainte');
}
