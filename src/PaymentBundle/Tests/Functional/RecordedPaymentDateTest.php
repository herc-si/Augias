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

namespace Augias\PaymentBundle\Tests\Functional;

use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\CoreBundle\Entity\Discount;
use Augias\CoreBundle\Test\Traits\DoctrineTestTrait;
use Augias\InvoiceBundle\Entity\Line;
use Augias\InvoiceBundle\Enum\InvoiceStatus;
use Augias\InvoiceBundle\Test\Factory\InvoiceFactory;
use Augias\PaymentBundle\Entity\Payment;
use Augias\PaymentBundle\Entity\PaymentMethod;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Test\Factory\UserFactory;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Uid\Ulid;
use Zenstruck\Browser\KernelBrowser;
use Zenstruck\Browser\Test\HasBrowser;

/**
 * A payment recorded by hand carries the day the money came in, since that is
 * the date the books record: a transfer received last week is often entered
 * today (02/12/2026).
 */
#[Group('functional')]
final class RecordedPaymentDateTest extends WebTestCase
{
    use HasBrowser;
    use DoctrineTestTrait;

    public function testThePaymentKeepsTheDayTheMoneyCameIn(): void
    {
        $lastWeek = new DateTimeImmutable('today')->modify('-7 days');

        [$browser, $invoiceId, $methodId] = $this->paymentForm();

        $browser
            ->selectFieldOption('payment[payment_method]', $methodId)
            ->fillField('payment[amount]', '10')
            ->fillField('payment[paid_date]', $lastWeek->format('Y-m-d'))
            ->click('Record the payment')
            ->assertSuccessful();

        $this->em->clear();
        $payments = $this->em->getRepository(Payment::class)->findBy(['invoice' => $invoiceId]);

        self::assertCount(1, $payments);
        self::assertSame($lastWeek->format('Y-m-d'), $payments[0]->getCompleted()?->format('Y-m-d'));
    }

    public function testThePaymentCannotBeDatedInTheFuture(): void
    {
        [$browser, $invoiceId, $methodId] = $this->paymentForm();

        $browser
            ->selectFieldOption('payment[payment_method]', $methodId)
            ->fillField('payment[amount]', '10')
            ->fillField('payment[paid_date]', new DateTimeImmutable('tomorrow')->format('Y-m-d'))
            ->click('Record the payment')
            ->assertSee('The payment date cannot be in the future.');

        self::assertSame([], $this->em->getRepository(Payment::class)->findBy(['invoice' => $invoiceId]));
    }

    /**
     * @return array{KernelBrowser, Ulid|null, string}
     */
    private function paymentForm(): array
    {
        $client = ClientFactory::createOne(['company' => $this->company, 'isCompany' => true, 'currencyCode' => 'EUR']);
        $invoice = InvoiceFactory::createOne([
            'company' => $this->company,
            'client' => $client,
            'status' => InvoiceStatus::Pending,
            'discount' => new Discount(),
            'lines' => [new Line()->setDescription('Service')->setPrice(10_000)->setQty(1)->updateTotal()],
        ]);
        $invoice->setBalance(10_000);

        // Every company has one, set up with the company.
        $method = $this->em->getRepository(PaymentMethod::class)->findOneBy(['gatewayName' => 'cash']);
        self::assertInstanceOf(PaymentMethod::class, $method);
        $method->setEnabled(true);
        $this->em->flush();

        $user = UserFactory::createOne(['companies' => [$this->company]]);

        $this->em->clear();
        $user = $this->em->find(User::class, $user->getId());
        self::assertInstanceOf(User::class, $user);

        $browser = $this->browser()
            ->actingAs($user)
            ->visit('/payments/create/' . $invoice->getUuid())
            ->assertSuccessful()
            ->assertSee('Paid on');

        return [$browser, $invoice->getId(), (string) $method->getId()];
    }
}
