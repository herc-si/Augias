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
use Augias\CoreBundle\Test\Factory\CompanyFactory;
use Augias\CoreBundle\Test\Traits\DoctrineTestTrait;
use Augias\SaasBundle\Action\TrialInvitationAction;
use Augias\SaasBundle\Entity\GiftedTime;
use Augias\SaasBundle\Entity\TrialInvitation;
use Augias\SaasBundle\Entity\TrialInvitationClaim;
use Augias\SaasBundle\EventSubscriber\CompanyEventSubscriber;
use Augias\SaasBundle\EventSubscriber\TrialInvitationLoginListener;
use Augias\SaasBundle\Gift\GiftReason;
use Augias\SaasBundle\Gift\GiftUnit;
use Augias\SaasBundle\Gift\TrialInvitations;
use Augias\Test\SaasKernel;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Test\Factory\UserFactory;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use SolidWorx\Platform\SaasBundle\Entity\Plan;
use SolidWorx\Platform\SaasBundle\Entity\Subscription;
use SolidWorx\Platform\SaasBundle\Enum\SubscriptionStatus;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Http\Authenticator\AuthenticatorInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;
use Zenstruck\Browser\Test\HasBrowser;

#[CoversClass(TrialInvitations::class)]
#[CoversClass(TrialInvitationAction::class)]
#[CoversClass(TrialInvitationLoginListener::class)]
#[CoversClass(CompanyEventSubscriber::class)]
#[CoversClass(\Augias\UserBundle\Action\Register::class)]
#[Group('functional')]
#[Group('saas-kernel')]
final class TrialInvitationTest extends WebTestCase
{
    use HasBrowser;
    use DoctrineTestTrait;

    private Plan $entreprise;

    #[Override]
    protected static function getKernelClass(): string
    {
        return SaasKernel::class;
    }

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        // The hosted service, as `saas_enabled` reads it.
        $_SERVER['AUGIAS_PLATFORM'] = $_ENV['AUGIAS_PLATFORM'] = 'saas';

        $this->entreprise = new Plan()->setName('Entreprise')->setPlanId('price_ent_' . bin2hex(random_bytes(3)))->setPrice(1999);
        $this->em->persist($this->entreprise);
        $this->em->flush();
    }

    public function testTheLinkTellsAVisitorWhatTheyAreOffered(): void
    {
        $invitation = $this->invitation();

        $this->browser()
            ->visit('/try/' . $invitation->getCode())
            ->assertSuccessful()
            ->assertSee('The Entreprise plan, free for 3 weeks')
            ->assertSee('No card needed to start.');
    }

    public function testTheLinkOpensSignUpEvenWhenItIsClosedToThePublic(): void
    {
        $_SERVER['AUGIAS_ALLOW_REGISTRATION'] = $_ENV['AUGIAS_ALLOW_REGISTRATION'] = '0';
        $invitation = $this->invitation();

        $browser = $this->browser()->visit('/register')->assertStatus(404);
        $browser
            ->visit('/try/' . $invitation->getCode())
            ->visit('/register')
            ->assertSuccessful();
    }

    public function testALinkThatCanNoLongerBeUsedSaysSo(): void
    {
        $revoked = $this->invitation();
        $this->invitations()->revoke($revoked);
        $expired = $this->invitation(expiresAt: new DateTimeImmutable('-1 day'));

        foreach (['/try/' . $revoked->getCode(), '/try/' . $expired->getCode(), '/try/abcdefghijkmnopqrstu'] as $url) {
            $this->browser()
                ->visit($url)
                ->assertStatus(404)
                ->assertSee('This invitation is no longer valid');
        }
    }

    public function testASignedInVisitorKeepsItForTheirNextCompany(): void
    {
        $invitation = $this->invitation();
        $user = $this->user();

        $this->browser()
            ->interceptRedirects()
            ->actingAs($user)
            ->visit('/try/' . $invitation->getCode())
            ->assertRedirectedTo('/create-company');

        self::assertSame($invitation->getId()->toBase58(), $this->invitations()->claimedBy($user)?->getId()->toBase58());
    }

    public function testSigningInAfterFollowingTheLinkKeepsItWithTheAccount(): void
    {
        $invitation = $this->invitation();
        $user = $this->user();

        $session = new Session(new MockArraySessionStorage());
        $session->set(TrialInvitationAction::SESSION_KEY, $invitation->getCode());
        $request = new Request();
        $request->setSession($session);

        // @phpstan-ignore symfonyContainer.serviceNotFound
        $listener = self::getContainer()->get(TrialInvitationLoginListener::class);
        self::assertInstanceOf(TrialInvitationLoginListener::class, $listener);
        $listener(new LoginSuccessEvent(
            $this->createStub(AuthenticatorInterface::class),
            new SelfValidatingPassport(new UserBadge((string) $user->getEmail(), static fn (): User => $user)),
            new UsernamePasswordToken($user, 'main', $user->getRoles()),
            $request,
            null,
            'main',
        ));

        self::assertFalse($session->has(TrialInvitationAction::SESSION_KEY));
        self::assertNotNull($this->invitations()->claimedBy($user));
    }

    public function testTheCompanyCreatedNextTriesTheInvitationsPlanForItsTime(): void
    {
        $invitation = $this->invitation();
        $user = $this->user();
        $this->invitations()->claim($user, $invitation);

        $before = new DateTimeImmutable();
        $this->browser()
            ->actingAs($user)
            ->visit('/create-company')
            ->assertSee('The Entreprise plan, free for 3 weeks')
            ->fillField('company[name]', 'Invited Co')
            ->click('Create Company')
            ->assertSuccessful();

        $company = $this->em->getRepository(Company::class)->findOneBy(['name' => 'Invited Co']);
        self::assertInstanceOf(Company::class, $company);
        $subscription = $this->em->getRepository(Subscription::class)->findOneBy(['subscriber' => $company]);
        self::assertInstanceOf(Subscription::class, $subscription);
        self::assertSame(SubscriptionStatus::TRIAL, $subscription->getStatus());
        self::assertSame($this->entreprise->getId()->toBase58(), $subscription->getPlan()->getId()->toBase58());
        self::assertEqualsWithDelta($before->modify('+21 days')->getTimestamp(), $subscription->getEndDate()->getTimestamp(), 120);

        $invitation = $this->em->find(TrialInvitation::class, $invitation->getId());
        self::assertInstanceOf(TrialInvitation::class, $invitation);
        $this->em->refresh($invitation);
        self::assertSame(1, $invitation->getUses());
        self::assertNull($this->em->getRepository(TrialInvitationClaim::class)->findOneBy(['user' => $user]));
        $gift = $this->em->getRepository(GiftedTime::class)->findOneBy(['company' => $company]);
        self::assertInstanceOf(GiftedTime::class, $gift);
        self::assertSame(GiftedTime::BY_INVITATION, $gift->getGrantedBy());
    }

    public function testTheLastPlaceGoesToOneCompanyOnly(): void
    {
        $invitation = $this->invitation(maxUses: 1);
        $first = $this->companyFor($this->user());
        $second = $this->companyFor($secondUser = $this->user());

        self::assertNotNull($this->invitations()->redeem($invitation, $this->user(), $first[0], $first[1]));
        self::assertNull($this->invitations()->redeem($invitation, $secondUser, $second[0], $second[1]));
        self::assertSame(1, $invitation->getUses());
        self::assertFalse($invitation->isUsable(new DateTimeImmutable()));
    }

    #[Override]
    protected function tearDown(): void
    {
        unset($_SERVER['AUGIAS_PLATFORM'], $_ENV['AUGIAS_PLATFORM'], $_SERVER['AUGIAS_ALLOW_REGISTRATION'], $_ENV['AUGIAS_ALLOW_REGISTRATION']);
        parent::tearDown();
    }

    /**
     * @return array{Company, Subscription}
     */
    private function companyFor(User $user): array
    {
        $company = CompanyFactory::createOne();
        $company = $this->em->find(Company::class, $company->getId());
        self::assertInstanceOf(Company::class, $company);
        $subscription = $this->em->getRepository(Subscription::class)->findOneBy(['subscriber' => $company]) ?? new Subscription()->setSubscriber($company);
        $subscription->setPlan($this->entreprise)->setStatus(SubscriptionStatus::PENDING)->setStartDate(new DateTimeImmutable())->setEndDate(new DateTimeImmutable());
        $this->em->persist($subscription);
        $this->em->flush();

        return [$company, $subscription];
    }

    public function testTheLastDayEndsAtMidnightWhereItWasTyped(): void
    {
        $midnight = new DateTimeImmutable('2030-01-01 00:00', new DateTimeZone('Pacific/Auckland'));
        $invitation = $this->invitation(expiresAt: $midnight);
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        $saved = $em->find(TrialInvitation::class, $invitation->getId());
        self::assertInstanceOf(TrialInvitation::class, $saved);
        self::assertSame($midnight->getTimestamp(), $saved->getExpiresAt()?->getTimestamp());
    }

    private function invitation(?int $maxUses = null, ?DateTimeImmutable $expiresAt = null): TrialInvitation
    {
        return $this->invitations()->create($this->entreprise, 3, GiftUnit::Week, GiftReason::Promotion, 'Salon des indépendants', $maxUses, $expiresAt, 'operator@herc-si.test');
    }

    private function invitations(): TrialInvitations
    {
        // @phpstan-ignore symfonyContainer.serviceNotFound
        $invitations = self::getContainer()->get(TrialInvitations::class);
        self::assertInstanceOf(TrialInvitations::class, $invitations);

        return $invitations;
    }

    private function user(): User
    {
        $user = UserFactory::new()->withAuthenticatorApp()->create(['companies' => []]);
        $user = $this->em->find(User::class, $user->getId());
        self::assertInstanceOf(User::class, $user);

        return $user;
    }
}
