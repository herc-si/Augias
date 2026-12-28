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

use Augias\CoreBundle\Entity\Company;
use Augias\CoreBundle\Test\Factory\CompanyFactory;
use Augias\CoreBundle\Test\Traits\DoctrineTestTrait;
use Augias\PaymentBundle\Entity\Payment;
use Augias\PaymentBundle\Test\Factory\PaymentMethodFactory;
use Augias\SaasBundle\Payment\Stripe\StripeApi;
use Augias\SaasBundle\Payment\Stripe\SubscriptionFeeReader;
use Augias\SaasBundle\Payment\Stripe\SubscriptionInvoiceIssuer;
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
use Symfony\Component\Uid\Ulid;
use function urldecode;

/**
 * What Stripe kept on a subscription payment, read after the invoice is issued.
 */
#[CoversClass(SubscriptionFeeReader::class)]
#[Group('functional')]
#[Group('saas-kernel')]
final class SubscriptionFeeReaderTest extends KernelTestCase
{
    use DoctrineTestTrait;

    /** The fixture's payment has a fixed date. */
    private const int FAR_BACK = 36_500;

    private int $status = 200;

    private string $lastUrl = '';

    private Company $billing;

    private Subscription $subscription;

    /**
     * @var array<string, mixed> the charge Stripe answers with
     */
    private array $charge = [];

    #[Override]
    protected static function getKernelClass(): string
    {
        return SaasKernel::class;
    }

    public function testTheFeeOfASubscriptionPaymentIsReadOnce(): void
    {
        $id = $this->issue();
        $this->charge = ['id' => 'ch_1', 'balance_transaction' => ['id' => 'txn_1', 'fee' => 43, 'currency' => 'eur']];

        self::assertSame(1, $this->reader()->readMissing(self::FAR_BACK));
        self::assertStringContainsString('/invoices/in_1?', $this->lastUrl);
        self::assertStringContainsString('charge.balance_transaction', urldecode($this->lastUrl));

        $this->em->clear();
        self::assertSame(43, $this->em->find(Payment::class, $id)?->getFee());
        self::assertSame(0, $this->reader()->readMissing(self::FAR_BACK), 'Known: not asked again.');
    }

    public function testAFeeStripeDoesNotGiveIsLeftUnknown(): void
    {
        $id = $this->issue();

        // Not worked out yet, then given in another currency.
        foreach ([['id' => 'ch_1', 'balance_transaction' => null], ['id' => 'ch_1', 'balance_transaction' => ['fee' => 43, 'currency' => 'usd']]] as $charge) {
            $this->charge = $charge;
            self::assertSame(0, $this->reader()->readMissing(self::FAR_BACK));
        }

        // A key that may not read it.
        $this->status = 403;
        self::assertSame(0, $this->reader()->readMissing(self::FAR_BACK));

        $this->em->clear();
        self::assertNull($this->em->find(Payment::class, $id)?->getFee());
    }

    private function issue(): Ulid
    {
        $this->boot();
        $issuer = self::getContainer()->get(SubscriptionInvoiceIssuer::class);
        self::assertInstanceOf(SubscriptionInvoiceIssuer::class, $issuer);
        $payment = $issuer->issue('in_1')?->getPayments()->first();
        self::assertInstanceOf(Payment::class, $payment);

        return $payment->getId() ?? self::fail();
    }

    private function reader(): SubscriptionFeeReader
    {
        $reader = self::getContainer()->get(SubscriptionFeeReader::class);
        self::assertInstanceOf(SubscriptionFeeReader::class, $reader);

        return $reader;
    }

    /**
     * Boots once per test, with Stripe answering from what the test set.
     */
    private function boot(): void
    {
        if (isset($this->billing)) {
            return;
        }

        self::ensureKernelShutdown();
        self::bootKernel();
        $this->setupDoctrine();

        $factory = function (string $method, string $url): JsonMockResponse {
            $this->lastUrl = $url;

            return new JsonMockResponse($this->stripeInvoice(), ['http_code' => $this->status]);
        };
        self::getContainer()->set(StripeApi::class, new StripeApi(new MockHttpClient($factory, 'https://api.stripe.com/v1/')));

        $billing = CompanyFactory::createOne(['name' => 'HERC SI']);
        $this->billing = $this->em->find(Company::class, $billing->getId()) ?? self::fail();
        PaymentMethodFactory::createOne(['company' => $this->billing, 'name' => 'Stripe', 'gatewayName' => 'stripe', 'factoryName' => 'offline']);

        $subscriber = CompanyFactory::createOne(['name' => 'Boulangerie Martin']);
        $subscriber = $this->em->find(Company::class, $subscriber->getId()) ?? self::fail();

        $plan = new Plan()->setName('Solo')->setPlanId('price_ref_solo')->setPrice(1200);
        $this->em->persist($plan);
        $this->subscription = new Subscription()
            ->setSubscriber($subscriber)
            ->setPlan($plan)
            ->setStatus(SubscriptionStatus::ACTIVE)
            ->setSubscriptionId('sub_ref')
            ->setStartDate(new DateTimeImmutable('2026-09-01'))
            ->setEndDate(new DateTimeImmutable('2026-10-01'));
        $this->em->persist($this->subscription);
        $this->em->flush();

        $_SERVER['AUGIAS_SAAS_BILLING_COMPANY'] = $_ENV['AUGIAS_SAAS_BILLING_COMPANY'] = $this->billing->getId()->toString();
    }

    /**
     * Stripe's invoice, its charge expanded as the issuer asks for it.
     *
     * @return array<string, mixed>
     */
    private function stripeInvoice(): array
    {
        return [
            'id' => 'in_1',
            'status' => 'paid',
            'amount_paid' => 1200,
            'currency' => 'eur',
            'billing_reason' => 'subscription_create',
            'subscription' => 'sub_ref',
            'subscription_details' => ['metadata' => ['subscription_id' => $this->subscription->getId()->toBase58()]],
            'customer_email' => 'contact@boulangerie.fr',
            'customer_name' => 'Claire Martin',
            'status_transitions' => ['paid_at' => 1_788_300_000],
            'lines' => ['data' => [['price' => ['id' => 'price_ref_solo'], 'period' => ['start' => 1_788_264_000, 'end' => 1_790_856_000]]]],
            'charge' => $this->charge !== [] ? $this->charge : null,
        ];
    }

    #[Override]
    protected function tearDown(): void
    {
        unset($_SERVER['AUGIAS_SAAS_BILLING_COMPANY'], $_ENV['AUGIAS_SAAS_BILLING_COMPANY']);
        parent::tearDown();
    }
}
