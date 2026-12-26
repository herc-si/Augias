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

namespace Augias\UserBundle\Tests\Functional;

use Augias\AccountingBundle\Entity\LedgerEntry;
use Augias\AccountingBundle\Enum\LedgerBook;
use Augias\ApiBundle\ApiTokenManager;
use Augias\ClientBundle\Entity\Client;
use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\CoreBundle\Company\ClosureReason;
use Augias\CoreBundle\Entity\Company;
use Augias\CoreBundle\Test\Factory\CompanyFactory;
use Augias\CoreBundle\Test\Traits\DoctrineTestTrait;
use Augias\InvoiceBundle\Enum\InvoiceStatus;
use Augias\InvoiceBundle\Test\Factory\InvoiceFactory;
use Augias\PaymentBundle\Test\Factory\PaymentFactory;
use Augias\PaymentBundle\Test\Factory\PaymentMethodFactory;
use Augias\UserBundle\Entity\Membership;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Entity\UserInvitation;
use Augias\UserBundle\Enum\CompanyRole;
use Augias\UserBundle\Repository\MembershipRepository;
use Augias\UserBundle\Test\Factory\UserFactory;
use Brick\Math\BigInteger;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Zenstruck\Browser\KernelBrowser;
use Zenstruck\Browser\Test\HasBrowser;

/**
 * What each role may do in a company, held where it matters: the pages, the
 * forms, the API — and who may change the members themselves.
 */
#[Group('functional')]
final class CompanyRolesTest extends WebTestCase
{
    use HasBrowser;
    use DoctrineTestTrait;

    private Company $shop;

    private Client $client;

    public function testAnAccountantReadsButChangesNoDocument(): void
    {
        $accountant = $this->member(CompanyRole::Accountant);

        $this->as($accountant)
            ->visit('/invoices/')
            ->assertSuccessful()
            ->visit('/accounting/')
            ->assertSuccessful()
            ->visit('/invoices/create/' . $this->client->getId())
            ->assertStatus(403)
            ->assertSee('Accountant')
            ->visit('/settings')
            ->assertStatus(403);
    }

    /**
     * An empty list offers to add the first record, except to who may not.
     */
    public function testAnEmptyListOffersNothingTheRoleIsRefused(): void
    {
        foreach ([[CompanyRole::Accountant, 0], [CompanyRole::Billing, 1]] as [$role, $links]) {
            $browser = $this->as($this->member($role));

            foreach (['/quotes/' => '/quotes/create', '/bills/' => '/bills/add', '/suppliers/' => '/suppliers/add'] as $list => $add) {
                $browser->visit($list)->assertSuccessful();
                self::assertCount($links, $browser->crawler()->filter(sprintf('.datagrid-empty a[href="%s"]', $add)), $list);
            }
        }
    }

    public function testBillingChangesDocumentsButNotTheSettings(): void
    {
        $billing = $this->member(CompanyRole::Billing);

        $this->as($billing)
            ->visit('/invoices/create/' . $this->client->getId())
            ->assertSuccessful()
            ->visit('/settings')
            ->assertStatus(403)
            ->visit('/users/invite')
            ->assertStatus(403)
            ->visit('/profile/exports')
            ->assertStatus(403);
    }

    /**
     * Who writes the invoices matches the payments received, and does not see
     * what the company earns and owes (Rémi, 25/12/2026).
     */
    public function testBillingReachesTheBankButNotTheBooks(): void
    {
        $billing = $this->member(CompanyRole::Billing);
        $accountant = $this->member(CompanyRole::Accountant);
        $closed = ['/accounting/', '/accounting/declarations', '/invoices/reports/sales-and-purchases'];

        $browser = $this->as($billing)->visit('/')->assertSuccessful();

        foreach ($closed as $page) {
            self::assertCount(0, $browser->crawler()->filter(sprintf('a[href="%s"]', $page)), $page);
        }

        $browser->visit('/accounting/bank')->assertSuccessful()->visit('/invoices/reports')->assertSuccessful();

        foreach ($closed as $page) {
            $browser->visit($page)->assertStatus(403)->assertSee("gives no access to this company's accounting");
        }

        $browser = $this->as($accountant);

        foreach ($closed as $page) {
            $browser->visit($page)->assertSuccessful();
        }
    }

    /**
     * No page leads to one the role is refused: the payments list linked the
     * method to its settings, the notification preferences the integrations.
     */
    public function testBillingIsShownNoLinkItWouldBeRefused(): void
    {
        $members = [[$this->member(CompanyRole::Billing), 0], [$this->member(CompanyRole::Admin), 1]];
        $method = PaymentMethodFactory::createOne(['company' => $this->shop, 'name' => 'Bank transfer', 'gatewayName' => 'bank_transfer', 'enabled' => true]);
        $invoice = InvoiceFactory::createOne(['company' => $this->shop, 'client' => $this->client, 'status' => InvoiceStatus::Pending]);
        PaymentFactory::createOne(['company' => $this->shop, 'client' => $this->client, 'invoice' => $invoice, 'method' => $method]);

        foreach ($members as [$member, $links]) {
            $browser = $this->as($member)->visit('/payments/')->assertSuccessful()->assertSee('Bank transfer');
            self::assertCount($links, $browser->crawler()->filter('td:not(.datagrid-card) a[href^="/payments/methods"]'));

            // The same on the card a phone shows.
            self::assertCount($links, $browser->crawler()->filter('.datagrid-card a[href^="/payments/methods"]'));

            $browser->visit('/profile/notifications')->assertSuccessful();
            self::assertCount($links, $browser->crawler()->filter('.integration-management-card a[href="/notifications/integrations"]'));
        }
    }

    public function testOnlyTheOwnerClosesTheCompany(): void
    {
        $admin = $this->member(CompanyRole::Admin);

        $this->as($admin)
            ->visit('/settings')
            ->assertSuccessful()
            ->post('/delete-company')
            ->assertStatus(403);

        $this->assertStillMember($admin);
    }

    /**
     * Closing waits thirty days, during which the company is read-only for
     * everyone, its data can still be exported, and the owner can call it off.
     */
    public function testTheOwnerClosesTheCompanyAndCanCallItOff(): void
    {
        $owner = $this->member(CompanyRole::Owner);
        $billing = $this->member(CompanyRole::Billing);

        $browser = $this->as($owner)->visit('/settings')->assertSuccessful();
        $token = $browser->crawler()->filter('#deleteCompanyForm input[name=_csrf_token]')->attr('value');

        $browser->post('/delete-company', ['body' => ['_csrf_token' => $token]])
            ->assertSuccessful()
            ->assertOn('/profile/exports')
            ->assertSee('The closure is scheduled for');

        $this->as($billing)
            ->visit('/invoices/')
            ->assertSuccessful()
            ->assertSee('This company will close on')
            ->visit('/invoices/create/' . $this->client->getId())
            ->assertStatus(403)
            ->assertSee('read-only');

        $browser = $this->as($owner)->visit('/dashboard')->assertSuccessful();
        $cancel = $browser->crawler()->filter('form[action="/cancel-company-closure"] input[name=_token]')->attr('value');
        $browser->post('/cancel-company-closure', ['body' => ['_token' => $cancel]])
            ->assertSuccessful()
            ->assertSee('The closure was cancelled.');

        $this->as($billing)
            ->visit('/invoices/create/' . $this->client->getId())
            ->assertSuccessful();
    }

    /**
     * A deletion that follows the end of the subscription is not the owner's
     * to call off: renewing is.
     */
    public function testTheOwnerCannotCallOffADeletionThatFollowsTheSubscription(): void
    {
        $owner = $this->member(CompanyRole::Owner);
        $shop = $this->em->find(Company::class, $this->shop->getId());
        self::assertInstanceOf(Company::class, $shop);
        // Asked for first, only to be handed the form's token.
        $shop->scheduleClosure(new DateTimeImmutable('+60 days'));
        $this->em->flush();
        $browser = $this->as($owner)->visit('/dashboard')->assertSuccessful();
        $token = $browser->crawler()->filter('form[action="/cancel-company-closure"] input[name=_token]')->attr('value');

        $shop = $this->em->find(Company::class, $this->shop->getId());
        self::assertInstanceOf(Company::class, $shop);
        $shop->scheduleClosure(new DateTimeImmutable('+60 days'), ClosureReason::SubscriptionEnded);
        $this->em->flush();

        $browser->visit('/dashboard');
        self::assertCount(0, $browser->crawler()->filter('form[action="/cancel-company-closure"]'), 'No button for it.');

        $browser->post('/cancel-company-closure', ['body' => ['_token' => $token]])
            ->assertSuccessful()
            ->assertSee('renewing it is what calls it off');

        $this->em->clear();
        $shop = $this->em->find(Company::class, $this->shop->getId());
        self::assertInstanceOf(Company::class, $shop);
        self::assertSame(ClosureReason::SubscriptionEnded, $shop->getClosureReason());
    }

    /**
     * The FEC is the books taken out: an accountant downloads it, billing
     * does not, like any export.
     */
    public function testTheFecGoesToWhoMayExport(): void
    {
        $accountant = $this->member(CompanyRole::Accountant);
        $billing = $this->member(CompanyRole::Billing);

        $entry = new LedgerEntry()
            ->setBook(LedgerBook::Revenue)
            ->setEntryDate(new DateTimeImmutable('2026-03-10'))
            ->setLabel('Paid')
            ->setCounterpartyName('Acme')
            ->setAmount(BigInteger::of(12000))
            ->setCurrencyCode('EUR');
        $entry->setCompany($this->em->find(Company::class, $this->shop->getId()));
        $this->em->persist($entry);
        $this->em->flush();

        $this->as($accountant)
            ->visit('/accounting/')
            ->assertSuccessful()
            ->assertSee('FEC')
            ->visit('/accounting/fec/2026')
            ->assertSuccessful()
            ->use(static function (KernelBrowser $browser): void {
                // A text file, not a page: read the response itself.
                $response = $browser->client()->getResponse();
                self::assertStringContainsString('FEC20261231.txt', (string) $response->headers->get('Content-Disposition'));
                self::assertStringStartsWith("JournalCode\t", (string) $response->getContent());
            });

        $this->as($billing)
            ->visit('/accounting/fec/2026')
            ->assertStatus(403);
    }

    public function testTheMenuOnlyOffersWhatTheRoleOpens(): void
    {
        $billing = $this->member(CompanyRole::Billing);

        $this->as($billing)
            ->visit('/dashboard')
            ->assertSuccessful()
            ->assertElementCount('a[href="/settings"]', 0)
            ->assertSeeElement('a[href="/invoices/"]');
    }

    public function testTheOwnerTakesAMembersAccessAway(): void
    {
        $owner = $this->member(CompanyRole::Owner);
        $billing = $this->member(CompanyRole::Billing);

        $browser = $this->as($owner)->visit('/users')->assertSuccessful();
        $token = $browser->crawler()->filter(sprintf('form[action="/users/members/%s/remove"] input[name=_token]', $billing->getId()->toBase32()))->attr('value');

        $browser->post('/users/members/' . $billing->getId()->toBase32() . '/remove', ['body' => ['_token' => $token]])
            ->assertSuccessful()
            ->assertSee('The access was taken away.');

        self::assertNull($this->memberships()->findOne($billing, $this->shop));
    }

    public function testAnAdministratorCannotTouchTheOwner(): void
    {
        $owner = $this->member(CompanyRole::Owner);
        $admin = $this->member(CompanyRole::Admin);

        $browser = $this->as($admin)->visit('/users')->assertSuccessful();

        // No button for it, and a hand-made request is refused all the same.
        self::assertCount(0, $browser->crawler()->filter(sprintf('form[action="/users/members/%s/remove"]', $owner->getId()->toBase32())));

        $this->assertStillMember($owner, CompanyRole::Owner);
    }

    /**
     * A member who lost their phone and their codes is set free by the owner
     * or an administrator, on their own password, instead of writing to
     * support (Rémi, 02/12/2026).
     */
    public function testTheOwnerResetsAColleaguesSecondFactor(): void
    {
        $owner = $this->member(CompanyRole::Owner);
        $billing = $this->withSecondFactor($this->member(CompanyRole::Billing));
        $this->setPassword($owner, 'Owner-Secret-2026');
        $action = sprintf('/users/members/%s/reset-second-factor', $billing->getId()->toBase32());

        $browser = $this->as($owner)->visit('/users')->assertSuccessful();
        $token = $browser->crawler()->filter(sprintf('form[action="%s"] input[name=_token]', $action))->attr('value');

        $browser->post($action, ['body' => ['_token' => $token, 'password' => 'not it']])
            ->assertSuccessful()
            ->assertSee('Wrong password: the two-factor authentication was not reset.');
        self::assertTrue($this->reload($billing)->isTotpAuthenticationEnabled());

        $browser->post($action, ['body' => ['_token' => $token, 'password' => 'Owner-Secret-2026']])
            ->assertSuccessful()
            ->assertSee('The two-factor authentication was reset; the member is told by email.');

        $billing = $this->reload($billing);
        self::assertFalse($billing->isTotpAuthenticationEnabled());
        self::assertSame([], $billing->getBackUpCodes());
    }

    /**
     * No button where the rule refuses (MembershipManagerTest has the rule):
     * not on the owner for an administrator, not on an account that belongs
     * to other companies too.
     */
    public function testTheButtonIsOnlyWhereTheResetIsAllowed(): void
    {
        // Made first: making a company selects it, and the members are
        // then read through the shop's.
        $other = CompanyFactory::createOne(['name' => 'Elsewhere']);
        $owner = $this->member(CompanyRole::Owner);
        $admin = $this->member(CompanyRole::Admin);
        $billing = $this->member(CompanyRole::Billing);
        $elsewhere = $this->member(CompanyRole::Accountant);

        $user = $this->reload($elsewhere);
        $company = $this->em->find(Company::class, $other->getId());
        self::assertInstanceOf(Company::class, $company);
        $user->addCompany($company, CompanyRole::Owner);
        $this->em->flush();

        $browser = $this->as($admin)->visit('/users')->assertSuccessful();
        $form = static fn (User $user): string => sprintf('form[action="/users/members/%s/reset-second-factor"]', $user->getId()->toBase32());

        self::assertCount(0, $browser->crawler()->filter($form($owner)));
        self::assertCount(0, $browser->crawler()->filter($form($admin)));
        self::assertCount(1, $browser->crawler()->filter($form($billing)));
        self::assertCount(0, $browser->crawler()->filter($form($elsewhere)));
    }

    public function testTheOwnerCannotLeaveButCanHandTheCompanyOver(): void
    {
        $owner = $this->member(CompanyRole::Owner);
        $admin = $this->member(CompanyRole::Admin);

        $browser = $this->as($owner)->visit('/users')->assertSuccessful();
        self::assertCount(0, $browser->crawler()->filter('form[action="/users/leave"]'), 'The owner is offered no way to leave.');

        $token = $browser->crawler()->filter(sprintf('form[action="/users/members/%s/make-owner"] input[name=_token]', $admin->getId()->toBase32()))->attr('value');
        $browser->post('/users/members/' . $admin->getId()->toBase32() . '/make-owner', ['body' => ['_token' => $token]])
            ->assertSuccessful();

        $this->assertStillMember($admin, CompanyRole::Owner);
        $this->assertStillMember($owner, CompanyRole::Admin);
    }

    /**
     * Each role is named once, next to its radio button: the theme printed
     * it a second time, with a « required » star on every option (02/12/2026).
     */
    public function testTheInvitationFormNamesEachRoleOnce(): void
    {
        $owner = $this->member(CompanyRole::Owner);

        $crawler = $this->as($owner)->visit('/users/invite')->assertSuccessful()->crawler();

        self::assertCount(3, $crawler->filter('input[name="user_invite[role]"]'));
        self::assertCount(0, $crawler->filter('label.required[for^="user_invite_role_"]'));
        self::assertCount(3, $crawler->filter('.form-selectgroup-item .form-check-label'));
    }

    public function testAnInvitationBringsItsRole(): void
    {
        $owner = $this->member(CompanyRole::Owner);

        $browser = $this->as($owner)->visit('/users/invite')->assertSuccessful();
        $form = $browser->crawler()->filter('button.btn-save')->form([
            'user_invite[email]' => 'books@shop.test',
            'user_invite[role]' => CompanyRole::Accountant->value,
        ]);
        $browser->client()->submit($form);

        $invitation = $this->em->getRepository(UserInvitation::class)->findOneBy(['email' => 'books@shop.test']);
        self::assertInstanceOf(UserInvitation::class, $invitation);
        self::assertSame(CompanyRole::Accountant, $invitation->getRole());
    }

    public function testAMemberTakenOffIsSentBackToTheCompanyPicker(): void
    {
        $billing = $this->member(CompanyRole::Billing);
        $browser = $this->as($billing)->visit('/invoices/')->assertSuccessful();

        $em = self::getContainer()->get('doctrine')->getManager();
        $membership = $this->memberships()->findOne($billing, $this->shop);
        self::assertInstanceOf(Membership::class, $membership);
        $em->remove($membership);
        $em->flush();
        $em->clear();

        $browser->interceptRedirects()
            ->visit('/invoices/')
            ->assertStatus(302)
            ->assertHeaderContains('Location', '/select-company');
    }

    public function testTheApiFollowsTheRole(): void
    {
        $accountant = $this->member(CompanyRole::Accountant);
        $token = self::getContainer()->get(ApiTokenManager::class)->getOrCreate($accountant, 'Roles test')->plaintext;
        $headers = ['X-API-TOKEN' => $token, 'Accept' => 'application/ld+json', 'Content-Type' => 'application/ld+json'];

        $this->browser()
            ->get('/api/clients', ['headers' => $headers])
            ->assertSuccessful()
            ->post('/api/clients', ['headers' => $headers, 'body' => '{"name":"Nope","currencyCode":"EUR"}'])
            ->assertStatus(403);
    }

    private function withSecondFactor(User $user): User
    {
        $user = $this->reload($user);
        $user->setTotpSecret('JBSWY3DPEHPK3PXP');
        $user->setBackUpCodes(['A1B2C3-D4E5F6']);
        $this->em->flush();

        return $user;
    }

    private function setPassword(User $user, string $password): void
    {
        $user = $this->reload($user);
        $user->setPassword(self::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, $password));
        $this->em->flush();
    }

    private function reload(User $user): User
    {
        $this->em->clear();
        $user = $this->em->find(User::class, $user->getId());
        self::assertInstanceOf(User::class, $user);

        return $user;
    }

    private function as(User $user): KernelBrowser
    {
        $this->em->clear();

        return $this->browser()->actingAs($this->em->find(User::class, $user->getId()));
    }

    private function member(CompanyRole $role): User
    {
        if (! isset($this->shop)) {
            $shop = CompanyFactory::createOne(['name' => 'Shop']);
            self::assertInstanceOf(Company::class, $shop);
            $this->shop = $shop;
            $client = ClientFactory::createOne(['company' => $this->shop, 'name' => 'Acme']);
            self::assertInstanceOf(Client::class, $client);
            $this->client = $client;
        }

        $user = UserFactory::createOne(['companies' => []]);
        self::assertInstanceOf(User::class, $user);

        $user = $this->em->find(User::class, $user->getId());
        $shop = $this->em->find(Company::class, $this->shop->getId());
        self::assertInstanceOf(User::class, $user);
        self::assertInstanceOf(Company::class, $shop);
        $user->addCompany($shop, $role);
        $this->em->flush();

        return $user;
    }

    private function assertStillMember(User $user, ?CompanyRole $role = null): void
    {
        $this->em->clear();
        $membership = $this->memberships()->findOne($user, $this->shop);

        self::assertInstanceOf(Membership::class, $membership);

        if ($role instanceof CompanyRole) {
            self::assertSame($role, $membership->getRole());
        }
    }

    private function memberships(): MembershipRepository
    {
        return self::getContainer()->get(MembershipRepository::class);
    }
}
