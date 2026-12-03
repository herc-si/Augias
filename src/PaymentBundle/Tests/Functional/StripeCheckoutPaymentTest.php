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

namespace Augias\PaymentBundle\Tests\Functional;

use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\CoreBundle\Company\CompanySelector;
use Augias\CoreBundle\Test\Factory\CompanyFactory;
use Augias\CoreBundle\Test\Traits\DoctrineTestTrait;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Enum\InvoiceStatus;
use Augias\InvoiceBundle\Test\Factory\InvoiceFactory;
use Augias\PaymentBundle\Entity\Payment;
use Augias\PaymentBundle\Enum\PaymentStatus;
use Augias\PaymentBundle\Stripe\StripeCaptureAction;
use Augias\PaymentBundle\Stripe\StripeCheckoutClient;
use Augias\PaymentBundle\Stripe\StripeGatewayFactory;
use Augias\PaymentBundle\Test\Factory\PaymentMethodFactory;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Test\Factory\UserFactory;
use Brick\Math\BigInteger;
use Carbon\Carbon;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\Uid\Ulid;
use Symfony\Contracts\Translation\TranslatorInterface;
use Zenstruck\Browser\Test\HasBrowser;
use function array_shift;
use function implode;

/**
 * The client pays their invoice by card from its link: sent to Stripe, back,
 * and the invoice is paid. Through the real Payum gateway, only Stripe's
 * answers are made up.
 */
#[Group('functional')]
final class StripeCheckoutPaymentTest extends WebTestCase
{
    use DoctrineTestTrait;
    use HasBrowser;

    public function testTheClientPaysByCardThroughStripe(): void
    {
        $client = ClientFactory::createOne(['company' => $this->company, 'currencyCode' => 'EUR']);
        $invoice = InvoiceFactory::createOne([
            'company' => $this->company,
            'client' => $client,
            'status' => InvoiceStatus::Pending,
            'total' => BigInteger::of(12000),
            'balance' => BigInteger::of(12000),
        ]);
        $method = PaymentMethodFactory::createOne([
            'company' => $this->company,
            'name' => 'Carte bancaire',
            'gatewayName' => 'stripe_checkout',
            'factoryName' => StripeGatewayFactory::NAME,
            'config' => ['secret_key' => 'sk_test_company'],
            'enabled' => true,
            'internal' => false,
        ]);
        $uuid = $invoice->getUuid();

        $browser = $this->browser()->disableReboot()->client();
        self::assertInstanceOf(KernelBrowser::class, $browser);
        $browser->followRedirects(false);
        $this->stripe(
            new JsonMockResponse(['id' => 'cs_1', 'url' => 'https://checkout.stripe.com/c/pay/cs_1']),
            new JsonMockResponse(['id' => 'cs_1', 'status' => 'complete', 'payment_status' => 'paid', 'payment_intent' => 'pi_1']),
        );

        $crawler = $browser->request('GET', '/payments/create/' . $uuid);
        self::assertResponseIsSuccessful();

        $form = $crawler->filter('button.btn-pay')->form();
        $form['payment[payment_method]'] = (string) $method->getId();
        $form['payment[amount]'] = '120';
        $browser->submit($form);

        // To Payum's capture address, which sends the client to Stripe.
        self::assertResponseRedirects();
        $capture = (string) $browser->getResponse()->headers->get('Location');
        $browser->request('GET', $capture);
        self::assertResponseRedirects('https://checkout.stripe.com/c/pay/cs_1');

        // Back from Stripe, on the same capture address.
        $browser->request('GET', $capture);
        self::assertResponseRedirects();
        $done = (string) $browser->getResponse()->headers->get('Location');
        $browser->followRedirect();

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $payment = $em->getRepository(Payment::class)->findOneBy([]);
        self::assertInstanceOf(Payment::class, $payment);
        self::assertSame(PaymentStatus::Captured, $payment->getStatus());
        $completed = $payment->getCompleted();
        self::assertNotNull($completed);

        // The end address opened again (back button, history): back to the
        // invoice, the payment left as it was.
        Carbon::setTestNow(Carbon::now()->addMinutes(5));

        try {
            $browser->request('GET', $done);
        } finally {
            Carbon::setTestNow();
        }

        self::assertResponseRedirects('/view/invoice/' . $uuid);
        $em->clear();
        $again = $em->getRepository(Payment::class)->findOneBy([]);
        self::assertInstanceOf(Payment::class, $again);
        self::assertSame(PaymentStatus::Captured, $again->getStatus());
        self::assertEquals($completed, $again->getCompleted());

        $paid = $em->getRepository(Invoice::class)->findOneBy(['uuid' => $uuid]);
        self::assertInstanceOf(Invoice::class, $paid);
        self::assertSame(InvoiceStatus::Paid, $paid->getStatus());
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function returningVisitors(): iterable
    {
        yield 'anonymous client' => [false];
        yield 'client signed in to another company' => [true];
    }

    /**
     * Back from Stripe, the request starts with no company (or with the
     * visitor's own one): the payment method is still the invoice company's,
     * read with its key, and never another company's Stripe.
     */
    #[DataProvider('returningVisitors')]
    public function testTheReturnFromStripeUsesTheInvoiceCompanysMethod(bool $signedInElsewhere): void
    {
        $company = $this->company;

        // Another company with Stripe, set up first so that its row comes
        // first to a lookup by gateway name that no company narrows down.
        $other = CompanyFactory::createOne(['name' => 'Other']);
        PaymentMethodFactory::createOne([
            'company' => $other,
            'name' => 'Carte',
            'gatewayName' => 'stripe_checkout',
            'factoryName' => StripeGatewayFactory::NAME,
            'config' => ['secret_key' => 'sk_test_other'],
            'enabled' => true,
            'internal' => false,
        ]);

        $selector = self::getContainer()->get(CompanySelector::class);
        self::assertInstanceOf(CompanySelector::class, $selector);
        $selector->switchCompany($company->getId());

        $client = ClientFactory::createOne(['company' => $company, 'currencyCode' => 'EUR']);
        $invoice = InvoiceFactory::createOne([
            'company' => $company,
            'client' => $client,
            'status' => InvoiceStatus::Pending,
            'total' => BigInteger::of(12000),
            'balance' => BigInteger::of(12000),
        ]);
        $method = PaymentMethodFactory::createOne([
            'company' => $company,
            'name' => 'Carte bancaire',
            'gatewayName' => 'stripe_checkout',
            'factoryName' => StripeGatewayFactory::NAME,
            'config' => ['secret_key' => 'sk_test_company'],
            'enabled' => true,
            'internal' => false,
        ]);
        $uuid = $invoice->getUuid();

        $browser = $this->browser()->disableReboot()->client();
        self::assertInstanceOf(KernelBrowser::class, $browser);
        $browser->followRedirects(false);

        $keys = [];
        $answers = [
            new JsonMockResponse(['id' => 'cs_1', 'url' => 'https://checkout.stripe.com/c/pay/cs_1']),
            new JsonMockResponse(['id' => 'cs_1', 'status' => 'complete', 'payment_status' => 'paid', 'payment_intent' => 'pi_1']),
        ];
        $this->stripeWith(new MockHttpClient(static function (string $method, string $url, array $options) use (&$keys, &$answers): JsonMockResponse {
            $keys[] = implode(' ', $options['normalized_headers']['authorization'] ?? []);

            return array_shift($answers) ?? new JsonMockResponse([], ['http_code' => 500]);
        }));

        $crawler = $browser->request('GET', '/payments/create/' . $uuid);
        self::assertResponseIsSuccessful();

        $form = $crawler->filter('button.btn-pay')->form();
        $form['payment[payment_method]'] = (string) $method->getId();
        $form['payment[amount]'] = '120';
        $browser->submit($form);
        self::assertResponseRedirects();
        $capture = (string) $browser->getResponse()->headers->get('Location');

        $this->freshRequestAs($selector, $signedInElsewhere ? $other->getId() : null);
        $browser->request('GET', $capture);
        self::assertResponseRedirects('https://checkout.stripe.com/c/pay/cs_1');

        $this->freshRequestAs($selector, $signedInElsewhere ? $other->getId() : null);
        $browser->request('GET', $capture);
        self::assertResponseRedirects();
        $done = (string) $browser->getResponse()->headers->get('Location');

        $this->freshRequestAs($selector, $signedInElsewhere ? $other->getId() : null);
        $browser->request('GET', $done);
        self::assertResponseRedirects('/view/invoice/' . $uuid);

        self::assertSame(['Authorization: Bearer sk_test_company', 'Authorization: Bearer sk_test_company'], $keys);

        $selector->switchCompany($company->getId());
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $paid = $em->getRepository(Invoice::class)->findOneBy(['uuid' => $uuid]);
        self::assertInstanceOf(Invoice::class, $paid);
        self::assertSame(InvoiceStatus::Paid, $paid->getStatus());
    }

    /**
     * Signed in to another company, the visitor is the client like anyone
     * else: no "Traiter le paiement en ligne" to untick, no date to enter,
     * so no way to mark the invoice paid without going through Stripe.
     */
    public function testSignedInToAnotherCompanyTheClientCannotSkipStripe(): void
    {
        $company = $this->company;
        $other = CompanyFactory::createOne(['name' => 'Other']);
        $user = UserFactory::createOne(['companies' => [$other]]);

        $selector = self::getContainer()->get(CompanySelector::class);
        self::assertInstanceOf(CompanySelector::class, $selector);
        $selector->switchCompany($company->getId());

        $client = ClientFactory::createOne(['company' => $company, 'currencyCode' => 'EUR']);
        $invoice = InvoiceFactory::createOne([
            'company' => $company,
            'client' => $client,
            'status' => InvoiceStatus::Pending,
            'total' => BigInteger::of(12000),
            'balance' => BigInteger::of(12000),
        ]);
        $method = PaymentMethodFactory::createOne([
            'company' => $company,
            'name' => 'Carte bancaire',
            'gatewayName' => 'stripe_checkout',
            'factoryName' => StripeGatewayFactory::NAME,
            'config' => ['secret_key' => 'sk_test_company'],
            'enabled' => true,
            'internal' => false,
        ]);
        $uuid = $invoice->getUuid();

        // A user is seen through their memberships: read from their company.
        $selector->switchCompany($other->getId());
        $this->em->clear();
        $user = $this->em->find(User::class, $user->getId());
        self::assertInstanceOf(User::class, $user);

        $browser = $this->browser()->disableReboot()->actingAs($user)->client();
        self::assertInstanceOf(KernelBrowser::class, $browser);
        $browser->followRedirects(false);

        $this->freshRequestAs($selector, $other->getId());
        $crawler = $browser->request('GET', '/payments/create/' . $uuid);
        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('[name="payment[capture_online]"]'));
        self::assertCount(0, $crawler->filter('[name="payment[paid_date]"]'));

        // Sent as the internal form would send it: refused for its extra
        // fields, the form comes back and nothing is recorded.
        $token = (string) $crawler->filter('[name="payment[_token]"]')->attr('value');
        $this->freshRequestAs($selector, $other->getId());
        $browser->request('POST', '/payments/create/' . $uuid, ['payment' => [
            'payment_method' => (string) $method->getId(),
            'amount' => '120',
            'capture_online' => '0',
            'paid_date' => date('Y-m-d'),
            '_token' => $token,
        ]]);
        self::assertResponseIsSuccessful();

        $selector->switchCompany($company->getId());
        $this->em->clear();
        self::assertNull($this->em->getRepository(Payment::class)->findOneBy([]));
        $unpaid = $this->em->getRepository(Invoice::class)->findOneBy(['uuid' => $uuid]);
        self::assertInstanceOf(Invoice::class, $unpaid);
        self::assertSame(InvoiceStatus::Pending, $unpaid->getStatus());
    }

    /**
     * The kernel is not rebooted between requests: what the previous one
     * selected is undone, as a new request would start.
     */
    private function freshRequestAs(CompanySelector $selector, ?Ulid $companyId): void
    {
        $selector->reset();
        self::getContainer()->get(EntityManagerInterface::class)->clear();

        if ($companyId instanceof Ulid) {
            $selector->switchCompany($companyId);
        }
    }

    private function stripe(JsonMockResponse ...$responses): void
    {
        $this->stripeWith(new MockHttpClient($responses));
    }

    private function stripeWith(MockHttpClient $httpClient): void
    {
        $container = self::getContainer();
        $translator = $container->get(TranslatorInterface::class);
        self::assertInstanceOf(TranslatorInterface::class, $translator);
        $em = $container->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);

        $container->set(StripeCaptureAction::class, new StripeCaptureAction(
            new StripeCheckoutClient($httpClient),
            $em,
            $translator,
            new NullLogger(),
        ));
    }
}
