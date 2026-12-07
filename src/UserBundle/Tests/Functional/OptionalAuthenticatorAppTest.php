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

use Augias\CoreBundle\Entity\Company;
use Augias\CoreBundle\Test\Factory\CompanyFactory;
use Augias\CoreBundle\Test\Traits\DoctrineTestTrait;
use Augias\DashboardBundle\Checklist\Items\SetUpSecondFactorItem;
use Augias\Test\SaasKernel;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Enum\CompanyRole;
use Augias\UserBundle\Security\EmailCodePolicy;
use Augias\UserBundle\Test\Factory\UserFactory;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Zenstruck\Browser\Test\HasBrowser;

/**
 * On the service, the authenticator app is offered, not required (Rémi,
 * 07/12/2026): the dashboard's checklist keeps it in sight.
 */
#[CoversClass(SetUpSecondFactorItem::class)]
#[Group('functional')]
#[Group('saas-kernel')]
final class OptionalAuthenticatorAppTest extends WebTestCase
{
    use HasBrowser;
    use DoctrineTestTrait;

    #[Override]
    protected static function getKernelClass(): string
    {
        return SaasKernel::class;
    }

    /**
     * Required from 22/11 to 07/12/2026: every page led to the settings.
     */
    public function testAnAccountWithoutTheAppGoesThroughAndFindsItInTheChecklist(): void
    {
        $this->browser()
            ->actingAs($this->user(totp: false))
            ->visit('/dashboard')
            ->assertOn('/dashboard')
            ->assertSuccessful()
            ->assertSee('Set up two-factor authentication')
            ->visit('/clients')
            ->assertSuccessful()
            ->assertOn('/clients/')
            ->visit('/profile/2fa')
            ->assertSuccessful()
            ->assertSee('Authenticator app recommended');
    }

    public function testTheSettingsNoLongerRecommendTheAppOnceItIsThere(): void
    {
        // Before the browser, whose first page would otherwise read the user as it was created.
        $user = $this->user(totp: true);

        $this->browser()
            ->actingAs($user)
            ->visit('/profile/2fa')
            ->assertSuccessful()
            ->assertNotSee('Authenticator app recommended');
    }

    /**
     * On the service, a code by email is no second factor: the item stays.
     */
    public function testOnlyTheAppCompletesTheChecklistItem(): void
    {
        $user = $this->user(totp: false);
        self::assertFalse($this->isItemComplete($user));

        $user->enableEmailAuth(true);
        self::assertFalse($this->isItemComplete($user));

        $user->setTotpSecret('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP');
        self::assertTrue($this->isItemComplete($user));
    }

    public function testAnUnconfirmedAddressIsConfirmedFirst(): void
    {
        $this->browser()
            ->actingAs($this->user(totp: false, verified: false))
            ->visit('/dashboard')
            ->assertStatus(403)
            ->assertSee('Verify your email address');
    }

    private function isItemComplete(User $user): bool
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($user);

        return new SetUpSecondFactorItem($security, self::getContainer()->get(EmailCodePolicy::class))->isComplete();
    }

    private function user(bool $totp, bool $verified = true): User
    {
        $company = CompanyFactory::createOne(['name' => 'Shop']);
        $company = $this->em->find(Company::class, $company->getId());
        self::assertInstanceOf(Company::class, $company);

        $user = UserFactory::createOne(['companies' => [], 'verified' => $verified, 'email' => 'jo@totp.test']);
        $user = $this->em->find(User::class, $user->getId());
        self::assertInstanceOf(User::class, $user);
        $user->addCompany($company, CompanyRole::Owner);
        $user->setTotpSecret($totp ? 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP' : '');
        $this->em->flush();

        return $user;
    }
}
