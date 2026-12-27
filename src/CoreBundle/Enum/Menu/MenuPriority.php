<?php

declare(strict_types=1);

/*
 * This file is part of Augias project.
 *
 * (c) Pierre du Plessis <open-source@solidworx.co>
 * (c) HERC SI <opensource@herc-si.fr>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Augias\CoreBundle\Enum\Menu;

/**
 * Sidebar order, highest first:
 *
 *     Tableau de bord
 *     Ventes : Devis — Factures — Avoirs — Paiements — Clients
 *     Achats : Factures d'achat — Fournisseurs
 *     Gestion : Catalogue — Comptabilité — Rapports
 *     Paramètres, at the foot
 *
 * The value is a *builder* priority, not a position: it decides the order the
 * menu builders run in, and items land in the sidebar in the order they are
 * added. The headings come with their first entry, so the entries of a section
 * must keep consecutive priorities.
 *
 * @see \Augias\CoreBundle\Menu\SidebarSection
 */
enum MenuPriority: int
{
    case PRIORITY_DASHBOARD = 100;

    case PRIORITY_QUOTE = 90;

    case PRIORITY_INVOICE = 89;

    case PRIORITY_CREDIT_NOTE = 88;

    case PRIORITY_PAYMENT = 87;

    /** Clients and suppliers are one record — see Client::$isClient / $isSupplier. */
    case PRIORITY_CLIENT = 86;

    case PRIORITY_BILL = 80;

    case PRIORITY_SUPPLIER = 79;

    case PRIORITY_CATALOG = 70;

    case PRIORITY_ACCOUNTING = 69;

    case PRIORITY_REPORT = 68;

    case PRIORITY_SYSTEM = 10;

    /** Once every entry is there, to put them in another order. */
    case PRIORITY_INCOME_AND_EXPENSES = 0;
}
