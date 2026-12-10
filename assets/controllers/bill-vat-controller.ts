/*
 * This file is part of Augias project.
 *
 * (c) HERC SI <opensource@herc-si.fr>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

import { Controller } from '@hotwired/stimulus';

/**
 * The purchase form of a company in franchise en base: the VAT questions
 * only show for a supplier established abroad, the amount only once the
 * invoice is said to bear VAT, and the notice that VAT is owed only for a
 * service bought without any.
 *
 * @stimulusFetch lazy
 */
export default class BillVatController extends Controller<HTMLFormElement> {
    static targets: string[] = ['abroad', 'tax', 'owed'];

    declare abroadTarget: HTMLElement;
    declare taxTarget: HTMLElement;
    declare owedTarget: HTMLElement;
    declare hasAbroadTarget: boolean;

    connect(): void {
        this.update();
    }

    update(): void {
        if (!this.hasAbroadTarget) {
            return;
        }

        const supplier = this.element.querySelector<HTMLSelectElement>('select[name="bill[supplier]"]');
        const abroad = supplier?.selectedOptions[0]?.dataset.abroad === '1';
        const chargesVat = this.element.querySelector<HTMLInputElement>('input[name="bill[chargesVat]"]:checked')?.value;
        const supplyType = this.element.querySelector<HTMLSelectElement>('select[name="bill[supplyType]"]')?.value;

        this.abroadTarget.classList.toggle('d-none', !abroad);
        this.taxTarget.classList.toggle('d-none', !abroad || chargesVat !== 'yes');
        this.owedTarget.classList.toggle('d-none', !abroad || chargesVat !== 'no' || supplyType !== 'services');
    }
}
