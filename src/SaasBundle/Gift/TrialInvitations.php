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

namespace Augias\SaasBundle\Gift;

use Augias\CoreBundle\Entity\Company;
use Augias\SaasBundle\Entity\GiftedTime;
use Augias\SaasBundle\Entity\TrialInvitation;
use Augias\SaasBundle\Entity\TrialInvitationClaim;
use Augias\UserBundle\Entity\User;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use Psr\Clock\ClockInterface;
use SolidWorx\Platform\SaasBundle\Entity\Plan;
use SolidWorx\Platform\SaasBundle\Entity\Subscription;
use SolidWorx\Platform\SaasBundle\Entity\SubscriptionLog;
use SolidWorx\Platform\SaasBundle\Enum\SubscriptionLogType;
use SolidWorx\Platform\SaasBundle\Subscription\SubscriptionManager;
use SolidWorx\Platform\SaasBundle\Trial\TrialManagerInterface;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\String\ByteString;
use function date_default_timezone_get;
use function sprintf;
use function trim;

/**
 * Trial invitations: links that let whoever signs up through them try one
 * plan for a set time.
 *
 * Following a link is recorded with the account (a claim); the trial starts
 * when that account creates its company, see CompanyEventSubscriber. Until
 * then nothing is used up, so a link followed and never acted on costs no
 * place under the cap.
 *
 * Someone who already had a trial may still take one this way: the link was
 * handed to them on purpose, and its cap is what bounds it. The one-trial-
 * per-account rule is about the default trial, open to anyone who signs up.
 *
 * @see \Augias\SaasBundle\Tests\Gift\TrialInvitationsTest
 */
// Public: the operator console, which is not part of Augias, calls it.
#[Autoconfigure(public: true)]
final readonly class TrialInvitations
{
    /**
     * Without 0, O, I and l, so a code read aloud or copied by hand survives.
     */
    private const string ALPHABET = '123456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';

    private const int CODE_LENGTH = 20;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private SubscriptionManager $subscriptionManager,
        private TrialManagerInterface $trialManager,
        private ClockInterface $clock,
    ) {
    }

    public function create(Plan $plan, int $amount, GiftUnit $unit, GiftReason $reason, string $label, ?int $maxUses, ?DateTimeImmutable $expiresAt, string $operator): TrialInvitation
    {
        if ($amount < 1 || $amount > $unit->maximum()) {
            throw new InvalidArgumentException(GiftRefused::AMOUNT);
        }

        if (trim($label) === '' || ($maxUses !== null && $maxUses < 1)) {
            throw new InvalidArgumentException('Trial invitations need a label, and a cap of at least one use when they have one.');
        }

        $invitation = new TrialInvitation(
            code: ByteString::fromRandom(self::CODE_LENGTH, self::ALPHABET)->toString(),
            plan: $plan,
            amount: $amount,
            unit: $unit,
            reason: $reason,
            label: trim($label),
            maxUses: $maxUses,
            // Doctrine drops the zone: midnight typed in Paris, saved as it is,
            // would be read back as midnight UTC, one or two hours later.
            expiresAt: $expiresAt?->setTimezone(new DateTimeZone(date_default_timezone_get())),
            createdBy: $operator,
            createdAt: $this->now(),
        );

        $this->entityManager->persist($invitation);
        $this->entityManager->flush();

        return $invitation;
    }

    public function revoke(TrialInvitation $invitation): void
    {
        $invitation->revoke($this->now());
        $this->entityManager->flush();
    }

    /**
     * The invitation behind a code, while it can still be used.
     */
    public function usable(string $code): ?TrialInvitation
    {
        $invitation = $this->entityManager->getRepository(TrialInvitation::class)->findOneBy(['code' => $code]);

        return $invitation instanceof TrialInvitation && $invitation->isUsable($this->now()) ? $invitation : null;
    }

    public function claim(User $user, TrialInvitation $invitation): void
    {
        $claim = $this->entityManager->getRepository(TrialInvitationClaim::class)->findOneBy(['user' => $user]);

        if ($claim instanceof TrialInvitationClaim) {
            $claim->setInvitation($invitation, $this->now());
        } else {
            $this->entityManager->persist(new TrialInvitationClaim($user, $invitation, $this->now()));
        }

        $this->entityManager->flush();
    }

    /**
     * The invitation this account followed, if it can still be used.
     */
    public function claimedBy(User $user): ?TrialInvitation
    {
        $claim = $this->entityManager->getRepository(TrialInvitationClaim::class)->findOneBy(['user' => $user]);

        if (! $claim instanceof TrialInvitationClaim) {
            return null;
        }

        $invitation = $claim->getInvitation();

        return $invitation->isUsable($this->now()) ? $invitation : null;
    }

    /**
     * Starts the invitation's trial on a new company's subscription, which
     * is already on the invitation's plan.
     *
     * The use is taken with one guarded UPDATE, so two sign-ups racing for
     * the last place cannot both have it; the one that loses gets null, and
     * the default trial instead.
     */
    public function redeem(TrialInvitation $invitation, User $user, Company $company, Subscription $subscription): ?GiftedTime
    {
        $now = $this->now();

        $taken = $this->entityManager->createQuery(sprintf(
            'UPDATE %s i SET i.uses = i.uses + 1 WHERE i.id = :id AND i.revokedAt IS NULL AND (i.maxUses IS NULL OR i.uses < i.maxUses) AND (i.expiresAt IS NULL OR i.expiresAt > :now)',
            TrialInvitation::class,
        ))
            ->setParameter('id', $invitation->getId(), UlidType::NAME)
            ->setParameter('now', $now)
            ->execute();

        $this->entityManager->refresh($invitation);

        if ($taken !== 1) {
            return null;
        }

        $end = $now->add($invitation->getDuration());
        $this->subscriptionManager->startTrial($subscription, $end);

        // The account's trial, for the onboarding e-mails, when it has none yet.
        if (! $this->trialManager->userHasTrial($user)) {
            $this->trialManager->createTrial($user, $subscription);
        }

        $gift = new GiftedTime(
            company: $company,
            plan: $invitation->getPlan(),
            amount: $invitation->getAmount(),
            unit: $invitation->getUnit(),
            reason: $invitation->getReason(),
            comment: $invitation->getLabel(),
            grantedBy: GiftedTime::BY_INVITATION,
            grantedAt: $now,
            previousEnd: null,
            newEnd: $end,
            billedByStripe: false,
            invitation: $invitation,
        );
        $this->entityManager->persist($gift);

        $log = new SubscriptionLog()
            ->setType(SubscriptionLogType::TRIAL_STARTED)
            ->setComment(sprintf('Trial from the invitation "%s": %d %s', $invitation->getLabel(), $invitation->getAmount(), $invitation->getUnit()->value))
            ->setMetadata(['invitation' => $invitation->getId()->toBase58(), 'reason' => $invitation->getReason()->value]);
        $subscription->addLog($log);
        $this->entityManager->persist($log);

        $claim = $this->entityManager->getRepository(TrialInvitationClaim::class)->findOneBy(['user' => $user]);
        if ($claim instanceof TrialInvitationClaim) {
            $this->entityManager->remove($claim);
        }

        $this->entityManager->flush();

        return $gift;
    }

    private function now(): DateTimeImmutable
    {
        return DateTimeImmutable::createFromInterface($this->clock->now());
    }
}
