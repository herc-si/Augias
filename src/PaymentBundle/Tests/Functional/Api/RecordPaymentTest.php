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

namespace Augias\PaymentBundle\Tests\Functional\Api;

use Augias\AccountingBundle\AccountingSettings;
use Augias\AccountingBundle\Regime\Fr\MicroEntrepriseRegime;
use Augias\ApiBundle\Test\ApiTestCase;
use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\CoreBundle\Company\CompanySelector;
use Augias\CoreBundle\Test\Factory\CompanyFactory;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Entity\Line;
use Augias\InvoiceBundle\Enum\InvoiceStatus;
use Augias\InvoiceBundle\Test\Factory\InvoiceFactory;
use Augias\PaymentBundle\Entity\Payment;
use Augias\PaymentBundle\Test\Factory\PaymentMethodFactory;
use Augias\SettingsBundle\SystemConfig;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\HttpFoundation\Response;

#[Group('functional')]
final class RecordPaymentTest extends ApiTestCase
{
    protected function getResourceClass(): string
    {
        return Payment::class;
    }

    public function testRecordPayment(): void
    {
        $client = ClientFactory::createOne(['currencyCode' => 'USD']);
        $invoice = InvoiceFactory::createOne(['status' => InvoiceStatus::Pending, 'client' => $client]);

        PaymentMethodFactory::createOne([
            'factoryName' => 'offline',
            'enabled' => true,
            'internal' => false,
        ]);

        $response = self::$client->request('POST', $this->getIriFromResource($invoice) . '/payments', [
            'json' => ['amount' => 1000, 'currency' => 'USD'],
            'headers' => ['content-type' => 'application/ld+json', 'accept' => 'application/ld+json'],
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $result = $response->toArray(false);

        self::assertArrayHasKey('id', $result);
        self::assertSame('captured', $result['status']);
        self::assertSame(1000, $result['totalAmount']);
        self::assertSame('USD', $result['currencyCode']);
    }

    /**
     * A part payment leaves the rest due: the invoice used to be marked paid
     * at the first payment, whatever its amount, and the rest could no longer
     * be recorded (test instance, 01/12/2026).
     */
    public function testAPartPaymentLeavesTheRestDue(): void
    {
        $client = ClientFactory::createOne(['currencyCode' => 'EUR']);
        $entityManager = self::getContainer()->get('doctrine.orm.entity_manager');
        // Built with a line: a total set alone is recomputed from the lines on save.
        $invoice = new Invoice();
        $invoice->setCompany($client->getCompany());
        $invoice->setClient($client);
        $invoice->setStatus(InvoiceStatus::Pending);
        $invoice->setInvoiceId('FACT-PART-1');
        $invoice->setInvoiceDate(new DateTimeImmutable('today'));
        $invoice->addLine(new Line()->setDescription('Consulting')->setPrice(10600)->setQty(1));
        $entityManager->persist($invoice);
        $entityManager->flush();

        PaymentMethodFactory::createOne([
            'factoryName' => 'offline',
            'enabled' => true,
            'internal' => false,
        ]);

        self::$client->request('POST', $this->getIriFromResource($invoice) . '/payments', [
            'json' => ['amount' => 5000, 'currency' => 'EUR'],
            'headers' => ['content-type' => 'application/ld+json', 'accept' => 'application/ld+json'],
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $saved = $this->reload($invoice);
        self::assertSame(InvoiceStatus::Pending, $saved->getStatus());
        self::assertSame('5600', (string) $saved->getBalance());
    }

    /**
     * The day the money came in is the date the books record: left out, it
     * is today; a transfer received last week keeps last week (02/12/2026).
     */
    public function testThePaymentKeepsTheDayGiven(): void
    {
        $client = ClientFactory::createOne(['currencyCode' => 'USD']);
        $invoice = InvoiceFactory::createOne(['status' => InvoiceStatus::Pending, 'client' => $client]);
        PaymentMethodFactory::createOne(['factoryName' => 'offline', 'enabled' => true, 'internal' => false]);
        $lastWeek = new DateTimeImmutable('today')->modify('-7 days')->format('Y-m-d');

        $response = self::$client->request('POST', $this->getIriFromResource($invoice) . '/payments', [
            'json' => ['amount' => 1000, 'currency' => 'USD', 'paidDate' => $lastWeek],
            'headers' => ['content-type' => 'application/ld+json', 'accept' => 'application/ld+json'],
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $payment = self::getContainer()->get('doctrine.orm.entity_manager')->getRepository(Payment::class)->findOneBy(['invoice' => $invoice->getId()]);
        self::assertInstanceOf(Payment::class, $payment);
        self::assertSame($lastWeek, $payment->getCompleted()?->format('Y-m-d'));
        self::assertArrayHasKey('id', $response->toArray(false));
    }

    public function testAPaymentCannotBeDatedInTheFuture(): void
    {
        $client = ClientFactory::createOne(['currencyCode' => 'USD']);
        $invoice = InvoiceFactory::createOne(['status' => InvoiceStatus::Pending, 'client' => $client]);
        PaymentMethodFactory::createOne(['factoryName' => 'offline', 'enabled' => true, 'internal' => false]);

        self::$client->request('POST', $this->getIriFromResource($invoice) . '/payments', [
            'json' => ['amount' => 1000, 'currency' => 'USD', 'paidDate' => new DateTimeImmutable('tomorrow')->format('Y-m-d')],
            'headers' => ['content-type' => 'application/ld+json', 'accept' => 'application/ld+json'],
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    private function reload(Invoice $invoice): Invoice
    {
        self::getContainer()->get('doctrine.orm.entity_manager')->refresh($invoice);

        return $invoice;
    }

    /**
     * Recorded outside the books, a private customer's payment would make
     * Augias an uncertified cash register: refused until a regime is chosen.
     */
    public function testAPrivateCustomersPaymentNeedsTheBooks(): void
    {
        $config = self::getContainer()->get(SystemConfig::class);
        $config->set(AccountingSettings::REGIME, '');
        $config->set(AccountingSettings::VAT_EXEMPT, '0');

        $client = ClientFactory::createOne(['currencyCode' => 'USD', 'isCompany' => false]);
        $invoice = InvoiceFactory::createOne(['status' => InvoiceStatus::Pending, 'client' => $client]);

        PaymentMethodFactory::createOne([
            'factoryName' => 'offline',
            'enabled' => true,
            'internal' => false,
        ]);

        $response = self::$client->request('POST', $this->getIriFromResource($invoice) . '/payments', [
            'json' => ['amount' => 1000, 'currency' => 'USD'],
            'headers' => ['content-type' => 'application/ld+json', 'accept' => 'application/ld+json'],
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertStringContainsString('art. 286', $response->getContent(false));

        $config->set(AccountingSettings::REGIME, MicroEntrepriseRegime::CODE);

        self::$client->request('POST', $this->getIriFromResource($invoice) . '/payments', [
            'json' => ['amount' => 1000, 'currency' => 'USD'],
            'headers' => ['content-type' => 'application/ld+json', 'accept' => 'application/ld+json'],
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
    }

    public function testCannotRecordPaymentForDraftInvoice(): void
    {
        $client = ClientFactory::createOne(['currencyCode' => 'USD']);
        $invoice = InvoiceFactory::createOne(['status' => InvoiceStatus::Draft, 'client' => $client]);

        PaymentMethodFactory::createOne([
            'factoryName' => 'offline',
            'enabled' => true,
            'internal' => false,
        ]);

        self::$client->request(
            'POST',
            $this->getIriFromResource($invoice) . '/payments',
            [
                'json' => ['amount' => 1000, 'currency' => 'USD'],
                'headers' => [
                    'content-type' => 'application/ld+json',
                    'accept' => 'application/ld+json',
                ],
            ]
        );

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    public function testRecordPaymentForForeignCompanyInvoice(): void
    {
        $otherCompany = CompanyFactory::new()->create();
        self::getContainer()->get(CompanySelector::class)->switchCompany($otherCompany->getId());
        $foreignClient = ClientFactory::createOne(['company' => $otherCompany]);
        $foreignInvoice = InvoiceFactory::createOne(['client' => $foreignClient, 'status' => InvoiceStatus::Pending]);
        self::getContainer()->get(CompanySelector::class)->switchCompany($this->company->getId());

        PaymentMethodFactory::createOne([
            'factoryName' => 'offline',
            'enabled' => true,
            'internal' => false,
        ]);

        self::$client->request(
            'POST',
            $this->getIriFromResource($foreignInvoice) . '/payments',
            [
                'json' => ['amount' => 1000, 'currency' => 'USD'],
                'headers' => [
                    'content-type' => 'application/ld+json',
                    'accept' => 'application/ld+json',
                ],
            ]
        );

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }
}
