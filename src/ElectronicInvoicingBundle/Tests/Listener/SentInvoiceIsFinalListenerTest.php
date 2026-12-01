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

namespace Augias\ElectronicInvoicingBundle\Tests\Listener;

use Augias\ElectronicInvoicingBundle\Entity\ElectronicInvoiceSubmission;
use Augias\ElectronicInvoicingBundle\Listener\SentInvoiceIsFinalListener;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Enum\InvoiceStatus;
use Augias\InvoiceBundle\Model\Graph;
use Augias\InvoiceBundle\Test\Factory\InvoiceFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Workflow\Registry;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Through the real workflow, for a company without an accounting regime —
 * the one the regime's own guard leaves open.
 */
#[CoversClass(SentInvoiceIsFinalListener::class)]
final class SentInvoiceIsFinalListenerTest extends KernelTestCase
{
    use EnsureApplicationInstalled;

    private WorkflowInterface $workflow;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workflow = self::getContainer()->get(Registry::class)->get(new Invoice(), 'invoice');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function transitions(): iterable
    {
        yield 'cancel' => [Graph::TRANSITION_CANCEL];
        yield 'edit' => [Graph::TRANSITION_EDIT];
    }

    #[DataProvider('transitions')]
    public function testAnInvoiceTheClientReceivedIsFinal(string $transition): void
    {
        $invoice = $this->sent('fr:203');

        self::assertFalse($this->workflow->can($invoice, $transition));

        $blockers = iterator_to_array($this->workflow->buildTransitionBlockerList($invoice, $transition));
        self::assertCount(1, $blockers);
        self::assertStringContainsString('credit note', $blockers[0]->getMessage());
    }

    #[DataProvider('transitions')]
    public function testOneThePlatformRejectedCanBeCorrected(string $transition): void
    {
        self::assertTrue($this->workflow->can($this->sent('fr:213'), $transition));
    }

    #[DataProvider('transitions')]
    public function testOneThatFailedToLeaveCanBeCorrected(string $transition): void
    {
        self::assertTrue($this->workflow->can($this->sent(null, false), $transition));
    }

    #[DataProvider('transitions')]
    public function testOneNeverSentElectronicallyIsLeftToTheRegime(string $transition): void
    {
        self::assertTrue($this->workflow->can(InvoiceFactory::createOne(['status' => InvoiceStatus::Pending]), $transition));
    }

    private function sent(?string $statusCode, bool $success = true): Invoice
    {
        $invoice = InvoiceFactory::createOne(['status' => InvoiceStatus::Pending]);

        $submission = new ElectronicInvoiceSubmission();
        $submission->setInvoice($invoice)->setProvider('super_pdp')->setSuccess($success)->setStatusCode($statusCode);
        $invoice->getElectronicInvoiceSubmissions()->add($submission);

        $entityManager = self::getContainer()->get('doctrine.orm.entity_manager');
        $entityManager->persist($submission);
        $entityManager->flush();

        return $invoice;
    }
}
