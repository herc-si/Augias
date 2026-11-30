import { Controller } from '@hotwired/stimulus';

/**
 * Offers the city once a French postcode is typed (Rémi, 30/11/2026): on the
 * postcode input, it finds the city input of the same address by name
 * (`…[zip]` → `…[city]`), fills it when the postcode serves one town, and
 * lists the towns to choose from when it serves several. A city already
 * typed is never replaced; one this controller filled is.
 *
 * The towns come from the application (`_clients_towns`), not from an outside
 * service: nothing typed leaves the server.
 */
/* stimulusFetch: 'lazy' */
export default class PostcodeCity extends Controller<HTMLInputElement> {
    static values = {
        url: String,
    };

    declare urlValue: string;

    private filled: string | null = null;

    private lastPostcode = '';

    connect(): void {
        this.element.addEventListener('input', this.lookUp);
    }

    disconnect(): void {
        this.element.removeEventListener('input', this.lookUp);
    }

    private lookUp = async (): Promise<void> => {
        const postcode = this.element.value.replace(/\s+/g, '');

        if (!/^\d{5}$/.test(postcode) || postcode === this.lastPostcode) {
            return;
        }

        this.lastPostcode = postcode;

        // Abroad, a French postcode means nothing.
        const country = this.sibling('country');
        if (country instanceof HTMLSelectElement && country.value !== '' && country.value !== 'FR') {
            return;
        }

        const city = this.sibling('city');
        if (!(city instanceof HTMLInputElement)) {
            return;
        }

        let towns: string[];
        try {
            const response = await fetch(this.urlValue.replace('00000', postcode), { headers: { Accept: 'application/json' } });
            if (!response.ok) {
                return;
            }
            towns = await response.json();
        } catch {
            return;
        }

        this.offer(city, towns);

        const untouched = city.value.trim() === '' || city.value === this.filled;

        if (towns.length === 1 && untouched) {
            this.fill(city, towns[0]);
        } else if (towns.length > 1 && city.value === this.filled) {
            // Filled for an earlier postcode: one of these towns now.
            this.fill(city, '');
        }
    };

    private fill(city: HTMLInputElement, value: string): void {
        city.value = value;
        this.filled = value;
        // Live components and validation listen to these.
        city.dispatchEvent(new Event('input', { bubbles: true }));
        city.dispatchEvent(new Event('change', { bubbles: true }));
    }

    private offer(city: HTMLInputElement, towns: string[]): void {
        const id = `${city.id || city.name}-towns`;
        let list = document.getElementById(id);

        if (!(list instanceof HTMLDataListElement)) {
            list = document.createElement('datalist');
            list.id = id;
            city.insertAdjacentElement('afterend', list);
        }

        list.replaceChildren(...towns.map((town) => new Option(town)));
        city.setAttribute('list', id);
        city.placeholder = towns.length > 1 ? towns.slice(0, 3).join(', ') + (towns.length > 3 ? '…' : '') : city.placeholder;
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
