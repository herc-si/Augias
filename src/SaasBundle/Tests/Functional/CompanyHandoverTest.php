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

use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\CoreBundle\Company\ClosureReason;
use Augias\CoreBundle\Entity\Company;
use Augias\CoreBundle\Entity\CompanyCoverage;
use Augias\CoreBundle\Test\Factory\CompanyFactory;
use Augias\CoreBundle\Test\Traits\DoctrineTestTrait;
use Augias\SaasBundle\Action\TakeOverCompanyAction;
use Augias\SaasBundle\Feature\Feature;
use Augias\SaasBundle\Retention\SubscriptionEndRetention;
use Augias\SaasBundle\Subscription\CompanyHandover;
use Augias\SaasBundle\Subscription\CoveredSubscriptionProvider;
use Augias\Test\SaasKernel;
use Augias\UserBundle\Entity\Membership;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Enum\CompanyRole;
use Augias\UserBundle\Manager\MembershipManager;
use Augias\UserBundle\Test\Factory\UserFactory;
use DateTimeImmutable;
use DateTimeZone;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use SolidWorx\Platform\PlatformBundle\Feature\FeatureType;
use SolidWorx\Platform\SaasBundle\Entity\Plan;
use SolidWorx\Platform\SaasBundle\Entity\PlanFeature;
use SolidWorx\Platform\SaasBundle\Entity\Subscription;
use SolidWorx\Platform\SaasBundle\Enum\SubscriptionStatus;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Mime\Email;
use function array_filter;
use function array_map;
use function md5;

/**
 * An agency runs a company on its subscription, with the company's manager
 * among its administrators. When it hands the company over, or stops, the
 * manager has thirty days to take a plan (Rémi, 22/12/2026).
 */
#[CoversClass(CompanyHandover::class)]
#[CoversClass(TakeOverCompanyAction::class)]
#[CoversClass(CoveredSubscriptionProvider::class)]
#[Group('functional')]
#[Group('saas-kernel')]
final class CompanyHandoverTest extends WebTestCase
{
    use DoctrineTestTrait;

    private Company $agency;

    private Company $managed;

    private User $accountant;

    private User $manager;

    private CompanyCoverage $coverage;

    #[Override]
    protected static function getKernelClass(): string
    {
        return SaasKernel::class;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->accountant = $this->user('cabinet@example.test');
        $this->manager = $this->user('patron@example.test');
        $this->agency = $this->company('Cabinet Martin', SubscriptionStatus::ACTIVE, 5);
        $this->managed = $this->company('Menuiserie Paul', SubscriptionStatus::PENDING);
        $this->accountant->addCompany($this->agency, CompanyRole::Owner);
        $this->accountant->addCompany($this->managed, CompanyRole::Owner);
        $this->manager->addCompany($this->managed, CompanyRole::Admin);
        ClientFactory::createOne(['company' => $this->managed]);
        $this->coverage = new CompanyCoverage($this->managed, $this->agency, new DateTimeImmutable('-60 days'));
        $this->em->persist($this->coverage);
        $this->em->flush();
    }

    public function testTheNewOwnerWorksThirtyDaysAndChoosesAPlanMeanwhile(): void
    {
        $this->handOver();

        self::assertSame(new DateTimeImmutable('+30 days')->format('Y-m-d'), $this->coverage->getEndsAt()?->format('Y-m-d'));
        self::assertSame(['patron@example.test'], $this->recipients());

        $browser = $this->open($this->manager);
        $browser->request('GET', '/invoices/');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.alert-banner', 'Company covered until');

        $browser->request('GET', '/billing/');
        self::assertSelectorExists('[data-test="cover-ends"] a[href="/billing/subscription/plans"]');
        $browser->request('GET', '/billing/subscription/plans');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('form[action="/billing/subscription/abandon"]');
    }

    /**
     * Handing the company over must not make a free trial last longer.
     */
    public function testHandedOverDuringATrialItStopsWithTheTrial(): void
    {
        $trialEnd = new DateTimeImmutable('+3 days');
        $this->agencyTries($trialEnd);
        $this->handOver();

        self::assertSame($trialEnd->format('Y-m-d'), $this->coverage->getEndsAt()?->format('Y-m-d'));
        self::assertSame($trialEnd->format('Y-m-d'), $this->provider()->worksUntil($this->managed)?->format('Y-m-d'));
    }

    public function testAnEndedTrialLeavesNoFreeMonth(): void
    {
        $this->agencyTries(new DateTimeImmutable('-1 day'));

        self::assertNull($this->provider()->worksUntil($this->managed));

        $this->handOver();
        self::assertNull($this->provider()->worksUntil($this->managed));
    }

    public function testItsOwnPlanTakesOverAtOnce(): void
    {
        $this->handOver();
        $own = $this->subscription($this->managed)->setStatus(SubscriptionStatus::ACTIVE);
        $this->em->flush();
        $coverage = $this->provider();

        self::assertSame($own, $coverage->getSubscriptionFor($this->managed));
        self::assertNull($coverage->worksUntil($this->managed));
        // Its place is the agency's again.
        self::assertSame([], $coverage->coveredBy($this->agency));
    }

    public function testWithoutAPlanItClosesThenIsKeptNinetyDays(): void
    {
        $this->handOver();
        $endedOn = new DateTimeImmutable('-1 day');
        $this->coverage->setEndsAt($endedOn);
        $this->em->flush();
        $this->provider()->reset();

        $browser = $this->open($this->manager);
        $browser->request('GET', '/invoices/');
        self::assertSelectorExists('.subscription-pending-page [data-test="holds-data"]');
        // Deleting at once is for a company never used.
        self::assertSelectorNotExists('form[action="/billing/subscription/abandon"]');
        $browser->request('GET', '/export');
        self::assertSelectorNotExists('.subscription-pending-page');

        $this->reload();
        $this->reconcile();
        self::assertSame(ClosureReason::SubscriptionEnded, $this->managed->getClosureReason());
        self::assertSame($endedOn->modify('+90 days')->format('Y-m-d'), $this->managed->getClosesAt()?->format('Y-m-d'));
        // The next day's run leaves it so.
        $this->reconcile();
        self::assertSame(ClosureReason::SubscriptionEnded, $this->managed->getClosureReason());

        $this->subscription($this->managed)->setStatus(SubscriptionStatus::ACTIVE);
        $this->em->flush();
        self::assertNull($this->managed->getClosureReason());
    }

    public function testTheFormerOwnerDoesNotTakeItBack(): void
    {
        $this->handOver();
        self::assertFalse($this->provider()->mayTakeOver($this->managed, $this->accountant));

        $this->coverage->setEndsAt(new DateTimeImmutable('-1 day'));
        $this->em->flush();
        $this->provider()->reset();
        self::assertFalse($this->provider()->mayTakeOver($this->managed, $this->accountant));
    }

    public function testGivenBackToTheAgencyItIsCoveredAgain(): void
    {
        $this->handOver();
        // With the company open: the agency is another one, which the company
        // filter hides.
        $this->open($this->manager);
        $this->reload();
        $this->manager()->transferOwnership($this->membership($this->manager), $this->membership($this->accountant));

        self::assertNull($this->coverage->getEndsAt());
        self::assertSame($this->agency, $this->provider()->hostOf($this->managed));
    }

    public function testNobodyTakesItOverWhileTheAgencyPays(): void
    {
        $browser = $this->open($this->manager);
        $browser->request('GET', '/billing/');
        self::assertSelectorNotExists('[data-test="take-over"]');
        self::assertFalse($this->provider()->mayTakeOver($this->managed, $this->manager));

        $browser->request('POST', '/billing/subscription/take-over');
        self::assertResponseRedirects('/billing/');
        $this->reload();
        self::assertSame(CompanyRole::Admin, $this->membership($this->manager)->getRole());
    }

    public function testAnAgencyThatStopsLeavesTheManagerThirtyDaysToTakeOver(): void
    {
        $this->agencyStopped('-5 days');
        $this->reconcile();
        $this->reconcile();

        // Told once; not read-only.
        $told = $this->recipients();
        self::assertContains('patron@example.test', $told);
        self::assertCount(1, array_filter($told, static fn (string $to): bool => 'patron@example.test' === $to));
        self::assertNull($this->managed->getClosureReason());
        self::assertSame(ClosureReason::SubscriptionEnded, $this->agency->getClosureReason());

        $browser = $this->open($this->manager);
        $browser->request('GET', '/invoices/');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.alert-banner');

        $browser->request('GET', '/billing/');
        $browser->submitForm('Take over this company');
        self::assertResponseRedirects('/billing/subscription/plans');
        self::assertContains('cabinet@example.test', $this->recipients());

        $this->reload();
        self::assertSame(CompanyRole::Owner, $this->membership($this->manager)->getRole());
        self::assertSame(CompanyRole::Admin, $this->membership($this->accountant)->getRole());
        // Counted from the agency's end, not from today.
        // Both read in UTC: PostgreSQL gives it back in that zone, and late in
        // the evening the day was not the same as in PHP's own.
        $utc = new DateTimeZone('UTC');
        self::assertSame(new DateTimeImmutable('+25 days')->setTimezone($utc)->format('Y-m-d'), $this->coverage->getEndsAt()?->setTimezone($utc)->format('Y-m-d'));

        $browser->followRedirect();
        self::assertResponseIsSuccessful();
    }

    /**
     * The first to click becomes the owner: the others hear of it, and those
     * who do not run the company do not.
     */
    public function testTheOtherAdministratorsAreToldWhoTookItOver(): void
    {
        $this->user('associe@example.test')->addCompany($this->managed, CompanyRole::Admin);
        $this->user('facturation@example.test')->addCompany($this->managed, CompanyRole::Billing);
        $this->em->flush();
        $this->agencyStopped('-5 days');

        $browser = $this->open($this->manager);
        $browser->request('GET', '/billing/');
        $browser->submitForm('Take over this company');
        self::assertResponseRedirects('/billing/subscription/plans');

        // The new owner hears until when it stays open, as after any handover.
        self::assertSame(['patron@example.test', 'cabinet@example.test', 'associe@example.test'], $this->recipients());
        $told = self::getMailerMessage(2);
        self::assertInstanceOf(Email::class, $told);
        self::assertStringContainsString('taken over by patron@example.test', (string) $told->getTextBody());
        self::assertStringContainsString('speak to the new owner', (string) $told->getTextBody());
    }

    public function testLaterItIsStillTheirsToTakeOver(): void
    {
        $this->agencyStopped('-40 days');
        $this->reconcile();
        self::assertSame(ClosureReason::SubscriptionEnded, $this->managed->getClosureReason());

        $browser = $this->open($this->manager);
        $browser->request('GET', '/invoices/');
        self::assertSelectorExists('.subscription-cancelled-page [data-test="take-over"]');

        $browser->submitForm('Take over this company');
        self::assertResponseRedirects('/billing/subscription/plans');
        $browser->followRedirect();
        self::assertResponseIsSuccessful();
        $this->reload();
        self::assertNull($this->managed->getClosureReason());
    }

    public function testAnAgencyGetsNoFreeMonthInTheCompaniesItRunsAlone(): void
    {
        $this->manager->getMembership($this->managed)?->setRole(CompanyRole::Billing);
        $this->em->flush();
        $this->agencyStopped('-5 days');

        self::assertNull($this->provider()->worksUntil($this->managed));
        self::assertFalse($this->provider()->mayTakeOver($this->managed, $this->manager));
    }

    /**
     * What a request did, read again: it leaves the entities here behind.
     */
    private function reload(): void
    {
        $this->em->clear();
        $this->provider()->reset();

        foreach (['agency' => Company::class, 'managed' => Company::class, 'accountant' => User::class, 'manager' => User::class, 'coverage' => CompanyCoverage::class] as $property => $class) {
            $entity = $this->em->find($class, $this->{$property}->getId());
            self::assertInstanceOf($class, $entity);
            $this->{$property} = $entity;
        }
    }

    private function handOver(): void
    {
        $this->manager()->transferOwnership($this->membership($this->accountant), $this->membership($this->manager));
    }

    private function agencyStopped(string $when): void
    {
        $this->subscription($this->agency)->setStatus(SubscriptionStatus::CANCELLED)->setEndDate(new DateTimeImmutable($when));
        $this->em->flush();
        $this->provider()->reset();
    }

    private function agencyTries(DateTimeImmutable $until): void
    {
        $this->agency->setClientsOnly(true);
        $this->subscription($this->agency)->setStatus(SubscriptionStatus::TRIAL)->setEndDate($until);
        $this->em->flush();
        $this->provider()->reset();
    }

    private function reconcile(): void
    {
        // Only the SaaS kernel has it; PHPStan reads the self-hosted container.
        // @phpstan-ignore symfonyContainer.serviceNotFound
        self::getContainer()->get(SubscriptionEndRetention::class)->reconcile();
    }

    private function provider(): CoveredSubscriptionProvider
    {
        // @phpstan-ignore symfonyContainer.serviceNotFound
        return self::getContainer()->get(CoveredSubscriptionProvider::class);
    }

    private function manager(): MembershipManager
    {
        return self::getContainer()->get(MembershipManager::class);
    }

    private function membership(User $user): Membership
    {
        $membership = $user->getMembership($this->managed);
        self::assertInstanceOf(Membership::class, $membership);

        return $membership;
    }

    /**
     * @return list<string>
     */
    private function recipients(): array
    {
        $to = [];

        foreach (self::getMailerMessages() as $message) {
            self::assertInstanceOf(Email::class, $message);
            $to = [...$to, ...array_map(static fn ($address): string => $address->getAddress(), $message->getTo())];
        }

        return $to;
    }

    private function open(User $user): KernelBrowser
    {
        $browser = self::getContainer()->get('test.client');
        self::assertInstanceOf(KernelBrowser::class, $browser);
        $browser->disableReboot();
        self::getClient($browser);
        $browser->loginUser($user);
        $browser->request('GET', '/select-company/' . $this->managed->getId());

        return $browser;
    }

    private function user(string $email): User
    {
        $user = UserFactory::new()->withAuthenticatorApp()->create(['email' => $email, 'companies' => []]);
        $user = $this->em->find(User::class, $user->getId());
        self::assertInstanceOf(User::class, $user);

        return $user;
    }

    private function subscription(Company $company): Subscription
    {
        $subscription = $this->em->getRepository(Subscription::class)->findOneBy(['subscriber' => $company]);
        self::assertInstanceOf(Subscription::class, $subscription);

        return $subscription;
    }

    private function company(string $name, SubscriptionStatus $status, int $companies = 1): Company
    {
        $plan = new Plan()->setName($name)->setPlanId('price_' . md5($name))->setPrice(1000);
        $this->em->persist($plan);

        if ($companies > 1) {
            $this->em->persist(new PlanFeature()->setPlan($plan)->setFeatureKey(Feature::Companies->value)->setType(FeatureType::INTEGER)->setValue($companies));
        }

        $company = CompanyFactory::createOne(['name' => $name]);
        $company = $this->em->find(Company::class, $company->getId());
        self::assertInstanceOf(Company::class, $company);

        $subscription = $this->em->getRepository(Subscription::class)->findOneBy(['subscriber' => $company]) ?? new Subscription()->setSubscriber($company);
        $subscription->setPlan($plan)->setStatus($status)
            ->setStartDate(new DateTimeImmutable('-2 months'))
            ->setEndDate(new DateTimeImmutable(SubscriptionStatus::EXPIRED === $status ? '-1 day' : '+1 month'));
        $this->em->persist($subscription);
        $this->em->flush();

        return $company;
    }
}
