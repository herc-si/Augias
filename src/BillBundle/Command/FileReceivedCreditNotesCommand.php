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

namespace Augias\BillBundle\Command;

use Augias\BillBundle\Entity\Bill;
use Augias\BillBundle\Manager\BillManager;
use Augias\BillBundle\Repository\BillRepository;
use Augias\CoreBundle\Company\CompanySelector;
use Augias\ElectronicInvoicingBundle\Entity\ElectronicInvoiceReceipt;
use Doctrine\ORM\EntityManagerInterface;
use SolidWorx\Platform\PlatformBundle\Console\Command;
use Symfony\Component\Console\Attribute\AsCommand;
use Throwable;
use function in_array;
use function sprintf;

/**
 * Files the supplier credit notes received before they were filed at all:
 * they were left among the documents received. Each becomes a credit note
 * among the purchases, set against the purchase it corrects when the one it
 * names is here — those received before the number of that invoice was kept
 * name none, and are set against a purchase by hand.
 *
 * Run once after the update, and again at will: a credit note already filed
 * is left alone.
 *
 * @see \Augias\BillBundle\Tests\Command\FileReceivedCreditNotesCommandTest
 */
#[AsCommand(
    name: 'augias:bills:file-received-credit-notes',
    description: 'File the supplier credit notes received electronically and never filed',
)]
final class FileReceivedCreditNotesCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly BillRepository $bills,
        private readonly BillManager $billManager,
        private readonly CompanySelector $companySelector,
    ) {
        parent::__construct();
    }

    protected function handle(): int
    {
        $waiting = [];
        $filters = $this->entityManager->getFilters();
        $companyFilter = $filters->isEnabled('company');

        if ($companyFilter) {
            $filters->disable('company');
        }

        try {
            $receipts = $this->entityManager->getRepository(ElectronicInvoiceReceipt::class)
                ->createQueryBuilder('r')
                ->leftJoin(Bill::class, 'b', 'WITH', 'b.electronicInvoiceReceipt = r')
                ->andWhere('b.id IS NULL')
                ->andWhere('r.documentTypeCode IN (:creditNotes)')
                ->setParameter('creditNotes', ElectronicInvoiceReceipt::CREDIT_NOTE_TYPE_CODES)
                ->getQuery()
                ->getResult();

            foreach ($receipts as $receipt) {
                $waiting[] = [$receipt->getId(), $receipt->getCompany()->getId()];
            }
        } finally {
            if ($companyFilter) {
                $filters->enable('company');
            }
        }

        $this->entityManager->clear();
        $filed = 0;

        foreach ($waiting as [$receiptId, $companyId]) {
            $this->companySelector->switchCompany($companyId);

            try {
                $receipt = $this->entityManager->find(ElectronicInvoiceReceipt::class, $receiptId);

                if (! $receipt instanceof ElectronicInvoiceReceipt || ! in_array($receipt->getDocumentTypeCode(), ElectronicInvoiceReceipt::CREDIT_NOTE_TYPE_CODES, true)
                    || $this->bills->findOneBy(['electronicInvoiceReceipt' => $receipt]) instanceof Bill) {
                    continue;
                }

                $this->billManager->createFromReceipt($receipt);
                ++$filed;
            } catch (Throwable $e) {
                $this->io->error(sprintf('Could not file received credit note %s: %s', (string) $receiptId, $e->getMessage()));
            } finally {
                $this->entityManager->clear();
                $this->companySelector->reset();
            }
        }

        $this->io->success(sprintf('Filed %d received credit note(s).', $filed));

        return self::SUCCESS;
    }
}
