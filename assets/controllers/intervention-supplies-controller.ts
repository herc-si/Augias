import { Controller } from '@hotwired/stimulus';

/**
 * The products used and hours spent on an intervention: a line is added from
 * the catalogue, for time, or blank.
 */
/* stimulusFetch: 'lazy' */
export default class InterventionSupplies extends Controller<HTMLElement> {
    static targets = ['list', 'row', 'template'];

    static values = {
        index: Number,
    };

    declare readonly listTarget: HTMLElement;

    declare readonly templateTarget: HTMLTemplateElement;

    declare indexValue: number;

    addProduct(event: Event): void {
        const picker = event.currentTarget as HTMLSelectElement;
        const option = picker.selectedOptions[0];

        if (!option || option.value === '') {
            return;
        }

        this.append({ product: option.value, description: option.dataset.name ?? '', unit: option.dataset.unit ?? '' }, 'qty');

        // The same one can be picked again.
        picker.value = '';
    }

    add(event: Event): void {
        const { product = '', description = '', unit = '' } = (event.currentTarget as HTMLElement).dataset;

        this.append({ product, description, unit }, description === '' ? 'description' : 'qty');
    }

    remove(event: Event): void {
        (event.currentTarget as HTMLElement).closest('[data-intervention-supplies-target="row"]')?.remove();
        // Nothing was typed: said, for the warning before leaving the page.
        this.listTarget.dispatchEvent(new Event('change', { bubbles: true }));
    }

    private append(values: Record<string, string>, focus: string): void {
        const holder = document.createElement('template');

        holder.innerHTML = this.templateTarget.innerHTML.replace(/__supply__/g, String(this.indexValue));
        this.indexValue++;

        const row = holder.content.firstElementChild;

        if (!row) {
            return;
        }

        this.listTarget.append(row);

        Object.entries({ qty: '1', ...values }).forEach(([name, value]) => {
            const field = this.field(row, name);

            if (field && value !== '') {
                field.value = value;
            }
        });

        const field = this.field(row, focus);

        field?.focus();
        field?.dispatchEvent(new Event('change', { bubbles: true }));

        if (field instanceof HTMLInputElement) {
            field.select();
        }
    }

    private field(row: Element, name: string): HTMLInputElement | HTMLSelectElement | null {
        return row.querySelector<HTMLInputElement | HTMLSelectElement>(`[name$="[${name}]"]`);
    }
}
