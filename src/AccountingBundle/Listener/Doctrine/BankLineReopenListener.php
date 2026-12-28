<?php

declare(strict_types=1);

/*
 * This file is part of Augias project.
 *
 * (c) HERC SI <opensource@herc-si.fr>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Augias\AccountingBundle\Listener\Doctrine;

use Augias\AccountingBundle\Entity\LedgerEntry;
use Augias\AccountingBundle\Repository\BankTransactionRepository;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\Events;

/**
 * A bank line tied to an entry that is deleted is a line to deal with again.
 *
 * @see \Augias\AccountingBundle\Tests\Bank\LineFilerTest
 */
#[AsEntityListener(event: Events::preRemove, entity: LedgerEntry::class)]
final readonly class BankLineReopenListener
{
    public function __construct(
        private BankTransactionRepository $transactions,
    ) {
    }

    public function preRemove(LedgerEntry $entry): void
    {
        $this->transactions->findOneBy(['ledgerEntry' => $entry])?->reopen();
    }
}
