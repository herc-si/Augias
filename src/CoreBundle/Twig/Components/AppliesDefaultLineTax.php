<?php

declare(strict_types=1);

/*
 * This file is part of Augias project.
 *
 * (c) Pierre du Plessis <open-source@solidworx.co>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Augias\CoreBundle\Twig\Components;

use Augias\ClientBundle\Entity\Client;
use Augias\TaxBundle\Entity\Tax;
use Symfony\UX\LiveComponent\Attribute\PreReRender;
use function is_array;
use function is_string;

/**
 * A line added to a document opens with the VAT it most likely bears, see
 * DefaultLineTax. Works on the form values, like ManagesNoteLines.
 *
 * The using component has `$defaultLineTax` and `$clientRepository`.
 *
 * @property array<string, mixed> $formValues
 */
trait AppliesDefaultLineTax
{
    /**
     * After ManagesNoteLines opened the first line (priority 5), before the
     * form is submitted (priority 0). A line just added is the only one with
     * no value at all: the others came back from the browser.
     */
    #[PreReRender(priority: 4)]
    public function openNewLinesWithTheDefaultTax(): void
    {
        $lines = $this->formValues['lines'] ?? null;

        if (! is_array($lines)) {
            return;
        }

        foreach ($lines as $key => $line) {
            if ([] === $line) {
                $lines[$key] = $this->defaultTaxValues();
            } elseif (is_array($line) && ($line['disbursement'] ?? false) && isset($line['taxes'])) {
                // Re-billed to the euro: it carries no tax, and the form
                // refuses one the line only opened with.
                $lines[$key]['taxes'] = [];
            }
        }

        $this->formValues['lines'] = $lines;
    }

    /**
     * @return array{taxes?: list<array{tax: string}>}
     */
    private function defaultTaxValues(): array
    {
        $clientId = $this->formValues['client'] ?? null;
        $client = is_string($clientId) && '' !== $clientId ? $this->clientRepository->find($clientId) : null;
        $tax = $this->defaultLineTax->forClient($client instanceof Client ? $client : null);

        return $tax instanceof Tax ? ['taxes' => [['tax' => (string) $tax->getId()]]] : [];
    }
}
