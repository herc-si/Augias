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
use Augias\SaasBundle\Entity\GiftedTime;
use Augias\SaasBundle\Gift\GiftedTimeGranter;
use Augias\SaasBundle\Gift\GiftedTimeNotifier;
use Augias\SaasBundle\Gift\GiftedTimes;
use Augias\SaasBundle\Gift\GiftReason;
use Augias\SaasBundle\Gift\GiftRefused;
use Augias\SaasBundle\Gift\GiftUnit;
use Augias\SaasBundle\Payment\Stripe\StripeApi;
use Augias\SaasBundle\Subscription\CoveredSubscriptionProvider;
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
use SolidWorx\Platform\SaasBundle\Entity\SubscriptionLog;
use SolidWorx\Platform\SaasBundle\Enum\SubscriptionStatus;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Zenstruck\Browser\Test\HasBrowser;

#[CoversClass(GiftedTimeGranter::class)]
#[CoversClass(GiftedTimes::class)]
#[CoversClass(GiftedTimeNotifier::class)]
#[Group('functional')]
#[Group('saas-kernel')]
final class GiftedTimeTest extends WebTestCase
{
    use HasBrowser;
    use DoctrineTestTrait;

    private Plan $solo;

    private Plan $entreprise;

    private User $owner;

    #[Override]
    protected static function getKernelClass(): string
    {
        return SaasKernel::class;
    }

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->solo = new Plan()->setName('Solo')->setPlanId('price_solo_' . bin2hex(random_bytes(3)))->setPrice(999);
        $this->entreprise = new Plan()->setName('Entreprise')->setPlanId('price_ent_' . bin2hex(random_bytes(3)))->setPrice(1999);
        $this->em->persist($this->solo);
        $this->em->persist($this->entreprise);
        $this->em->flush();

        // @phpstan-ignore symfonyContainer.serviceNotFound
        self::getContainer()->get(CoveredSubscriptionProvider::class)->reset();

        $user = UserFactory::new()->withAuthenticatorApp()->create(['companies' => []]);
        $owner = $this->em->find(User::class, $user->getId());
        self::assertInstanceOf(User::class, $owner);
        $this->owner = $owner;
    }

    public function testARunningTrialEndsLaterAndTheCustomerSeesWhy(): void
    {
        $company = $this->company('Trial Co', SubscriptionStatus::TRIAL, '+10 days');
        $end = $this->subscriptionOf($company)->getEndDate();

        $gift = $this->granter()->grant($company, 2, GiftUnit::Week, GiftReason::ServiceFailure, 'Panne SUPER PDP du 28/11', 'operator@herc-si.test');

        $subscription = $this->subscriptionOf($company);
        self::assertSame(SubscriptionStatus::TRIAL, $subscription->getStatus());
        self::assertSame($end->getTimestamp() + 14 * 86400, $subscription->getEndDate()->getTimestamp());
        self::assertFalse($gift->isBilledByStripe());
        self::assertSame($end->getTimestamp(), $gift->getPreviousEnd()?->getTimestamp());

        $log = $this->em->getRepository(SubscriptionLog::class)->findOneBy(['subscription' => $subscription], ['createdAt' => 'DESC']);
        self::assertInstanceOf(SubscriptionLog::class, $log);
        self::assertStringContainsString('operator@herc-si.test', (string) $log->getComment());

        $this->browser()
            ->actingAs($this->owner)
            ->visit('/select-company/' . $company->getId())
            ->visit('/billing/')
            ->assertSuccessful()
            ->assertSee('Time offered')
            ->assertSee('2 weeks')
            ->assertSee('Compensation for a service incident')
            // The operator's own words stay in the console.
            ->assertNotSee('Panne SUPER PDP');
    }

    public function testATrialThatRanOutStartsAgainFromNow(): void
    {
        $company = $this->company('Lapsed Co', SubscriptionStatus::TRIAL, '-3 days');

        $before = time();
        $this->granter()->grant($company, 1, GiftUnit::Month, GiftReason::CommercialGesture, null, 'operator@herc-si.test');

        $subscription = $this->subscriptionOf($company);
        self::assertSame(SubscriptionStatus::TRIAL, $subscription->getStatus());
        self::assertGreaterThanOrEqual(new DateTimeImmutable('@' . $before)->modify('+1 month')->getTimestamp(), $subscription->getEndDate()->getTimestamp());
        self::assertGreaterThanOrEqual($before, $subscription->getStartDate()->getTimestamp());
    }

    public function testAnEndedStripeSubscriptionStartsATrialThatStripeNoLongerHasASayOver(): void
    {
        $company = $this->company('Former Co', SubscriptionStatus::EXPIRED, '-1 month', 'sub_gone');

        $this->granter()->grant($company, 10, GiftUnit::Day, GiftReason::Loyalty, null, 'operator@herc-si.test');

        $subscription = $this->subscriptionOf($company);
        self::assertSame(SubscriptionStatus::TRIAL, $subscription->getStatus());
        self::assertFalse($subscription->isExternallyBilled());
    }

    public function testAPaidSubscriptionHasItsNextPaymentMovedAtStripe(): void
    {
        $company = $this->company('Paying Co', SubscriptionStatus::ACTIVE, '+20 days', 'sub_paying');
        $periodEnd = $this->subscriptionOf($company)->getEndDate()->getTimestamp();
        $posted = [];

        // A fresh container, so that Stripe can be answered before anything reads it.
        self::ensureKernelShutdown();
        self::bootKernel();
        $em = self::getContainer()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(\Doctrine\ORM\EntityManagerInterface::class, $em);
        $this->em = $em;
        $company = $em->find(Company::class, $company->getId());
        self::assertInstanceOf(Company::class, $company);

        self::getContainer()->set(StripeApi::class, new StripeApi(new MockHttpClient(static function (string $method, string $url, array $options) use (&$posted, $periodEnd): JsonMockResponse {
            if ($method === 'POST') {
                parse_str((string) ($options['body'] ?? ''), $posted);
            }

            return new JsonMockResponse(['id' => 'sub_paying', 'status' => 'active', 'current_period_end' => $periodEnd]);
        }, 'https://api.stripe.com/v1/')));

        $gift = $this->granter()->grant($company, 1, GiftUnit::Month, GiftReason::Promotion, null, 'operator@herc-si.test');

        self::assertTrue($gift->isBilledByStripe());
        self::assertSame('none', $posted['proration_behavior'] ?? null);
        self::assertSame((string) $gift->getNewEnd()->getTimestamp(), $posted['trial_end'] ?? null);
        // Still Stripe's: subscribed, first payment on the new date.
        $subscription = $this->subscriptionOf($company);
        self::assertSame(SubscriptionStatus::TRIAL, $subscription->getStatus());
        self::assertTrue($subscription->isExternallyBilled());
    }

    public function testAPlanSetByHandHasNoEndToPushBack(): void
    {
        $this->expectRefusal(GiftRefused::NO_END, $this->company('Pilot Co', SubscriptionStatus::ACTIVE, '+100 years'));
    }

    public function testASubscriptionTheCustomerCancelledIsLeftToThem(): void
    {
        $this->expectRefusal(GiftRefused::CANCELLED, $this->company('Leaving Co', SubscriptionStatus::CANCELLED, '+5 days', 'sub_leaving'));
    }

    public function testACompanyAnotherOnePaysForIsRefused(): void
    {
        $agence = new Plan()->setName('Agence')->setPlanId('price_agence_' . bin2hex(random_bytes(3)))->setPrice(3999);
        $this->em->persist($agence);
        $this->em->persist(new \SolidWorx\Platform\SaasBundle\Entity\PlanFeature()->setPlan($agence)->setFeatureKey(\Augias\SaasBundle\Feature\Feature::Companies->value)->setType(\SolidWorx\Platform\PlatformBundle\Feature\FeatureType::INTEGER)->setValue(5));
        $host = $this->company('Agency Co', SubscriptionStatus::ACTIVE, '+1 month', 'sub_agency', $agence);
        $covered = $this->company('Client Co', SubscriptionStatus::PENDING, 'now');
        $this->em->persist(new CompanyCoverage($covered, $host, new DateTimeImmutable()));
        $this->em->flush();
        // @phpstan-ignore symfonyContainer.serviceNotFound
        self::getContainer()->get(CoveredSubscriptionProvider::class)->reset();

        $this->expectRefusal(GiftRefused::COVERED, $covered);
    }

    public function testTooMuchTimeIsRefused(): void
    {
        $this->expectRefusal(GiftRefused::AMOUNT, $this->company('Greedy Co', SubscriptionStatus::TRIAL, '+3 days'), 25, GiftUnit::Month);
    }

    public function testTheRestOfAnOfferedTrialCarriesOverOnItsPlanOnly(): void
    {
        $company = $this->company('Invited Co', SubscriptionStatus::TRIAL, '+3 days');
        $this->granter()->grant($company, 1, GiftUnit::Week, GiftReason::Promotion, null, 'operator@herc-si.test');
        $end = $this->subscriptionOf($company)->getEndDate();

        // @phpstan-ignore symfonyContainer.serviceNotFound
        $gifts = self::getContainer()->get(GiftedTimes::class);
        self::assertInstanceOf(GiftedTimes::class, $gifts);
        self::assertTrue($gifts->coversTrialOn($company, $this->solo, $end));
        self::assertFalse($gifts->coversTrialOn($company, $this->entreprise, $end));
    }

    public function testTheOwnersAreToldByEmail(): void
    {
        $company = $this->company('Mail Co', SubscriptionStatus::TRIAL, '+3 days');
        $gift = $this->granter()->grant($company, 3, GiftUnit::Day, GiftReason::Loyalty, null, 'operator@herc-si.test');

        // @phpstan-ignore symfonyContainer.serviceNotFound
        $notifier = self::getContainer()->get(GiftedTimeNotifier::class);
        self::assertInstanceOf(GiftedTimeNotifier::class, $notifier);

        self::assertSame(1, $notifier->notify($gift));
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertNotNull($email);
        self::assertEmailHeaderSame($email, 'To', (string) $this->owner->getEmail());
        self::assertEmailTextBodyContains($email, '3 days');
        self::assertEmailTextBodyContains($email, 'Thank you for your loyalty');
    }

    private function expectRefusal(string $reason, Company $company, int $amount = 1, GiftUnit $unit = GiftUnit::Week): void
    {
        $before = $this->subscriptionOf($company)->getEndDate()->getTimestamp();

        try {
            $this->granter()->grant($company, $amount, $unit, GiftReason::Other, null, 'operator@herc-si.test');
            self::fail('Refused expected.');
        } catch (GiftRefused $e) {
            self::assertSame($reason, $e->getMessage());
        }

        self::assertSame($before, $this->subscriptionOf($company)->getEndDate()->getTimestamp());
        self::assertSame([], $this->em->getRepository(GiftedTime::class)->findBy(['company' => $company]));
    }

    private function granter(): GiftedTimeGranter
    {
        // @phpstan-ignore symfonyContainer.serviceNotFound
        $granter = self::getContainer()->get(GiftedTimeGranter::class);
        self::assertInstanceOf(GiftedTimeGranter::class, $granter);

        return $granter;
    }

    private function subscriptionOf(Company $company): Subscription
    {
        $subscription = $this->em->getRepository(Subscription::class)->findOneBy(['subscriber' => $company]);
        self::assertInstanceOf(Subscription::class, $subscription);
        $this->em->refresh($subscription);

        return $subscription;
    }

    private function company(string $name, SubscriptionStatus $status, string $end, ?string $providerId = null, ?Plan $plan = null): Company
    {
        $company = CompanyFactory::createOne(['name' => $name]);
        $company = $this->em->find(Company::class, $company->getId());
        self::assertInstanceOf(Company::class, $company);
        $this->owner->addCompany($company, CompanyRole::Owner);

        $subscription = $this->em->getRepository(Subscription::class)->findOneBy(['subscriber' => $company]) ?? new Subscription()->setSubscriber($company);
        $subscription
            ->setPlan($plan ?? $this->solo)
            ->setStatus($status)
            ->setStartDate(new DateTimeImmutable('-1 month'))
            ->setEndDate(new DateTimeImmutable($end))
            ->setSubscriptionId($providerId);
        $this->em->persist($subscription);
        $this->em->flush();

        return $company;
    }
}
