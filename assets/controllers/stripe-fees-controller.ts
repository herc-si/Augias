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
 * Asks whether a purchase is for the Stripe fees already counted, only when
 * the supplier is Stripe — told by name, as StripeSupplier does.
 *
 * @stimulusFetch lazy
 */
export default class StripeFeesController extends Controller<HTMLFormElement> {
    static targets: string[] = ['name', 'question'];

    declare nameTargets: HTMLElement[];
    declare questionTarget: HTMLElement;
    declare hasQuestionTarget: boolean;

    connect(): void {
        this.update();
    }

    update(): void {
        if (!this.hasQuestionTarget) {
            return;
        }

        const stripe = this.nameTargets.some((field) => {
            const select = field.querySelector<HTMLSelectElement>('select');
            const name = select ? select.selectedOptions[0]?.text : field.querySelector<HTMLInputElement>('input')?.value;

            return /\bstripe\b/i.test(name ?? '');
        });

        this.questionTarget.classList.toggle('d-none', !stripe);
    }
}
