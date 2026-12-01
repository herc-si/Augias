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

namespace Augias\BillBundle\Tests\Command;

use Augias\BillBundle\Command\FileReceivedCreditNotesCommand;
use Augias\BillBundle\Entity\Bill;
use Augias\BillBundle\Enum\BillKind;
use Augias\CoreBundle\Company\CompanySelector;
use Augias\ElectronicInvoicingBundle\Entity\ElectronicInvoiceReceipt;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Brick\Math\BigInteger;
use PHPUnit\Framework\Attributes\CoversClass;
use SolidWorx\Platform\PlatformBundle\Console\IO;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\LazyCommand;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Credit notes received before they were filed at all are filed once, as
 * credit notes; the documents that are not credit notes are left alone.
 */
#[CoversClass(FileReceivedCreditNotesCommand::class)]
final class FileReceivedCreditNotesCommandTest extends KernelTestCase
{
    use EnsureApplicationInstalled;

    public function testCreditNotesLeftAmongTheDocumentsReceivedAreFiledOnce(): void
    {
        $creditNote = $this->receipt('cn-1', 381);
        $invoice = $this->receipt('inv-1', 380);

        self::assertStringContainsString('Filed 1 received credit note(s).', $this->fileCreditNotes());

        $selector = self::getContainer()->get(CompanySelector::class);
        $selector->switchCompany($this->company->getId());
        $entityManager = self::getContainer()->get('doctrine.orm.entity_manager');

        $bill = $entityManager->getRepository(Bill::class)->findOneBy(['electronicInvoiceReceipt' => $entityManager->find(ElectronicInvoiceReceipt::class, $creditNote->getId())]);
        self::assertInstanceOf(Bill::class, $bill);
        self::assertSame(BillKind::CreditNote, $bill->getKind());
        self::assertNull($entityManager->getRepository(Bill::class)->findOneBy(['electronicInvoiceReceipt' => $entityManager->find(ElectronicInvoiceReceipt::class, $invoice->getId())]));

        self::assertStringContainsString('Filed 0 received credit note(s).', $this->fileCreditNotes());
    }

    private function receipt(string $reference, int $typeCode): ElectronicInvoiceReceipt
    {
        $receipt = new ElectronicInvoiceReceipt()
            ->setCompany($this->company)
            ->setProvider('super_pdp')
            ->setExternalReference($reference)
            ->setInvoiceNumber(mb_strtoupper($reference))
            ->setSellerName('Tricatel')
            ->setTotalAmount(BigInteger::of(999))
            ->setCurrencyCode('EUR')
            ->setDocumentTypeCode($typeCode);

        $entityManager = self::getContainer()->get('doctrine.orm.entity_manager');
        $entityManager->persist($receipt);
        $entityManager->flush();

        return $receipt;
    }

    private function fileCreditNotes(): string
    {
        $command = new Application(self::$kernel)->find('augias:bills:file-received-credit-notes');
        $command = $command instanceof LazyCommand ? $command->getCommand() : $command;
        self::assertInstanceOf(FileReceivedCreditNotesCommand::class, $command);

        $input = new ArrayInput([]);
        $output = new BufferedOutput();
        $command->setIo(new IO($input, $output));

        self::assertSame(0, $command->run($input, $output));

        return $output->fetch();
    }
}
