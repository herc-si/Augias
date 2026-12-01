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

namespace Augias\SaasBundle\Tests\Functional;

use const PHP_URL_PATH;
use Augias\CoreBundle\Entity\Company;
use Augias\CoreBundle\Test\Factory\CompanyFactory;
use Augias\CoreBundle\Test\Traits\DoctrineTestTrait;
use Augias\SaasBundle\Action\CancelDowngradeAction;
use Augias\SaasBundle\Action\ConfirmPlanChangeAction;
use Augias\SaasBundle\Payment\Stripe\StripeApi;
use Augias\Test\SaasKernel;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Enum\CompanyRole;
use Augias\UserBundle\Test\Factory\UserFactory;
use DateTimeImmutable;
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
use function abs;
use function array_shift;
use function parse_url;

/**
 * A cheaper plan waits for the end of the period paid, and the change can be
 * taken back until then (Rémi, 01/12/2026): no credit for HERC SI to account
 * for, every invoice at the plan's full price.
 */
#[CoversClass(ConfirmPlanChangeAction::class)]
#[CoversClass(CancelDowngradeAction::class)]
#[Group('functional')]
#[Group('saas-kernel')]
final class DowngradeAtPeriodEndTest extends WebTestCase
{
    use DoctrineTestTrait;

    private const int PERIOD_START = 1_796_000_000;

    private const int PERIOD_END = 1_798_592_000;

    /** @var list<string> "METHOD path" of each request Stripe received */
    private array $requests = [];

    #[Override]
    protected static function getKernelClass(): string
    {
        return SaasKernel::class;
    }

    public function testACheaperPlanWaitsAndCanBeTakenBack(): void
    {
        $entreprise = new Plan()->setName('Entreprise')->setPlanId('price_entreprise_month')->setPrice(2000);
        $solo = new Plan()->setName('Solo')->setPlanId('price_solo_month')->setPrice(1000);
        $this->em->persist($entreprise);
        $this->em->persist($solo);
        $this->em->flush();

        $owner = UserFactory::new()->withAuthenticatorApp()->create(['companies' => []]);
        $owner = $this->em->find(User::class, $owner->getId());
        self::assertInstanceOf(User::class, $owner);
        $company = CompanyFactory::createOne(['name' => 'Paying Co']);
        $company = $this->em->find(Company::class, $company->getId());
        self::assertInstanceOf(Company::class, $company);
        $owner->addCompany($company, CompanyRole::Owner);

        $subscription = $this->em->getRepository(Subscription::class)->findOneBy(['subscriber' => $company]) ?? new Subscription()->setSubscriber($company);
        $subscription->setPlan($entreprise)->setStatus(SubscriptionStatus::ACTIVE)->setSubscriptionId('sub_1')
            ->setStartDate(new DateTimeImmutable('@' . self::PERIOD_START))
            ->setEndDate(new DateTimeImmutable('@' . self::PERIOD_END));
        $this->em->persist($subscription);
        $this->em->flush();

        $client = $this->client([
            new JsonMockResponse(['id' => 'sub_1', 'schedule' => null, 'items' => ['data' => [['id' => 'si_1', 'price' => ['id' => 'price_entreprise_month']]]]]),
            new JsonMockResponse(['id' => 'sub_sched_1', 'phases' => [['start_date' => self::PERIOD_START, 'end_date' => self::PERIOD_END]]]),
            new JsonMockResponse(['id' => 'sub_sched_1']),
            // Then the change is taken back.
            new JsonMockResponse(['id' => 'sub_1', 'schedule' => 'sub_sched_1']),
            new JsonMockResponse(['id' => 'sub_sched_1']),
        ]);
        $client->loginUser($owner);
        $client->request('GET', '/select-company/' . $company->getId());

        $crawler = $client->request('GET', '/billing/subscription/change');
        $token = $crawler->filter('input[name=plan][value="price_solo_month"]')->closest('form')?->filter('input[name=_token]')->attr('value');
        $client->request('POST', '/billing/subscription/change/confirm', ['plan' => 'price_solo_month', '_token' => $token, 'confirmed' => '1']);

        self::assertResponseRedirects('/billing/');
        self::assertSame(['GET subscriptions/sub_1', 'POST subscription_schedules', 'POST subscription_schedules/sub_sched_1'], $this->requests);

        $subscription = $this->reload($subscription);
        self::assertSame('price_entreprise_month', $subscription->getPlan()->getPlanId(), 'The plan paid for runs to the end of its period.');
        self::assertSame('price_solo_month', $subscription->getPendingPlan()?->getPlanId());
        self::assertEquals(new DateTimeImmutable('@' . self::PERIOD_END), $subscription->getPendingPlanChangeAt());

        $crawler = $client->request('GET', '/billing/');
        self::assertSelectorTextContains('body', 'Plan change scheduled');
        $cancelToken = $crawler->filter('form[action="/billing/subscription/cancel-downgrade"] input[name=_token]')->attr('value');
        $client->request('POST', '/billing/subscription/cancel-downgrade', ['_token' => $cancelToken]);

        self::assertSame(['GET subscriptions/sub_1', 'POST subscription_schedules/sub_sched_1/release'], array_slice($this->requests, 3));
        $subscription = $this->reload($subscription);
        self::assertNull($subscription->getPendingPlan());
        self::assertSame('price_entreprise_month', $subscription->getPlan()->getPlanId());
        self::assertSame(SubscriptionStatus::ACTIVE, $subscription->getStatus());
    }

    /**
     * Subscribed during the trial: the plan changes on the Stripe
     * subscription that exists, instead of a checkout that CheckoutGuard
     * refuses (the button led back to the billing page, app-test 01/12/2026).
     */
    public function testAPlanChangesAtOnceDuringATrialAlreadySubscribed(): void
    {
        $decouverte = new Plan()->setName('Découverte')->setPlanId('price_decouverte_month')->setPrice(300);
        $entreprise = new Plan()->setName('Entreprise')->setPlanId('price_entreprise_month')->setPrice(2000);
        $this->em->persist($decouverte);
        $this->em->persist($entreprise);
        $this->em->flush();

        $owner = UserFactory::new()->withAuthenticatorApp()->create(['companies' => []]);
        $owner = $this->em->find(User::class, $owner->getId());
        self::assertInstanceOf(User::class, $owner);
        $company = CompanyFactory::createOne(['name' => 'Trying Co']);
        $company = $this->em->find(Company::class, $company->getId());
        self::assertInstanceOf(Company::class, $company);
        $owner->addCompany($company, CompanyRole::Owner);

        $subscription = $this->em->getRepository(Subscription::class)->findOneBy(['subscriber' => $company]) ?? new Subscription()->setSubscriber($company);
        $subscription->setPlan($decouverte)->setStatus(SubscriptionStatus::TRIAL)->setSubscriptionId('sub_1')
            ->setStartDate(new DateTimeImmutable('-1 day'))
            ->setEndDate(new DateTimeImmutable('+29 days'));
        $this->em->persist($subscription);
        $this->em->flush();
        $trialEnd = $subscription->getEndDate();

        $client = $this->client([
            new JsonMockResponse(['id' => 'sub_1', 'status' => 'trialing', 'items' => ['data' => [['id' => 'si_1', 'price' => ['id' => 'price_decouverte_month']]]]]),
            new JsonMockResponse(['id' => 'sub_1', 'status' => 'trialing', 'current_period_end' => $trialEnd->getTimestamp()]),
        ]);
        $client->loginUser($owner);
        $client->request('GET', '/select-company/' . $company->getId());

        $crawler = $client->request('GET', '/billing/subscription/change');
        $token = $crawler->filter('input[name=plan][value="price_entreprise_month"]')->closest('form')?->filter('input[name=_token]')->attr('value');
        $crawler = $client->request('POST', '/billing/subscription/change/confirm', ['plan' => 'price_entreprise_month', '_token' => $token]);

        // What the card will be charged, and when, before anything changes.
        self::assertResponseIsSuccessful();
        self::assertSame([], $this->requests);
        self::assertSelectorTextContains('body', 'the first charge will be €20.00 on that date');
        self::assertSelectorTextContains('body', 'Your trial carries on until ' . $trialEnd->format('F j, Y'));
        self::assertSame('price_decouverte_month', $this->reload($subscription)->getPlan()->getPlanId());

        $form = $crawler->filter('[data-test="confirm-plan-change"]')->closest('form');
        self::assertNotNull($form);
        $client->request('POST', '/billing/subscription/change/confirm', [
            'plan' => 'price_entreprise_month',
            'confirmed' => '1',
            '_token' => $form->filter('input[name=_token]')->attr('value'),
        ]);

        self::assertResponseRedirects('/billing/');
        self::assertSame(['GET subscriptions/sub_1', 'POST subscriptions/sub_1'], $this->requests);

        $subscription = $this->reload($subscription);
        self::assertSame('price_entreprise_month', $subscription->getPlan()->getPlanId());
        self::assertSame(SubscriptionStatus::TRIAL, $subscription->getStatus(), 'The trial carries on to its end.');
        // The column keeps no microseconds, and each database reads the time
        // zone back its own way (SQLite drops it, PostgreSQL converts it):
        // the trial still ends on the same day, give or take that.
        self::assertLessThan(86_400, abs($trialEnd->getTimestamp() - $subscription->getEndDate()->getTimestamp()));
    }

    /**
     * A dearer plan is charged at once for the rest of the period: the
     * amount Stripe will take is shown, and agreed to, first (Rémi,
     * 01/12/2026).
     */
    public function testADearerPlanShowsWhatIsChargedTodayFirst(): void
    {
        $solo = new Plan()->setName('Solo')->setPlanId('price_solo_month')->setPrice(1000);
        $entreprise = new Plan()->setName('Entreprise')->setPlanId('price_entreprise_month')->setPrice(2000);
        $this->em->persist($solo);
        $this->em->persist($entreprise);
        $this->em->flush();

        $owner = UserFactory::new()->withAuthenticatorApp()->create(['companies' => []]);
        $owner = $this->em->find(User::class, $owner->getId());
        self::assertInstanceOf(User::class, $owner);
        $company = CompanyFactory::createOne(['name' => 'Growing Co']);
        $company = $this->em->find(Company::class, $company->getId());
        self::assertInstanceOf(Company::class, $company);
        $owner->addCompany($company, CompanyRole::Owner);

        $subscription = $this->em->getRepository(Subscription::class)->findOneBy(['subscriber' => $company]) ?? new Subscription()->setSubscriber($company);
        $subscription->setPlan($solo)->setStatus(SubscriptionStatus::ACTIVE)->setSubscriptionId('sub_1')
            ->setStartDate(new DateTimeImmutable('@' . self::PERIOD_START))
            ->setEndDate(new DateTimeImmutable('@' . self::PERIOD_END));
        $this->em->persist($subscription);
        $this->em->flush();

        $item = ['data' => [['id' => 'si_1', 'price' => ['id' => 'price_solo_month']]]];
        $client = $this->client([
            new JsonMockResponse(['id' => 'sub_1', 'items' => $item]),
            new JsonMockResponse(['amount_due' => 998]),
            // Then confirmed.
            new JsonMockResponse(['id' => 'sub_1', 'items' => $item]),
            new JsonMockResponse(['id' => 'sub_1', 'current_period_end' => self::PERIOD_END]),
        ]);
        $client->loginUser($owner);
        $client->request('GET', '/select-company/' . $company->getId());

        $crawler = $client->request('GET', '/billing/subscription/change');
        $token = $crawler->filter('input[name=plan][value="price_entreprise_month"]')->closest('form')?->filter('input[name=_token]')->attr('value');
        $crawler = $client->request('POST', '/billing/subscription/change/confirm', ['plan' => 'price_entreprise_month', '_token' => $token]);

        self::assertResponseIsSuccessful();
        self::assertSame(['GET subscriptions/sub_1', 'GET invoices/upcoming'], $this->requests, 'Only read before the customer agrees.');
        self::assertSelectorTextContains('body', '€9.98 will be charged today');
        self::assertSame('price_solo_month', $this->reload($subscription)->getPlan()->getPlanId());

        $form = $crawler->filter('[data-test="confirm-plan-change"]')->closest('form');
        self::assertNotNull($form);
        $client->request('POST', '/billing/subscription/change/confirm', [
            'plan' => 'price_entreprise_month',
            'confirmed' => '1',
            '_token' => $form->filter('input[name=_token]')->attr('value'),
        ]);

        self::assertResponseRedirects('/billing/');
        self::assertSame(['GET subscriptions/sub_1', 'POST subscriptions/sub_1'], array_slice($this->requests, 2));
        self::assertSame('price_entreprise_month', $this->reload($subscription)->getPlan()->getPlanId());
    }

    /**
     * @param list<JsonMockResponse> $responses
     */
    private function client(array $responses): KernelBrowser
    {
        self::ensureKernelShutdown();
        $client = self::createClient();
        $client->disableReboot();

        $requests = &$this->requests;
        self::getContainer()->set(StripeApi::class, new StripeApi(new MockHttpClient(static function (string $method, string $url) use (&$responses, &$requests): JsonMockResponse {
            $requests[] = $method . ' ' . substr((string) parse_url($url, PHP_URL_PATH), strlen('/v1/'));

            return array_shift($responses) ?? new JsonMockResponse(['error' => ['message' => 'unexpected ' . $method . ' ' . $url]], ['http_code' => 500]);
        }, 'https://api.stripe.com/v1/')));

        return $client;
    }

    private function reload(Subscription $subscription): Subscription
    {
        $this->em->clear();
        $fresh = $this->em->find(Subscription::class, $subscription->getId());
        self::assertInstanceOf(Subscription::class, $fresh);

        return $fresh;
    }
}
