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

namespace Augias\SaasBundle\Subscription;

use Augias\AccountingBundle\Entity\LedgerEntry;
use Augias\BillBundle\Entity\Bill;
use Augias\ClientBundle\Entity\Client;
use Augias\CoreBundle\Entity\Company;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\QuoteBundle\Entity\Quote;
use Doctrine\DBAL\Connection;
use Symfony\Bridge\Doctrine\Types\UlidType;
use function array_all;
use function sprintf;

/**
 * Whether nothing was ever recorded in a company.
 *
 * A pending subscription no longer says so: a company its agency paid for has
 * one too once the agency stops, with its invoices in it. "Abandon this
 * company" deletes at once, without notice or archive.
 *
 * Read straight from the tables, so that archived records count.
 */
final readonly class NeverUsedCompany
{
    private const array TABLES = [
        Client::TABLE_NAME,
        Quote::TABLE_NAME,
        Invoice::TABLE_NAME,
        Bill::TABLE_NAME,
        LedgerEntry::TABLE_NAME,
    ];

    public function __construct(
        private Connection $connection,
    ) {
    }

    public function isSatisfiedBy(Company $company): bool
    {
        return array_all(
            self::TABLES,
            fn (string $table): bool => false === $this->connection->fetchOne(
                sprintf('SELECT 1 FROM %s WHERE company_id = :company LIMIT 1', $table),
                ['company' => $company->getId()],
                ['company' => UlidType::NAME],
            ),
        );
    }
}
