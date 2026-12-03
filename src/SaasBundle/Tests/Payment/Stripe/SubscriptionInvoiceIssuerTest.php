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

namespace Augias\SaasBundle\Tests\Payment\Stripe;

use Augias\BillBundle\Entity\Bill;
use Augias\BillBundle\Enum\BillPaymentMethod;
use Augias\BillBundle\Enum\BillStatus;
use Augias\BillBundle\Storage\BillDocuments;
use Augias\ClientBundle\Entity\Client;
use Augias\CoreBundle\Company\CompanySelector;
use Augias\CoreBundle\Entity\Company;
use Augias\CoreBundle\Test\Factory\CompanyFactory;
use Augias\CoreBundle\Test\Traits\DoctrineTestTrait;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Enum\InvoiceStatus;
use Augias\PaymentBundle\Entity\Payment;
use Augias\PaymentBundle\Test\Factory\PaymentMethodFactory;
use Augias\SaasBundle\Payment\Stripe\StripeApi;
use Augias\SaasBundle\Payment\Stripe\SubscriptionInvoiceIssuer;
use Augias\TaxBundle\Test\Factory\TaxIdentifierFactory;
use Augias\Test\SaasKernel;
use DateTimeImmutable;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use SolidWorx\Platform\SaasBundle\Entity\Plan;
use SolidWorx\Platform\SaasBundle\Entity\Subscription;
use SolidWorx\Platform\SaasBundle\Enum\SubscriptionStatus;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Contracts\Translation\TranslatorInterface;
use function array_fill;
use function array_map;
use function array_values;
use function file_get_contents;
use function strrpos;
use function strtok;
use function substr;

/**
 * A subscription payment collected by Stripe becomes HERC SI's own invoice,
 * paid, in HERC SI's company and sequence, sent to the subscriber.
 */
#[CoversClass(SubscriptionInvoiceIssuer::class)]
#[Group('functional')]
#[Group('saas-kernel')]
final class SubscriptionInvoiceIssuerTest extends KernelTestCase
{
    use DoctrineTestTrait;

    private Company $billing;

    private Subscription $subscription;

    private Company $subscriber;

    /**
     * @var array<string, mixed> what Stripe answers differently from now on
     */
    private array $stripeOverrides = [];

    #[Override]
    protected static function getKernelClass(): string
    {
        return SaasKernel::class;
    }

    public function testAPaymentBecomesAPaidInvoiceOfTheBillingCompany(): void
    {
        $issuer = $this->issuer(1);

        $invoice = $issuer->issue('in_1');

        self::assertInstanceOf(Invoice::class, $invoice);
        $this->em->clear();
        $invoice = $this->em->find(Invoice::class, $invoice->getId());
        self::assertInstanceOf(Invoice::class, $invoice);

        self::assertTrue($invoice->getCompany()->getId()->equals($this->billing->getId()));
        self::assertSame(InvoiceStatus::Paid, $invoice->getStatus());
        self::assertSame('1200', (string) $invoice->getTotal()->toBigInteger());
        self::assertSame('Boulangerie Martin', $invoice->getClient()?->getName());
        self::assertSame('123456789', $invoice->getClient()->getSiren());
        self::assertSame('contact@boulangerie.fr', $invoice->getClient()->getContacts()->first()->getEmail());
        self::assertStringContainsString('Solo', (string) $invoice->getLines()->first()->getDescription());
        self::assertStringContainsString('01/09/2026', (string) $invoice->getLines()->first()->getDescription());
        self::assertEmailCount(1);

        // The email says what was billed and that it is paid, not only how much.
        $email = self::getMailerMessage();
        self::assertNotNull($email);
        $translator = self::getContainer()->get('translator');
        self::assertInstanceOf(TranslatorInterface::class, $translator);
        self::assertEmailHtmlBodyContains($email, (string) $invoice->getLines()->first()->getDescription());
        self::assertEmailHtmlBodyContains($email, $translator->trans('invoice.paid', [], 'email'));
        self::assertEmailHtmlBodyNotContains($email, $translator->trans('invoice.pay_now', [], 'email'));
    }

    /**
     * Stripe says "subscription_update" for a trial ended early too, which
     * bills a full period: not a change of plan (FACT-19-2026, app-test).
     */
    public function testATrialEndedEarlyIsBilledAsTheSubscription(): void
    {
        $invoice = $this->issuer(1, ['billing_reason' => 'subscription_update'])->issue('in_1');

        self::assertInstanceOf(Invoice::class, $invoice);
        self::assertStringNotContainsString('prorat', (string) $invoice->getLines()->first()->getDescription());
        self::assertStringContainsString('Solo', (string) $invoice->getLines()->first()->getDescription());
    }

    /**
     * An upgrade: the old plan's unused part credited, the new plan's rest
     * of the period charged. The line names the plan charged.
     */
    /**
     * A Stripe test clock moved forward reports a payment in the future: the
     * invoice is dated today, or the e-invoicing platform refuses it (BT-2).
     */
    public function testAPaymentReportedInTheFutureIsInvoicedToday(): void
    {
        $invoice = $this->issuer(1, ['status_transitions' => ['paid_at' => 1_801_440_000]])->issue('in_1');

        self::assertInstanceOf(Invoice::class, $invoice);
        self::assertSame(new DateTimeImmutable()->format('Y-m-d'), $invoice->getInvoiceDate()->format('Y-m-d'));
    }

    public function testAChangeOfPlanIsBilledAsSuch(): void
    {
        $invoice = $this->issuer(1, [
            'billing_reason' => 'subscription_update',
            'amount_paid' => 500,
            'lines' => ['data' => [
                ['amount' => -500, 'proration' => true, 'price' => ['id' => 'price_unknown_old'], 'period' => ['start' => 1_789_000_000, 'end' => 1_790_856_000]],
                ['amount' => 1000, 'proration' => true, 'price' => ['id' => 'price_inv_solo'], 'period' => ['start' => 1_789_000_000, 'end' => 1_790_856_000]],
            ]],
        ])->issue('in_1');

        self::assertInstanceOf(Invoice::class, $invoice);
        $description = (string) $invoice->getLines()->first()->getDescription();
        self::assertStringContainsString('prorat', $description);
        self::assertStringContainsString('Solo', $description);
    }

    public function testAPaymentDeliveredTwiceIsInvoicedOnce(): void
    {
        $issuer = $this->issuer(2);
        $first = $issuer->issue('in_1');
        $second = $issuer->issue('in_1');

        self::assertNotNull($first);
        self::assertSame($first->getId()?->toString(), $second?->getId()?->toString());
        self::assertCount(1, $this->em->getRepository(Payment::class)->findBy(['reference' => 'in_1']));
    }

    public function testNothingIsInvoicedWhenNothingWasPaid(): void
    {
        self::assertNull($this->issuer(1, ['amount_paid' => 0])->issue('in_1'));
    }

    public function testAClientAlreadyInHerCsiBooksIsReused(): void
    {
        $issuer = $this->issuer(2);
        $first = $issuer->issue('in_1');
        $second = $issuer->issue('in_2');

        self::assertNotNull($first);
        self::assertNotNull($second);
        self::assertNotSame($first->getId()?->toString(), $second->getId()?->toString());
        self::assertSame($first->getClient()?->getId()?->toString(), $second->getClient()?->getId()?->toString());
    }

    /**
     * The client keeps every address the subscriber paid from; the invoice
     * goes to the one that paid it (test instance, 26/11/2026: FACT-17 went
     * to three test accounts sharing a SIREN).
     */
    public function testTheInvoiceGoesOnlyToTheAddressThatPaid(): void
    {
        $issuer = $this->issuer(2);
        self::assertNotNull($issuer->issue('in_1'));

        $this->stripeOverrides = ['customer_email' => 'compta@boulangerie.fr'];
        $second = $issuer->issue('in_2');

        self::assertNotNull($second);
        self::assertCount(2, $second->getClient()?->getContacts() ?? []);
        self::assertSame(['compta@boulangerie.fr'], array_map(static fn ($contact): ?string => $contact->getEmail(), array_values($second->getUsers()->toArray())));
    }

    public function testACardPaymentIsRecordedAsSuchEvenWithoutAMethodSetUp(): void
    {
        $issuer = $this->issuer(1, withMethod: false);

        $invoice = $issuer->issue('in_1');

        self::assertNotNull($invoice);
        $payment = $this->em->getRepository(Payment::class)->findOneBy(['reference' => 'in_1']);
        self::assertInstanceOf(Payment::class, $payment);
        self::assertSame('stripe', $payment->getMethod()?->getGatewayName());
        self::assertTrue($payment->getMethod()->isInternal());
        self::assertTrue($payment->getMethod()->getCompany()->getId()->equals($this->billing->getId()));
    }

    public function testTheClientFollowsWhatTheSubscriberDeclaresNow(): void
    {
        $issuer = $this->issuer(2, withSiren: false);

        $first = $issuer->issue('in_1');
        self::assertNotNull($first);
        $clientId = $first->getClient()?->getId();
        self::assertFalse($first->getClient()->isCompany());

        // The subscriber fills in their SIREN and moves after the first payment.
        $this->companySelector()->reset();
        TaxIdentifierFactory::createOne(['company' => $this->subscriber, 'client' => null, 'label' => 'SIREN', 'value' => '123456789']);
        $this->stripeOverrides = ['customer_address' => ['line1' => '8 place Bellecour', 'line2' => null, 'postal_code' => '69002', 'city' => 'Lyon', 'country' => 'FR']];

        $second = $issuer->issue('in_2');
        self::assertNotNull($second);
        $this->em->clear();
        $client = $this->em->find(Client::class, $clientId);
        self::assertInstanceOf(Client::class, $client);

        self::assertTrue($client->isCompany());
        self::assertSame('123456789', $client->getSiren());
        self::assertCount(1, $client->getAddresses());
        self::assertSame('8 place Bellecour', $client->getAddresses()->first()->getStreet1());
        self::assertCount(1, $client->getContacts());
    }

    /**
     * The address the subscriber's platform registered goes on the client,
     * so HERC SI's e-invoice is delivered there and not to a SIREN the
     * French directory may not list (test instance, 19/11/2026).
     */
    public function testTheSubscribersElectronicAddressGoesOnTheClient(): void
    {
        $issuer = $this->issuer(1);
        TaxIdentifierFactory::createOne(['company' => $this->subscriber, 'client' => null, 'label' => 'Adresse électronique', 'value' => '315143296_92569']);

        $invoice = $issuer->issue('in_1');
        self::assertNotNull($invoice);

        $address = null;

        foreach ($invoice->getClient()?->getTaxIdentifiers() ?? [] as $identifier) {
            if ($identifier->getLabel() === 'Adresse électronique') {
                $address = $identifier->getValue();
            }
        }

        self::assertSame('315143296_92569', $address);
    }

    /**
     * The subscriber's Augias holds the purchase too, already paid by card:
     * HERC SI as the supplier, the same number, once (19/11/2026).
     */
    public function testTheSubscriberHasThePurchasePaidByCard(): void
    {
        $issuer = $this->issuer(2);
        TaxIdentifierFactory::createOne(['company' => $this->billing, 'client' => null, 'label' => 'SIREN', 'value' => '315143296']);

        $invoice = $issuer->issue('in_1');
        self::assertNotNull($invoice);
        $issuer->issue('in_1');

        $this->companySelector()->reset();
        $this->em->clear();

        $bills = $this->em->getRepository(Bill::class)->findBy(['company' => $this->subscriber->getId()]);
        self::assertCount(1, $bills);

        $bill = $bills[0];
        self::assertSame($invoice->getInvoiceId(), $bill->getBillNumber());
        self::assertSame(BillStatus::Paid, $bill->getStatus());
        self::assertSame('HERC SI', $bill->getSupplier()->getName());
        self::assertSame('315143296', $bill->getSupplier()->getSiren());
        self::assertTrue($bill->getSupplier()->isSupplier());

        $payment = $bill->getPayments()->first();
        self::assertNotFalse($payment);
        self::assertSame(BillPaymentMethod::CreditCard, $payment->getMethod());
        self::assertSame('in_1', $payment->getReference());
        self::assertTrue($bill->getBalance()->isZero());

        // HERC SI's PDF on the purchase from the start, not only once the
        // e-invoice arrives.
        self::assertSame('application/pdf', $bill->getDocumentMimeType());
        $document = self::getContainer()->get(BillDocuments::class)->path($bill);
        self::assertNotNull($document);
        self::assertStringStartsWith('%PDF', (string) file_get_contents($document));
    }

    private function seed(bool $withMethod = true, bool $withSiren = true): void
    {
        $billing = CompanyFactory::createOne(['name' => 'HERC SI']);
        $this->billing = $this->em->find(Company::class, $billing->getId()) ?? self::fail();
        if ($withMethod) {
            PaymentMethodFactory::createOne(['company' => $this->billing, 'name' => 'Stripe', 'gatewayName' => 'stripe', 'factoryName' => 'offline']);
        }

        $subscriber = CompanyFactory::createOne(['name' => 'Boulangerie Martin']);
        $subscriber = $this->em->find(Company::class, $subscriber->getId()) ?? self::fail();
        $this->subscriber = $subscriber;
        if ($withSiren) {
            TaxIdentifierFactory::createOne(['company' => $subscriber, 'client' => null, 'label' => 'SIREN', 'value' => '123456789']);
        }

        $plan = new Plan()->setName('Solo')->setPlanId('price_inv_solo')->setPrice(1200);
        $this->em->persist($plan);
        $this->subscription = new Subscription()
            ->setSubscriber($subscriber)
            ->setPlan($plan)
            ->setStatus(SubscriptionStatus::ACTIVE)
            ->setSubscriptionId('sub_inv')
            ->setStartDate(new DateTimeImmutable('2026-09-01'))
            ->setEndDate(new DateTimeImmutable('2026-10-01'));
        $this->em->persist($this->subscription);
        $this->em->flush();
    }

    /**
     * Stripe answers the invoice asked for, as many times as it is asked.
     * The API is replaced before anything is created: creating a company
     * opens its subscription, which instantiates the payment integration.
     *
     * @param array<string, mixed> $overrides
     */
    private function issuer(int $calls, array $overrides = [], bool $withMethod = true, bool $withSiren = true): SubscriptionInvoiceIssuer
    {
        self::ensureKernelShutdown();
        self::bootKernel();
        $this->setupDoctrine();

        $factory = function (string $method, string $url) use ($overrides): JsonMockResponse {
            $path = strtok($url, '?');
            $id = substr($path, strrpos($path, '/') + 1);

            return new JsonMockResponse($this->stripeInvoice(['id' => $id] + $this->stripeOverrides + $overrides));
        };
        self::getContainer()->set(StripeApi::class, new StripeApi(new MockHttpClient(array_fill(0, $calls, $factory), 'https://api.stripe.com/v1/')));

        $this->seed($withMethod, $withSiren);
        $_SERVER['AUGIAS_SAAS_BILLING_COMPANY'] = $_ENV['AUGIAS_SAAS_BILLING_COMPANY'] = $this->billing->getId()->toString();

        $issuer = self::getContainer()->get(SubscriptionInvoiceIssuer::class);
        self::assertInstanceOf(SubscriptionInvoiceIssuer::class, $issuer);

        return $issuer;
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function stripeInvoice(array $overrides = []): array
    {
        return $overrides + [
            'id' => 'in_1',
            'status' => 'paid',
            'amount_paid' => 1200,
            'currency' => 'eur',
            'billing_reason' => 'subscription_cycle',
            'subscription' => 'sub_inv',
            'subscription_details' => ['metadata' => ['subscription_id' => $this->subscription->getId()->toBase58()]],
            'customer_email' => 'contact@boulangerie.fr',
            'customer_name' => 'Claire Martin',
            'customer_address' => ['line1' => '3 rue du Four', 'line2' => null, 'postal_code' => '69001', 'city' => 'Lyon', 'country' => 'FR'],
            'status_transitions' => ['paid_at' => 1_788_300_000],
            'lines' => ['data' => [['price' => ['id' => 'price_inv_solo'], 'period' => ['start' => 1_788_264_000, 'end' => 1_790_856_000]]]],
        ];
    }

    private function companySelector(): CompanySelector
    {
        $selector = self::getContainer()->get(CompanySelector::class);
        self::assertInstanceOf(CompanySelector::class, $selector);

        return $selector;
    }

    #[Override]
    protected function tearDown(): void
    {
        unset($_SERVER['AUGIAS_SAAS_BILLING_COMPANY'], $_ENV['AUGIAS_SAAS_BILLING_COMPANY']);
        parent::tearDown();
    }
}
