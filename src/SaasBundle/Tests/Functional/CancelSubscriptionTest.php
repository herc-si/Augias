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

namespace Augias\SaasBundle\Tests\Functional;

use const PHP_URL_PATH;
use Augias\CoreBundle\Company\CompanyClosure;
use Augias\CoreBundle\Entity\Company;
use Augias\CoreBundle\Test\Factory\CompanyFactory;
use Augias\CoreBundle\Test\Traits\DoctrineTestTrait;
use Augias\SaasBundle\Action\CancelSubscriptionAction;
use Augias\SaasBundle\Action\ResumeSubscriptionAction;
use Augias\SaasBundle\Payment\Stripe\StripeApi;
use Augias\SaasBundle\Payment\Stripe\SubscriptionCancellation;
use Augias\SaasBundle\Retention\ClosureStopsBillingListener;
use Augias\Test\SaasKernel;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Enum\CompanyRole;
use Augias\UserBundle\Test\Factory\UserFactory;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use SolidWorx\Platform\SaasBundle\Entity\Plan;
use SolidWorx\Platform\SaasBundle\Entity\Subscription;
use SolidWorx\Platform\SaasBundle\Enum\SubscriptionStatus;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use function array_shift;
use function parse_str;
use function parse_url;
use function strlen;
use function substr;

/**
 * Ending a subscription: from the billing page by its owner, and when the
 * company closes (found on 01/12/2026: no way to cancel from Augias, and a
 * company deleted stayed subscribed at Stripe).
 */
#[CoversClass(CancelSubscriptionAction::class)]
#[CoversClass(ResumeSubscriptionAction::class)]
#[CoversClass(SubscriptionCancellation::class)]
#[CoversClass(ClosureStopsBillingListener::class)]
#[Group('functional')]
#[Group('saas-kernel')]
final class CancelSubscriptionTest extends WebTestCase
{
    use DoctrineTestTrait;

    // 1 January 2100: a period still running whenever the test is.
    private const int PERIOD_END = 4_102_444_800;

    /** @var list<array{call: string, body: array<string, mixed>}> */
    private array $requests = [];

    private User $owner;

    private Company $payingCompany;

    private Subscription $subscription;

    #[Override]
    protected static function getKernelClass(): string
    {
        return SaasKernel::class;
    }

    public function testTheOwnerCancelsAtThePeriodEndThenResumes(): void
    {
        $client = $this->client([
            // Cancelling: the subscription, the change, then read again.
            self::remote('active'),
            self::remote('active', ['cancel_at_period_end' => true]),
            self::remote('active', ['cancel_at_period_end' => true]),
            // Resuming.
            self::remote('active', ['cancel_at_period_end' => true]),
            self::remote('active'),
            self::remote('active'),
        ]);
        $this->setUpCompany();
        $client->loginUser($this->owner);
        $client->request('GET', '/select-company/' . $this->payingCompany->getId());

        $crawler = $client->request('GET', '/billing/');
        $client->click($crawler->filter('[data-test="cancel-subscription"]')->link());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'stays active until');
        // The page is about the subscription already: no warning about it.
        self::assertSelectorNotExists('[data-test="closure-warning-subscription"]');
        self::assertSame([], $this->requests, 'Nothing changes before it is confirmed.');

        $client->submit($client->getCrawler()->filter('[data-test="confirm-cancel-subscription"]')->form());

        self::assertResponseRedirects('/billing/');
        self::assertEmailCount(1);
        $acknowledgement = self::getMailerMessage();
        self::assertNotNull($acknowledgement);
        self::assertEmailAddressContains($acknowledgement, 'To', (string) $this->owner->getEmail());
        self::assertEmailHeaderSame($acknowledgement, 'Subject', 'Subscription of Paying Co cancelled');
        self::assertSame(['GET subscriptions/sub_1', 'POST subscriptions/sub_1', 'GET subscriptions/sub_1'], array_column($this->requests, 'call'));
        self::assertSame('true', $this->body(1)['cancel_at_period_end']);
        self::assertSame('', $this->body(1)['metadata'][SubscriptionCancellation::CLOSURE_METADATA_KEY]);

        $subscription = $this->reload();
        self::assertSame(SubscriptionStatus::CANCELLED, $subscription->getStatus());
        self::assertEquals(new DateTimeImmutable('@' . self::PERIOD_END), $subscription->getEndDate());

        $crawler = $client->request('GET', '/billing/');
        self::assertSelectorExists('[data-test="subscription-cancelled"]');
        self::assertSelectorNotExists('[data-test="cancel-subscription"]');
        $client->submit($crawler->filter('[data-test="resume-subscription"]')->form());

        self::assertResponseRedirects('/billing/');
        self::assertSame('false', $this->body(4)['cancel_at_period_end']);
        // Since Symfony 8.2 the count covers the client's earlier requests too:
        // the acknowledgement of the cancellation, then this one.
        self::assertEmailCount(2);
        $resumed = self::getMailerMessage(1);
        self::assertNotNull($resumed);
        self::assertEmailHeaderSame($resumed, 'Subject', 'Subscription of Paying Co resumed');
        self::assertSame(SubscriptionStatus::ACTIVE, $this->reload()->getStatus());
    }

    /**
     * Before confirming a closure, the owner reads what it does to the
     * subscription; a company with no SUPER PDP connection gets no word
     * about it.
     */
    public function testTheClosureDialogSaysWhatBecomesOfTheSubscription(): void
    {
        $client = $this->client([]);
        $this->setUpCompany();
        $client->loginUser($this->owner);
        $client->request('GET', '/select-company/' . $this->payingCompany->getId());

        $client->request('GET', '/settings?section=system');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-test="closure-warning-subscription"]', 'stops the renewals of your subscription');
        self::assertSelectorNotExists('[data-test="closure-warning-einvoicing"]');
        self::assertSame([], $this->requests);
    }

    public function testOnlyTheOwnerCancels(): void
    {
        $client = $this->client([]);
        $this->setUpCompany();
        $admin = UserFactory::new()->withAuthenticatorApp()->create(['companies' => []]);
        $admin = $this->em->find(User::class, $admin->getId());
        self::assertInstanceOf(User::class, $admin);
        $admin->addCompany($this->payingCompany, CompanyRole::Admin);
        $this->em->flush();

        $client->loginUser($admin);
        $client->request('GET', '/select-company/' . $this->payingCompany->getId());
        $client->request('GET', '/billing/');
        self::assertSelectorNotExists('[data-test="cancel-subscription"]');

        $client->request('POST', '/billing/subscription/cancel', ['_token' => 'whatever']);
        self::assertResponseStatusCodeSame(403);
        self::assertSame([], $this->requests);
        self::assertSame(SubscriptionStatus::ACTIVE, $this->reload()->getStatus());
    }

    /**
     * The owner asks for the closure: renewals stop, marked as the
     * closure's; calling the closure off resumes them; deleting the company
     * ends the subscription at once.
     */
    public function testAClosingCompanyStopsPaying(): void
    {
        $this->client([
            // Closure asked for.
            self::remote('active'),
            self::remote('active', ['cancel_at_period_end' => true, 'metadata' => [SubscriptionCancellation::CLOSURE_METADATA_KEY => '1']]),
            self::remote('active', ['cancel_at_period_end' => true, 'metadata' => [SubscriptionCancellation::CLOSURE_METADATA_KEY => '1']]),
            // Called off.
            self::remote('active', ['cancel_at_period_end' => true, 'metadata' => [SubscriptionCancellation::CLOSURE_METADATA_KEY => '1']]),
            self::remote('active'),
            self::remote('active'),
            // Asked for again, then the company is deleted.
            self::remote('active'),
            self::remote('active', ['cancel_at_period_end' => true]),
            self::remote('active', ['cancel_at_period_end' => true]),
            self::remote('active', ['cancel_at_period_end' => true]),
            self::remote('canceled'),
        ]);
        $this->setUpCompany();
        $closure = self::getContainer()->get(CompanyClosure::class);
        self::assertInstanceOf(CompanyClosure::class, $closure);

        $closure->schedule($this->payingCompany);
        self::assertSame('POST subscriptions/sub_1', $this->call(1));
        self::assertSame('true', $this->body(1)['cancel_at_period_end']);
        self::assertSame('1', $this->body(1)['metadata'][SubscriptionCancellation::CLOSURE_METADATA_KEY]);

        $closure->cancel($this->payingCompany);
        self::assertSame('false', $this->body(4)['cancel_at_period_end']);

        $closure->schedule($this->payingCompany);
        $closure->purge($this->payingCompany);
        self::assertSame('DELETE subscriptions/sub_1', $this->call(10));
    }

    /**
     * A cancellation the customer made stays when a closure is called off.
     */
    public function testCallingAClosureOffLeavesTheCustomersOwnCancellation(): void
    {
        $this->client([
            self::remote('active', ['cancel_at_period_end' => true, 'metadata' => [SubscriptionCancellation::CLOSURE_METADATA_KEY => '']]),
        ]);
        $this->setUpCompany();
        $closure = self::getContainer()->get(CompanyClosure::class);
        self::assertInstanceOf(CompanyClosure::class, $closure);

        $closure->cancel($this->payingCompany);

        self::assertSame(['GET subscriptions/sub_1'], array_column($this->requests, 'call'));
    }

    private function setUpCompany(): void
    {
        $plan = new Plan()->setName('Solo')->setPlanId('price_solo_month')->setPrice(1000);
        $this->em->persist($plan);

        $owner = UserFactory::new()->withAuthenticatorApp()->create(['companies' => []]);
        $owner = $this->em->find(User::class, $owner->getId());
        self::assertInstanceOf(User::class, $owner);
        $this->owner = $owner;

        $company = CompanyFactory::createOne(['name' => 'Paying Co']);
        $company = $this->em->find(Company::class, $company->getId());
        self::assertInstanceOf(Company::class, $company);
        $this->payingCompany = $company;
        $this->owner->addCompany($company, CompanyRole::Owner);

        $subscription = $this->em->getRepository(Subscription::class)->findOneBy(['subscriber' => $company]) ?? new Subscription()->setSubscriber($company);
        $subscription->setPlan($plan)->setStatus(SubscriptionStatus::ACTIVE)->setSubscriptionId('sub_1')
            ->setStartDate(new DateTimeImmutable('-1 day'))
            ->setEndDate(new DateTimeImmutable('@' . self::PERIOD_END));
        $this->em->persist($subscription);
        $this->em->flush();
        $this->subscription = $subscription;
    }

    /**
     * @param array<string, mixed> $more
     */
    private static function remote(string $status, array $more = []): JsonMockResponse
    {
        return new JsonMockResponse($more + [
            'id' => 'sub_1',
            'status' => $status,
            'cancel_at_period_end' => false,
            'current_period_end' => self::PERIOD_END,
            'items' => ['data' => [['id' => 'si_1', 'price' => ['id' => 'price_solo_month']]]],
            'metadata' => [],
        ]);
    }

    /**
     * @param list<JsonMockResponse> $responses
     */
    private function client(array $responses): KernelBrowser
    {
        self::ensureKernelShutdown();
        $client = self::createClient();
        $client->disableReboot();

        // The services of this kernel, CompanyClosure among them, work with
        // its entity manager: the entities set up here must be its own.
        $em = self::getContainer()->get('doctrine')->getManager();
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $this->em = $em;

        $requests = &$this->requests;
        self::getContainer()->set(StripeApi::class, new StripeApi(new MockHttpClient(static function (string $method, string $url, array $options) use (&$responses, &$requests): JsonMockResponse {
            $body = [];
            parse_str((string) ($options['body'] ?? ''), $body);
            $requests[] = ['call' => $method . ' ' . substr((string) parse_url($url, PHP_URL_PATH), strlen('/v1/')), 'body' => $body];

            return array_shift($responses) ?? new JsonMockResponse(['error' => ['message' => 'unexpected ' . $method . ' ' . $url]], ['http_code' => 500]);
        }, 'https://api.stripe.com/v1/')));

        return $client;
    }

    /**
     * @return array<string, mixed>
     */
    private function body(int $index): array
    {
        return $this->requests[$index]['body'] ?? [];
    }

    private function call(int $index): ?string
    {
        return $this->requests[$index]['call'] ?? null;
    }

    private function reload(): Subscription
    {
        $this->em->clear();
        $fresh = $this->em->find(Subscription::class, $this->subscription->getId());
        self::assertInstanceOf(Subscription::class, $fresh);

        return $fresh;
    }
}
