import { Controller } from '@hotwired/stimulus';

interface TomSelectLike {
    setValue(value: string): void;
}

interface FoundAddress {
    label: string;
    street: string;
    postcode: string;
    city: string;
}

/**
 * Searches a French address in the Base Adresse Nationale as it is typed, and
 * fills the street, postcode and city of the address with the one picked
 * (Rémi, 30/11/2026). The fields are found by name: `prefix[street1]`,
 * `prefix[zip]`, `prefix[city]`, and `prefix[country]` set to France when
 * there is one.
 *
 * The city is filled before the postcode, so that the postcode-city
 * controller, seeing the postcode change, finds it among the postcode's towns
 * and locks it. Asked of the application (`_clients_addresses`), which asks
 * the IGN: the person typing is not shown to the service.
 */
/* stimulusFetch: 'lazy' */
export default class AddressSearch extends Controller<HTMLElement> {
    static targets = ['input', 'list'];

    static values = {
        url: String,
        prefix: String,
        empty: String,
    };

    declare inputTarget: HTMLInputElement;
    declare listTarget: HTMLElement;
    declare urlValue: string;
    declare prefixValue: string;
    declare emptyValue: string;

    private timer: number | undefined;

    private results: FoundAddress[] = [];

    private active = -1;

    private asked = 0;

    connect(): void {
        this.inputTarget.addEventListener('input', this.typed);
        this.inputTarget.addEventListener('keydown', this.key);
        this.inputTarget.addEventListener('blur', this.blurred);
    }

    disconnect(): void {
        window.clearTimeout(this.timer);
        this.inputTarget.removeEventListener('input', this.typed);
        this.inputTarget.removeEventListener('keydown', this.key);
        this.inputTarget.removeEventListener('blur', this.blurred);
    }

    private typed = (): void => {
        window.clearTimeout(this.timer);
        const query = this.inputTarget.value.trim();

        if (query.length < 4) {
            this.show([]);

            return;
        }

        this.timer = window.setTimeout(() => void this.search(query), 250);
    };

    private async search(query: string): Promise<void> {
        const asked = ++this.asked;
        let found: FoundAddress[] = [];

        try {
            const response = await fetch(`${this.urlValue}?q=${encodeURIComponent(query)}`, { headers: { Accept: 'application/json' } });
            const type = response.headers.get('Content-Type') ?? '';
            if (response.ok && type.includes('json')) {
                found = await response.json();
            }
        } catch {
            found = [];
        }

        // An older answer arriving after a newer one.
        if (asked !== this.asked) {
            return;
        }

        this.show(found, true);
    }

    private show(found: FoundAddress[], answered = false): void {
        this.results = found;
        this.active = -1;

        const items: HTMLElement[] = found.map((address, index) => {
            const item = document.createElement('button');
            item.type = 'button';
            item.className = 'dropdown-item text-wrap';
            item.setAttribute('role', 'option');
            item.textContent = address.label;
            // mousedown, before the input's blur closes the list.
            item.addEventListener('mousedown', (event) => {
                event.preventDefault();
                this.pick(index);
            });

            return item;
        });

        if (answered && found.length === 0 && this.emptyValue) {
            const none = document.createElement('span');
            none.className = 'dropdown-item-text text-secondary small';
            none.textContent = this.emptyValue;
            items.push(none);
        }

        this.listTarget.replaceChildren(...items);
        const open = items.length > 0;
        this.listTarget.classList.toggle('show', open);
        this.inputTarget.setAttribute('aria-expanded', open ? 'true' : 'false');
    }

    private key = (event: KeyboardEvent): void => {
        if (this.results.length === 0) {
            return;
        }

        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            const step = event.key === 'ArrowDown' ? 1 : -1;
            this.active = (this.active + step + this.results.length) % this.results.length;
            this.listTarget.querySelectorAll<HTMLElement>('[role="option"]').forEach((item, index) => {
                item.classList.toggle('active', index === this.active);
                item.setAttribute('aria-selected', index === this.active ? 'true' : 'false');
            });
        } else if (event.key === 'Enter' && this.active >= 0) {
            // Picks the address instead of sending the form.
            event.preventDefault();
            this.pick(this.active);
        } else if (event.key === 'Escape') {
            this.show([]);
        }
    };

    private blurred = (): void => {
        window.setTimeout(() => this.show([]), 150);
    };

    private pick(index: number): void {
        const address = this.results[index];
        if (!address) {
            return;
        }

        const country = this.field('country');
        if (country instanceof HTMLSelectElement && country.value !== 'FR') {
            this.set(country, 'FR');
            // The country is an autocomplete widget, which does not see the
            // select change under it: without this it still showed no
            // country (Rémi, 11/12/2026). On the next frame too, as a live
            // component may rebuild the widget once it hears the change.
            const widget = (): TomSelectLike | undefined => (country as HTMLSelectElement & { tomselect?: TomSelectLike }).tomselect;
            widget()?.setValue('FR');
            requestAnimationFrame(() => widget()?.setValue('FR'));
        }

        this.set(this.field('street1'), address.street);
        this.set(this.field('city'), address.city);
        this.set(this.field('zip'), address.postcode);

        this.inputTarget.value = '';
        this.show([]);
    }

    private set(field: Element | null, value: string): void {
        if (!(field instanceof HTMLInputElement || field instanceof HTMLSelectElement)) {
            return;
        }

        field.value = value;
        // Live components, validation and the postcode-city controller listen to these.
        field.dispatchEvent(new Event('input', { bubbles: true }));
        field.dispatchEvent(new Event('change', { bubbles: true }));
    }

    private field(name: string): Element | null {
        const scope = this.element.closest('form') ?? document;

        return scope.querySelector(`[name="${CSS.escape(`${this.prefixValue}[${name}]`)}"]`);
    }
}
