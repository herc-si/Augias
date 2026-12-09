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

namespace Augias\UserBundle\Onboarding\Journey;

/**
 * The steps of the setup journey, in the order they are taken (Rémi,
 * 23/11/2026): who the company is before anything is sent in its name, then
 * the second factor. Electronic invoicing and a first invoice were steps too,
 * until 30/11/2026: signing up was too long, and an invoice made there had
 * no recipient and its client no SIRET.
 *
 * Electronic invoicing came back on 09/12/2026, as one screen that connects
 * the platform or is left for later: without it, a company finished the
 * journey on "everything is set up" believing it was invoicing
 * electronically, when nothing went out and nothing came in.
 */
enum SetupStep: string
{
    case Company = 'company';
    case Identity = 'identity';
    case ElectronicInvoicing = 'einvoicing';
    case Documents = 'documents';
    case Security = 'security';
}
