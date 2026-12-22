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

use Augias\CoreBundle\Entity\Company;
use Augias\CoreBundle\Entity\CompanyCoverage;
use Augias\CoreBundle\Test\Factory\CompanyFactory;
use Augias\CoreBundle\Test\Traits\DoctrineTestTrait;
use Augias\SaasBundle\CustomPlan\CustomPlanApplier;
use Augias\SaasBundle\CustomPlan\CustomPlanNotifier;
use Augias\SaasBundle\CustomPlan\CustomPlanRefused;
use Augias\SaasBundle\Feature\Feature;
use Augias\SaasBundle\Payment\Stripe\StripeApi;
use Augias\SaasBundle\Plan\PlanPeriods;
use Augias\SaasBundle\Subscription\CoveredSubscriptionProvider;
use Augias\Test\SaasKernel;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Enum\CompanyRole;
use Augias\UserBundle\Test\Factory\UserFactory;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use SolidWorx\Platform\PlatformBundle\Feature\FeatureType;
use SolidWorx\Platform\SaasBundle\Entity\Plan;
use SolidWorx\Platform\SaasBundle\Entity\PlanFeature;
use SolidWorx\Platform\SaasBundle\Entity\Subscription;
use SolidWorx\Platform\SaasBundle\Entity\SubscriptionLog;
use SolidWorx\Platform\SaasBundle\Enum\SubscriptionStatus;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use function array_column;
use function parse_str;
use function sprintf;
use function str_contains;
use function strtotime;

/**
 * An accounting firm with twelve companies: two figures, and its
 * subscription covers them (Rémi, 22/12/2026).
 */
#[CoversClass(CustomPlanApplier::class)]
#[CoversClass(CustomPlanNotifier::class)]
#[CoversClass(CustomPlanRefused::class)]
#[Group('functional')]
#[Group('saas-kernel')]
final class CustomPlanTest extends KernelTestCase
{
    use DoctrineTestTrait;

    private const string OPERATOR = 'operator@herc-si.test';

    private Plan $solo;

    private Plan $agence;

    private User $owner;

    private int $periodEnd;

    /** @var array<string, mixed> what Stripe holds of the subscription, beyond the usual */
    private array $remote = [];

    /** @var list<array{path: string, body: array<string, mixed>}> */
    private array $posted = [];

    private bool $stripeFails = false;

    #[Override]
    protected static function getKernelClass(): string
    {
        return SaasKernel::class;
    }

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        // A fresh container, so that Stripe can be answered before anything reads it.
        self::ensureKernelShutdown();
        self::bootKernel();
        $em = self::getContainer()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $this->em = $em;

        $this->periodEnd = (int) strtotime('+20 days');
        self::getContainer()->set(StripeApi::class, new StripeApi(new MockHttpClient(function (string $method, string $url, array $options): JsonMockResponse {
            if ($method === 'POST') {
                parse_str((string) ($options['body'] ?? ''), $body);
                $this->posted[] = ['path' => str_replace('https://api.stripe.com/v1/', '', $url), 'body' => $body];

                if ($this->stripeFails && str_contains($url, '/subscriptions/')) {
                    return new JsonMockResponse(['error' => ['message' => 'No']], ['http_code' => 400]);
                }

                if (str_contains($url, '/prices')) {
                    return new JsonMockResponse(['id' => 'price_made_' . count($this->posted)]);
                }
            }

            return new JsonMockResponse($this->remote + [
                'id' => 'sub_firm',
                'status' => 'active',
                'current_period_end' => $this->periodEnd,
                'items' => ['data' => [['id' => 'si_1', 'price' => ['id' => 'price_agence']]]],
            ]);
        }, 'https://api.stripe.com/v1/')));

        $this->solo = $this->sold('Solo', 1000, 1);
        $this->agence = $this->sold('Agence', 4000, 5);
        $this->coverage()->reset();

        $owner = $this->em->find(User::class, UserFactory::createOne(['companies' => []])->getId());
        self::assertInstanceOf(User::class, $owner);
        $this->owner = $owner;
    }

    public function testTwoFiguresGiveTheRoomAtOnceAndThePriceFromTheNextPayment(): void
    {
        $firm = $this->company('Cabinet', $this->agence);

        $preview = $this->applier()->preview($firm, 12, 8400);
        self::assertCount(0, $this->posted(), 'Looking changes nothing.');
        self::assertSame([4000, 5, 8400, 12, 1], [$preview->previousPrice, $preview->previousCompanies, $preview->price, $preview->companies, $preview->used]);
        self::assertSame($this->periodEnd, $preview->chargedFrom->getTimestamp());

        $this->applier()->apply($firm, 12, 8400, self::OPERATOR);

        [$price, $change] = $this->posted();
        self::assertSame(['prices', '8400', 'eur', 'Agence 12 sociétés'], [$price['path'], $price['body']['unit_amount'], $price['body']['currency'], $price['body']['product_data']['name']]);
        self::assertSame(['subscriptions/sub_firm', 'none'], [$change['path'], $change['body']['proration_behavior']]);
        self::assertSame(['id' => 'si_1', 'price' => 'price_made_1'], $change['body']['items'][0]);

        $subscription = $this->subscriptionOf($firm);
        $plan = $subscription->getPlan();
        self::assertSame(['Agence 12 sociétés', 8400, false], [$plan->getName(), $plan->getPrice(), $plan->isActive()]);
        self::assertSame(12, $this->coverage()->allowance($plan));
        // The other rights are those of the plan it was made from.
        $right = $this->em->getRepository(PlanFeature::class)->findOneBy(['plan' => $plan, 'featureKey' => Feature::AssistantQuestionsPerMonth->value]);
        self::assertSame(800, $right?->getValue());

        $log = $this->em->getRepository(SubscriptionLog::class)->findOneBy(['subscription' => $subscription], ['createdAt' => 'DESC']);
        self::assertStringContainsString(self::OPERATOR, (string) $log?->getComment());
    }

    public function testAPlanAlreadyMadeIsUsedAgain(): void
    {
        $this->applier()->apply($this->company('One', $this->agence), 12, 8400, self::OPERATOR);
        $this->applier()->apply($this->company('Two', $this->agence, 'sub_other'), 12, 8400, self::OPERATOR);
        // Same number, another price: another plan.
        $this->applier()->apply($this->company('Three', $this->agence, 'sub_third'), 12, 9000, self::OPERATOR);

        self::assertSame(['prices', 'subscriptions/sub_firm', 'subscriptions/sub_other', 'prices', 'subscriptions/sub_third'], array_column($this->posted, 'path'));
    }

    public function testACheaperPlanWaitingDoesNotUndoIt(): void
    {
        $firm = $this->company('Cabinet', $this->agence);
        $this->subscriptionOf($firm)->setPendingPlan($this->solo)->setPendingPlanChangeAt(new DateTimeImmutable('+20 days'));
        $this->em->flush();
        $this->remote = ['schedule' => 'sub_sched_1'];

        $this->applier()->apply($firm, 12, 8400, self::OPERATOR);

        self::assertContains('subscription_schedules/sub_sched_1/release', array_column($this->posted, 'path'));
        self::assertNull($this->subscriptionOf($firm)->getPendingPlan());
    }

    public function testTimeOfferedStillComesBeforeTheNewPrice(): void
    {
        $firm = $this->company('Cabinet', $this->agence, status: SubscriptionStatus::TRIAL);
        $trialEnd = (int) strtotime('+50 days');
        $this->remote = ['status' => 'trialing', 'trial_end' => $trialEnd];

        self::assertSame($trialEnd, $this->applier()->preview($firm, 12, 8400)->chargedFrom->getTimestamp());
    }

    public function testStripeRefusingLeavesThePlanAsItWas(): void
    {
        $firm = $this->company('Cabinet', $this->agence);
        $this->stripeFails = true;

        $this->expectRefusal(CustomPlanRefused::STRIPE, $firm, true);
        self::assertSame('Agence', $this->subscriptionOf($firm)->getPlan()->getName());
    }

    #[TestWith([1, 8400, CustomPlanRefused::COMPANIES])]
    #[TestWith([1001, 8400, CustomPlanRefused::COMPANIES])]
    #[TestWith([12, 0, CustomPlanRefused::PRICE])]
    #[TestWith([5, 4000, CustomPlanRefused::SAME])]
    public function testFiguresThatMeanNothingAreRefused(int $companies, int $price, string $reason): void
    {
        $this->expectRefusal($reason, $this->company('Cabinet', $this->agence), companies: $companies, price: $price);
    }

    public function testFewerCompaniesThanThoseCoveredAreRefusedAndACoveredOneToo(): void
    {
        $firm = $this->company('Cabinet', $this->agence);

        foreach ([1, 2, 3] as $n) {
            $client = $this->company(sprintf('Client %d', $n), $this->solo, null, SubscriptionStatus::PENDING);
            $this->em->persist(new CompanyCoverage($client, $firm, new DateTimeImmutable()));
        }

        $this->em->flush();
        $this->coverage()->reset();

        $this->expectRefusal(CustomPlanRefused::TOO_FEW, $firm, companies: 3);
        self::assertSame(4, $this->applier()->preview($firm, 4, 3500)->used);
        $this->expectRefusal(CustomPlanRefused::COVERED, $client);
    }

    public function testASubscriptionStripeCannotChangeIsRefused(): void
    {
        $this->expectRefusal(CustomPlanRefused::NOT_BILLED, $this->company('By hand', $this->agence, null));
        $this->expectRefusal(CustomPlanRefused::NOT_BILLED, $this->company('Late', $this->agence, 'sub_late', SubscriptionStatus::PAST_DUE));
        $this->expectRefusal(CustomPlanRefused::CANCELLED, $this->company('Leaving', $this->agence, 'sub_leaving', SubscriptionStatus::CANCELLED));

        $yearly = $this->sold('Agence', 40000, 5);
        // @phpstan-ignore symfonyContainer.serviceNotFound
        $periods = self::getContainer()->get(PlanPeriods::class);
        self::assertInstanceOf(PlanPeriods::class, $periods);
        $periods->link($this->agence, $yearly);
        $this->expectRefusal(CustomPlanRefused::YEARLY, $this->company('Yearly', $yearly, 'sub_yearly'));

        $this->remote = ['cancel_at_period_end' => true];
        $this->expectRefusal(CustomPlanRefused::CANCELLED, $this->company('Ending', $this->agence, 'sub_ending'));
    }

    public function testTheOwnersAreTold(): void
    {
        $change = $this->applier()->preview($this->company('Cabinet', $this->agence), 12, 8450);
        // @phpstan-ignore symfonyContainer.serviceNotFound
        $notifier = self::getContainer()->get(CustomPlanNotifier::class);
        self::assertInstanceOf(CustomPlanNotifier::class, $notifier);

        self::assertSame(1, $notifier->notify($change));
        $email = self::getMailerMessage();
        self::assertNotNull($email);
        self::assertEmailHeaderSame($email, 'To', (string) $this->owner->getEmail());
        self::assertEmailTextBodyContains($email, '12 companies');
        self::assertEmailTextBodyContains($email, '84.50');
    }

    /**
     * @return list<array{path: string, body: array<string, mixed>}>
     */
    private function posted(): array
    {
        return $this->posted;
    }

    private function expectRefusal(string $reason, Company $company, bool $apply = false, int $companies = 12, int $price = 8400): void
    {
        try {
            $apply ? $this->applier()->apply($company, $companies, $price, self::OPERATOR) : $this->applier()->preview($company, $companies, $price);
        } catch (CustomPlanRefused $refused) {
            self::assertSame($reason, $refused->getMessage());

            return;
        }

        self::fail('Refused expected: ' . $reason);
    }

    private function sold(string $name, int $price, int $companies): Plan
    {
        $plan = new Plan()->setName($name)->setPlanId('price_' . $name . $price)->setPrice($price);
        $this->em->persist($plan);

        foreach ([Feature::Companies->value => $companies, Feature::AssistantQuestionsPerMonth->value => 800] as $key => $value) {
            $feature = new PlanFeature()->setPlan($plan)->setFeatureKey($key)->setType(FeatureType::INTEGER)->setValue($value);
            $plan->addFeature($feature);
            $this->em->persist($feature);
        }

        $this->em->flush();

        return $plan;
    }

    private function company(string $name, Plan $plan, ?string $stripe = 'sub_firm', SubscriptionStatus $status = SubscriptionStatus::ACTIVE): Company
    {
        $company = $this->em->find(Company::class, CompanyFactory::createOne(['name' => $name])->getId());
        self::assertInstanceOf(Company::class, $company);
        $this->owner->addCompany($company, CompanyRole::Owner);

        $subscription = $this->em->getRepository(Subscription::class)->findOneBy(['subscriber' => $company]) ?? new Subscription()->setSubscriber($company);
        $this->em->persist($subscription
            ->setPlan($plan)
            ->setStatus($status)
            ->setStartDate(new DateTimeImmutable('-10 days'))
            ->setEndDate(new DateTimeImmutable('+20 days'))
            ->setSubscriptionId($stripe));
        $this->em->flush();

        return $company;
    }

    private function subscriptionOf(Company $company): Subscription
    {
        $subscription = $this->em->getRepository(Subscription::class)->findOneBy(['subscriber' => $company]);
        self::assertInstanceOf(Subscription::class, $subscription);

        return $subscription;
    }

    private function applier(): CustomPlanApplier
    {
        // @phpstan-ignore symfonyContainer.serviceNotFound
        $applier = self::getContainer()->get(CustomPlanApplier::class);
        self::assertInstanceOf(CustomPlanApplier::class, $applier);

        return $applier;
    }

    private function coverage(): CoveredSubscriptionProvider
    {
        // @phpstan-ignore symfonyContainer.serviceNotFound
        $coverage = self::getContainer()->get(CoveredSubscriptionProvider::class);
        self::assertInstanceOf(CoveredSubscriptionProvider::class, $coverage);

        return $coverage;
    }
}
