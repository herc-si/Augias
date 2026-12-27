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

namespace Augias\SaasBundle\Subscription;

use Augias\CoreBundle\Company\CompanySelector;
use Augias\CoreBundle\Entity\Company;
use Augias\CoreBundle\Entity\CompanyCoverage;
use Augias\SaasBundle\Feature\Feature;
use Augias\SaasBundle\Retention\SubscriptionEndRetention;
use Augias\UserBundle\Entity\Membership;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Enum\CompanyRole;
use Augias\UserBundle\Repository\MembershipRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use SolidWorx\Platform\PlatformBundle\Feature\SubscribableInterface;
use SolidWorx\Platform\SaasBundle\Entity\Plan;
use SolidWorx\Platform\SaasBundle\Entity\PlanFeature;
use SolidWorx\Platform\SaasBundle\Entity\Subscription;
use SolidWorx\Platform\SaasBundle\Enum\SubscriptionStatus;
use SolidWorx\Platform\SaasBundle\Feature\FeatureConfigRegistry;
use SolidWorx\Platform\SaasBundle\Repository\PlanFeatureRepositoryInterface;
use SolidWorx\Platform\SaasBundle\Subscription\SubscriptionProviderInterface;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;
use Symfony\Component\Uid\Ulid;
use Symfony\Contracts\Service\ResetInterface;
use function array_any;
use function array_filter;
use function array_find;
use function array_key_exists;
use function array_map;
use function array_slice;
use function array_values;
use function count;
use function in_array;
use function max;
use function sprintf;

/**
 * Answers "which subscription is this company on?" with the host's, for a
 * company another one's subscription covers (an agency plan paying for the
 * companies its owner manages, see {@see CompanyCoverage}).
 *
 * Everything that reads a company's subscription — access, rights, banners —
 * goes through this interface, so a covered company follows its host: the same
 * plan, the same state. The covered company keeps a subscription of its own,
 * left pending: it is what the company falls back to, and has to choose a plan
 * on, once the host's plan no longer covers it.
 *
 * A host covers as many companies as its plan's `companies` right allows, its
 * own included; when it allows fewer, the latest covered are the ones left out.
 *
 * @see \Augias\SaasBundle\Tests\Subscription\CoveredSubscriptionProviderTest
 */
#[AsDecorator(decorates: SubscriptionProviderInterface::class)]
final class CoveredSubscriptionProvider implements SubscriptionProviderInterface, ResetInterface
{
    /**
     * How long a company goes on working once its agency hands it over, or
     * stops paying: the time for its manager to take a plan of their own
     * (Rémi, 22/12/2026).
     */
    public const int HANDOVER_DAYS = 30;

    /** The company choosing a plan of its own in this request, see chooseOwnPlan(). */
    private ?Company $choosing = null;

    /** @var array<string, Company|null> covered company id => host, for this request */
    private array $hosts = [];

    public function __construct(
        #[AutowireDecorated]
        private readonly SubscriptionProviderInterface $inner,
        private readonly EntityManagerInterface $entityManager,
        private readonly PlanFeatureRepositoryInterface $planFeatures,
        private readonly FeatureConfigRegistry $catalogue,
        private readonly MembershipRepository $memberships,
        private readonly CompanySelector $companySelector,
        private readonly ClockInterface $clock,
    ) {
    }

    public function getSubscriptionFor(SubscribableInterface $subscriber): ?Subscription
    {
        if ($subscriber instanceof Company) {
            $host = $this->hostOf($subscriber);

            if ($host instanceof Company) {
                return $this->inner->getSubscriptionFor($host);
            }
        }

        return $this->inner->getSubscriptionFor($subscriber);
    }

    /**
     * The company whose subscription pays for this one, while its plan still
     * covers it; null for a company on its own subscription.
     */
    public function hostOf(Company $company): ?Company
    {
        $key = $company->getId()->toRfc4122();

        if (array_key_exists($key, $this->hosts)) {
            return $this->hosts[$key];
        }

        $host = null;
        $coverage = $this->coverageOf($company);

        if ($coverage instanceof CompanyCoverage && ! $this->standsAlone($coverage)) {
            foreach ($this->coveredBy($coverage->getHost()) as $covered) {
                if ($covered->getId()->equals($company->getId())) {
                    $host = $coverage->getHost();

                    break;
                }
            }
        }

        return $this->hosts[$key] = $host;
    }

    /**
     * The companies the host's subscription covers now, oldest first: those
     * its plan has room for, beyond its own.
     *
     * @return list<Company>
     */
    public function coveredBy(Company $host): array
    {
        $covered = array_map(
            static fn (CompanyCoverage $coverage): Company => $coverage->getCovered(),
            $this->coverages($host),
        );

        $subscription = $this->inner->getSubscriptionFor($host);
        if (! $subscription instanceof Subscription) {
            return [];
        }

        $places = $this->places($host, $subscription->getPlan());

        return $places === -1 ? $covered : array_values(array_slice($covered, 0, $places));
    }

    /**
     * Companies a plan's subscription pays for, its own included; -1 for no limit.
     */
    public function allowance(Plan $plan): int
    {
        $feature = $this->planFeatures->findOneByPlanAndKey($plan, Feature::Companies->value);

        return $feature instanceof PlanFeature
            ? $feature->toFeatureValue()->asInt()
            : $this->catalogue->get(Feature::Companies->value)->toFeatureValue()->asInt();
    }

    /**
     * How many companies besides its own a plan covers for this one; -1 for
     * no limit. A company that is only there to pay takes no place (Rémi,
     * 27/12/2026).
     */
    public function places(Company $host, Plan $plan): int
    {
        $allowance = $this->allowance($plan);

        return match (true) {
            $allowance === -1 => -1,
            $host->isClientsOnly() => $allowance,
            default => max(0, $allowance - 1),
        };
    }

    /**
     * How many of its plan's companies are taken, its own included unless it
     * is only there to pay.
     */
    public function placesTaken(Company $host): int
    {
        return count($this->coveredBy($host)) + ($host->isClientsOnly() ? 0 : 1);
    }

    /**
     * Whether there is a place left for the company itself, which was only
     * there to pay until now.
     */
    public function hasRoomForItself(Company $host): bool
    {
        $subscription = $this->inner->getSubscriptionFor($host);

        if (! $subscription instanceof Subscription) {
            return true;
        }

        $allowance = $this->allowance($subscription->getPlan());

        return $allowance === -1 || count($this->coverages($host)) < $allowance;
    }

    /**
     * Whether this one is covered by another's subscription, or was.
     */
    public function hasCover(Company $company): bool
    {
        return $this->rowOf($company) instanceof CompanyCoverage;
    }

    /**
     * A company this user owns whose subscription is paid up and has room for
     * one more company; null when there is none. One that is only there to pay
     * has room during its trial too: there is nothing else to try in it.
     */
    public function hostWithRoomFor(User $owner, ?Company $except = null): ?Company
    {
        foreach ($this->ownedBy($owner) as $candidate) {
            if ($except instanceof Company && $candidate->getId()->equals($except->getId())) {
                continue;
            }

            // A covered company does not lend its host's subscription on.
            if ($this->coverageOf($candidate) instanceof CompanyCoverage) {
                continue;
            }

            $subscription = $this->inner->getSubscriptionFor($candidate);
            if (! $subscription instanceof Subscription || (SubscriptionStatus::ACTIVE !== $subscription->getStatus() && ! $this->isTrying($candidate, $subscription))) {
                continue;
            }

            $places = $this->places($candidate, $subscription->getPlan());
            if ($places === -1 || count($this->coverages($candidate)) < $places) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * The company this person only subscribes with, once its plan is full: a
     * client's company made then would have to take a plan of its own, in the
     * client's name (trial of 27/12/2026).
     */
    public function agencyWithoutRoom(User $owner): ?Company
    {
        if ($this->hostWithRoomFor($owner) instanceof Company) {
            return null;
        }

        return array_find($this->ownedBy($owner), static fn (Company $company): bool => $company->isClientsOnly());
    }

    /**
     * The company whose subscription could take this existing one, for its
     * owner to choose to: null when it is covered already, covers others
     * itself, still pays for its own subscription, or the owner has no
     * agency plan with room.
     */
    public function hostOnOffer(Company $company, User $user): ?Company
    {
        if (CompanyRole::Owner !== $this->memberships->findOne($user, $company)?->getRole()) {
            return null;
        }

        if ($company->isClientsOnly() || $this->coverageOf($company) instanceof CompanyCoverage || $this->coverages($company) !== []) {
            return null;
        }

        // Paying for itself: covering it would bill the owner twice.
        $own = $this->inner->getSubscriptionFor($company);
        if ($own instanceof Subscription && $own->isExternallyBilled() && ! in_array($own->getStatus(), [SubscriptionStatus::CANCELLED, SubscriptionStatus::EXPIRED], true)) {
            return null;
        }

        return $this->hostWithRoomFor($user, $company);
    }

    /**
     * The companies the host covers now that the given plan would no longer
     * cover: the latest, beyond its allowance.
     *
     * @return list<Company>
     */
    public function uncoveredOn(Company $host, Plan $plan): array
    {
        $covered = $this->coveredBy($host);
        $places = $this->places($host, $plan);

        return $places === -1 ? [] : array_values(array_slice($covered, $places));
    }

    /**
     * Puts the company under the host's subscription.
     */
    public function cover(Company $company, Company $host): void
    {
        // One that ran out after a handover leaves its place.
        $former = $this->rowOf($company);
        if ($former instanceof CompanyCoverage) {
            $this->entityManager->remove($former);
            $this->entityManager->flush();
        }

        $this->entityManager->persist(new CompanyCoverage($company, $host, DateTimeImmutable::createFromInterface($this->clock->now())));
        $this->entityManager->flush();

        unset($this->hosts[$company->getId()->toRfc4122()]);
    }

    /**
     * The company has a new owner: its agency's subscription goes on paying
     * for HANDOVER_DAYS, no longer — unless the new owner has the agency too.
     * On trial it pays for nothing, and the company stops with the trial.
     * Counted from the subscription's end when that came first. Returns the
     * date; null when nothing ends, or nothing was paid for any more.
     */
    public function handedOverTo(Company $company, User $owner): ?DateTimeImmutable
    {
        $coverage = $this->coverageOf($company);

        if (! $coverage instanceof CompanyCoverage) {
            return null;
        }

        $this->hosts = [];

        // On a plan of its own already: putting it back under the agency's
        // would bill it twice.
        if ($this->standsAlone($coverage)) {
            $this->entityManager->remove($coverage);
            $this->entityManager->flush();

            return null;
        }

        $host = $coverage->getHost();

        if (array_any($this->ownedBy($owner), static fn (Company $owned): bool => $owned->getId()->equals($host->getId()))) {
            $coverage->setEndsAt(null);
            $this->entityManager->flush();

            return null;
        }

        $now = DateTimeImmutable::createFromInterface($this->clock->now());
        $endsAt = match (true) {
            ! $this->hostOf($company) instanceof Company => $now,
            // Never paid for: the trial ends when it was to end.
            $this->trialEndOf($host) instanceof DateTimeImmutable => max($now, $this->trialEndOf($host)),
            default => ($this->hostEndedOn($coverage) ?? $now)->modify(sprintf('+%d days', self::HANDOVER_DAYS)),
        };
        $this->hosts = [];

        $coverage->setEndsAt($endsAt);
        $this->entityManager->flush();

        return $endsAt > $now ? $endsAt : null;
    }

    /**
     * Until when a company whose cover is ending still works; null when its
     * cover is not ending, or has nobody to take it over.
     */
    public function worksUntil(Company $company): ?DateTimeImmutable
    {
        if (! $this->hostOf($company) instanceof Company) {
            return null;
        }

        $coverage = $this->coverageOf($company);

        if (! $coverage instanceof CompanyCoverage) {
            return null;
        }

        $until = $coverage->getEndsAt();

        if (! $until instanceof DateTimeImmutable) {
            $ended = $this->hostEndedOn($coverage);

            // An agency that stops paying does not go on for free in the
            // companies it runs alone, nor one that never paid in any.
            if (! $ended instanceof DateTimeImmutable || $this->trialEndOf($coverage->getHost()) instanceof DateTimeImmutable || ! $this->hasAnotherAdministrator($company)) {
                return null;
            }

            $until = $ended->modify(sprintf('+%d days', self::HANDOVER_DAYS));
        }

        return $until > $this->clock->now() ? $until : null;
    }

    /**
     * Whether this administrator may take the company over from its owner,
     * without being given it: only once nobody pays for it any more. The
     * people working in it would otherwise be locked out of their own
     * invoices by a former accountant's decision.
     */
    public function mayTakeOver(Company $company, User $user): bool
    {
        if (CompanyRole::Admin !== $this->memberships->findOne($user, $company)?->getRole()) {
            return false;
        }

        $coverage = $this->rowOf($company);

        // Already handed over: its former owner does not take it back.
        if ($coverage?->getEndsAt() instanceof DateTimeImmutable) {
            return false;
        }

        if ($coverage instanceof CompanyCoverage && $this->hostOf($company) instanceof Company) {
            return $this->hostEndedOn($coverage) instanceof DateTimeImmutable;
        }

        // Left out by its agency: it never had a plan of its own. Nobody is
        // invited into a company still waiting for its first one.
        return SubscriptionStatus::PENDING === $this->inner->getSubscriptionFor($company)?->getStatus();
    }

    /**
     * When the cover of a company handed over ran out, while it has no plan
     * of its own; null otherwise.
     */
    public function ranOutOn(Company $company): ?DateTimeImmutable
    {
        $coverage = $this->rowOf($company);

        return $coverage instanceof CompanyCoverage && $this->hasRunOut($coverage) && ! $this->hasOwnPlan($company) ? $coverage->getEndsAt() : null;
    }

    /**
     * The companies handed over whose cover ran out.
     *
     * @return list<Company>
     */
    public function ranOut(): array
    {
        /** @var list<CompanyCoverage> $coverages */
        $coverages = $this->entityManager->getRepository(CompanyCoverage::class)
            ->createQueryBuilder('coverage')
            ->where('coverage.endsAt <= :now')
            ->setParameter('now', DateTimeImmutable::createFromInterface($this->clock->now()), Types::DATETIME_IMMUTABLE)
            ->getQuery()
            ->getResult();

        return array_map(static fn (CompanyCoverage $coverage): Company => $coverage->getCovered(), $coverages);
    }

    /**
     * Until when the company works, its administrators not having been told
     * yet that its agency stopped paying; null otherwise. Remembers that they
     * now are, so they are told once each time the agency stops.
     */
    public function warnOnce(Company $company): ?DateTimeImmutable
    {
        $until = $this->worksUntil($company);
        $coverage = $this->coverageOf($company);

        // Handed over: its new owner was told then.
        if (! $until instanceof DateTimeImmutable || ! $coverage instanceof CompanyCoverage || $coverage->getEndsAt() instanceof DateTimeImmutable) {
            return null;
        }

        if ($coverage->getWarnedAt() instanceof DateTimeImmutable && $coverage->getWarnedAt() >= $this->hostEndedOn($coverage)) {
            return null;
        }

        $coverage->setWarnedAt(DateTimeImmutable::createFromInterface($this->clock->now()));
        $this->entityManager->flush();

        return $until;
    }

    /**
     * For this request, answers with the company's own subscription: its new
     * owner is choosing a plan while the former one's still covers it. False
     * when its cover is not ending.
     */
    public function chooseOwnPlan(Company $company): bool
    {
        if (! $this->coverageOf($company)?->getEndsAt() instanceof DateTimeImmutable) {
            return false;
        }

        $this->choosing = $company;
        $this->hosts = [];

        return true;
    }

    public function reset(): void
    {
        $this->hosts = [];
        $this->choosing = null;
    }

    private function coverageOf(Company $company): ?CompanyCoverage
    {
        $coverage = $this->rowOf($company);

        return $coverage instanceof CompanyCoverage && ! $this->hasRunOut($coverage) ? $coverage : null;
    }

    private function rowOf(Company $company): ?CompanyCoverage
    {
        return $this->entityManager->getRepository(CompanyCoverage::class)->findOneBy(['covered' => $company]);
    }

    private function hasRunOut(CompanyCoverage $coverage): bool
    {
        return $coverage->getEndsAt() instanceof DateTimeImmutable && $coverage->getEndsAt() <= $this->clock->now();
    }

    /**
     * Handed over, and on a plan of its own already, or choosing it.
     */
    private function standsAlone(CompanyCoverage $coverage): bool
    {
        if (! $coverage->getEndsAt() instanceof DateTimeImmutable) {
            return false;
        }

        if ($this->choosing instanceof Company && $this->choosing->getId()->equals($coverage->getCovered()->getId())) {
            return true;
        }

        return $this->hasOwnPlan($coverage->getCovered());
    }

    private function hasOwnPlan(Company $company): bool
    {
        $own = $this->inner->getSubscriptionFor($company);

        return $own instanceof Subscription
            && (SubscriptionStatus::ACTIVE === $own->getStatus() || (SubscriptionStatus::TRIAL === $own->getStatus() && $own->isExternallyBilled()));
    }

    private function isTrying(Company $host, Subscription $subscription): bool
    {
        return $host->isClientsOnly()
            && SubscriptionStatus::TRIAL === $subscription->getStatus()
            && $subscription->getEndDate() > $this->clock->now();
    }

    /**
     * When the trial of a host that has paid nothing yet ends, or ended; null
     * once it has subscribed, even when it is to be billed later.
     */
    private function trialEndOf(Company $host): ?DateTimeImmutable
    {
        $subscription = $this->inner->getSubscriptionFor($host);

        return $subscription instanceof Subscription && SubscriptionStatus::TRIAL === $subscription->getStatus() && ! $subscription->isExternallyBilled()
            ? DateTimeImmutable::createFromInterface($subscription->getEndDate())
            : null;
    }

    private function hostEndedOn(CompanyCoverage $coverage): ?DateTimeImmutable
    {
        $subscription = $this->inner->getSubscriptionFor($coverage->getHost());

        if (! $subscription instanceof Subscription || ! SubscriptionEndRetention::hasEnded($subscription, DateTimeImmutable::createFromInterface($this->clock->now()))) {
            return null;
        }

        return DateTimeImmutable::createFromInterface($subscription->getEndDate());
    }

    private function hasAnotherAdministrator(Company $company): bool
    {
        // The company picker asks about companies other than the open one.
        return $this->acrossCompanies(fn (): bool => array_any(
            $this->memberships->forCompany($company),
            static fn (Membership $membership): bool => CompanyRole::Admin === $membership->getRole(),
        ));
    }

    /**
     * @return list<CompanyCoverage>
     */
    private function coverages(Company $host): array
    {
        /** @var list<CompanyCoverage> $coverages */
        $coverages = $this->entityManager->getRepository(CompanyCoverage::class)->findBy(['host' => $host], ['createdAt' => 'ASC', 'id' => 'ASC']);

        return array_values(array_filter($coverages, fn (CompanyCoverage $coverage): bool => ! $this->hasRunOut($coverage) && ! $this->standsAlone($coverage)));
    }

    /**
     * Read with the company filter off, as FreePlanAllowance does: under it,
     * a user's memberships would answer with the open company only.
     *
     * @return list<Company>
     */
    private function ownedBy(User $user): array
    {
        return $this->acrossCompanies(
            fn (): array => array_map(static fn (Membership $membership): Company => $membership->getCompany(), $this->memberships->ownedBy($user)),
        );
    }

    /**
     * Reads without the company filter, which answers for the open company only.
     *
     * @template T
     *
     * @param callable(): T $read
     *
     * @return T
     */
    private function acrossCompanies(callable $read): mixed
    {
        $filters = $this->entityManager->getFilters();
        $wasEnabled = $filters->isEnabled('company');
        $selected = $wasEnabled ? $this->companySelector->getCompany() : null;

        if ($wasEnabled) {
            $filters->disable('company');
        }

        try {
            return $read();
        } finally {
            if ($wasEnabled) {
                // Through the selector: Doctrine re-enables a filter without its parameters.
                if ($selected instanceof Ulid) {
                    $this->companySelector->switchCompany($selected);
                } else {
                    $filters->enable('company');
                }
            }
        }
    }
}
