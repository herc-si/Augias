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

namespace Augias\InvoiceBundle\Tests\Listener\Workflow;

use Augias\ClientBundle\Entity\Client;
use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\ClientBundle\Test\Factory\ContactFactory;
use Augias\CoreBundle\Entity\Discount;
use Augias\ElectronicInvoicingBundle\Entity\ElectronicInvoiceProviderSetting;
use Augias\ElectronicInvoicingBundle\Manager\ElectronicInvoiceManager;
use Augias\ElectronicInvoicingBundle\Manager\ElectronicInvoiceManagerInterface;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Augias\InvoiceBundle\Action\Transition\Send;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Entity\Line;
use Augias\InvoiceBundle\Enum\InvoiceStatus;
use Augias\InvoiceBundle\Listener\Workflow\SendIssuedInvoiceElectronicallyListener;
use Augias\InvoiceBundle\Manager\ElectronicInvoiceDelivery;
use Augias\InvoiceBundle\Model\Graph;
use Augias\InvoiceBundle\Test\Factory\InvoiceFactory;
use Augias\SettingsBundle\SystemConfig;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Workflow\WorkflowInterface;
use function assert;

/**
 * To a business client, issuing an invoice is depositing it on the platform,
 * whichever way it was issued, and once: sending it by email afterwards, or
 * asking again, does not deposit it a second time (30/11/2026).
 */
#[CoversClass(SendIssuedInvoiceElectronicallyListener::class)]
#[CoversClass(ElectronicInvoiceDelivery::class)]
#[CoversClass(ElectronicInvoiceManager::class)]
final class SendIssuedInvoiceElectronicallyListenerTest extends KernelTestCase
{
    use EnsureApplicationInstalled;

    protected function setUp(): void
    {
        parent::setUp();

        self::getContainer()->get(SystemConfig::class)->set(SystemConfig::ELECTRONIC_INVOICING_CONFIG_PATH, '1');

        $setting = new ElectronicInvoiceProviderSetting();
        $setting->setCompany($this->company)->setName('Test')->setProvider('test_provider')->setSettings([])->setActive(true);

        $this->entityManager()->persist($setting);
        $this->entityManager()->flush();
    }

    public function testIssuingAnInvoiceToABusinessDepositsIt(): void
    {
        $invoice = $this->draft($this->business());

        $this->workflow()->apply($invoice, Graph::TRANSITION_ACCEPT);
        $this->entityManager()->flush();
        $this->entityManager()->refresh($invoice);

        self::assertCount(1, $invoice->getElectronicInvoiceSubmissions());
        self::assertTrue($invoice->getElectronicInvoiceSubmissions()->first()->isSuccess());
    }

    public function testAnInvoiceToAPrivateIndividualIsNotDeposited(): void
    {
        $invoice = $this->draft(ClientFactory::createOne(['company' => $this->company, 'currencyCode' => 'EUR', 'isCompany' => false]));

        $this->workflow()->apply($invoice, Graph::TRANSITION_ACCEPT);
        $this->entityManager()->flush();

        self::assertCount(0, $invoice->getElectronicInvoiceSubmissions());
    }

    /**
     * "Send" issues the draft, which deposits it, then asks how the deposit
     * went for its flash: one deposit, not two.
     */
    public function testSendingADraftDepositsItOnce(): void
    {
        $invoice = $this->draft($this->business());
        $send = self::getContainer()->get(Send::class);
        assert($send instanceof Send);

        $send(new Request(), $invoice);
        $this->entityManager()->refresh($invoice);

        self::assertCount(1, $invoice->getElectronicInvoiceSubmissions());
    }

    /**
     * Emailed again, asked again by hand: the platform already has it.
     */
    public function testAnAcceptedInvoiceIsNeverDepositedAgain(): void
    {
        $invoice = $this->draft($this->business());
        $this->workflow()->apply($invoice, Graph::TRANSITION_ACCEPT);
        $this->entityManager()->flush();

        $manager = self::getContainer()->get(ElectronicInvoiceManagerInterface::class);
        assert($manager instanceof ElectronicInvoiceManagerInterface);
        $manager->send($invoice);
        $manager->send($invoice);
        $this->entityManager()->refresh($invoice);

        self::assertCount(1, $invoice->getElectronicInvoiceSubmissions());
        self::assertTrue($manager->wasAccepted($invoice));
    }

    /**
     * The form issues a new invoice before its first save: the workflow saves
     * it on the way, so it goes at the transition, and the form, asking after
     * saving, learns how it went without sending it again.
     */
    public function testANewInvoiceIssuedFromTheFormGoesOnce(): void
    {
        $invoice = new Invoice();
        $invoice->setClient($this->business());
        $invoice->setInvoiceDate(new DateTimeImmutable());
        $invoice->addLine(new Line()->setDescription('Audit')->setPrice(10_000)->setQty(1));

        $this->workflow()->apply($invoice, Graph::TRANSITION_NEW);
        $this->workflow()->apply($invoice, Graph::TRANSITION_ACCEPT);
        $this->entityManager()->persist($invoice);
        $this->entityManager()->flush();

        $delivery = self::getContainer()->get(ElectronicInvoiceDelivery::class);
        assert($delivery instanceof ElectronicInvoiceDelivery);
        self::assertSame(['success', 'einvoicing.send.success'], $delivery->sendIfEligible($invoice));
        self::assertCount(1, $invoice->getElectronicInvoiceSubmissions());
    }

    private function business(): Client
    {
        $client = ClientFactory::createOne(['company' => $this->company, 'currencyCode' => 'EUR']);
        $client->setSiret('12345678900012');
        $this->entityManager()->flush();

        return $client;
    }

    private function draft(Client $client): Invoice
    {
        $invoice = InvoiceFactory::createOne([
            'company' => $this->company,
            'client' => $client,
            'status' => InvoiceStatus::Draft,
            'discount' => new Discount(),
            'invoiceId' => '',
            'lines' => [new Line()->setDescription('Audit')->setPrice(10_000)->setQty(1)],
        ]);
        $invoice->addUser(ContactFactory::createOne(['client' => $client, 'email' => 'buyer@example.com']));
        $this->entityManager()->flush();

        return $invoice;
    }

    private function workflow(): WorkflowInterface
    {
        $workflow = self::getContainer()->get('state_machine.invoice');
        assert($workflow instanceof WorkflowInterface);

        return $workflow;
    }

    private function entityManager(): EntityManagerInterface
    {
        $entityManager = self::getContainer()->get('doctrine')->getManager();
        assert($entityManager instanceof EntityManagerInterface);

        return $entityManager;
    }
}
