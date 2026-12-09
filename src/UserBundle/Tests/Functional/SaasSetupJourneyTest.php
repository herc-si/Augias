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

use Augias\CoreBundle\Test\Traits\DoctrineTestTrait;
use Augias\Test\SaasKernel;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Onboarding\Journey\SetupJourney;
use Augias\UserBundle\Test\Factory\UserFactory;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Browser\Test\HasBrowser;

/**
 * On the service too, the second factor ends the setup journey and can be
 * left for later (Rémi, 07/12/2026): the dashboard's checklist keeps it.
 */
#[CoversClass(SetupJourney::class)]
#[Group('functional')]
#[Group('saas-kernel')]
final class SaasSetupJourneyTest extends WebTestCase
{
    use HasBrowser;
    use DoctrineTestTrait;

    #[Override]
    protected static function getKernelClass(): string
    {
        return SaasKernel::class;
    }

    public function testTheSecondFactorCanWaitInTheChecklist(): void
    {
        $user = UserFactory::createOne(['companies' => [], 'email' => 'jo@saas-journey.test']);
        $user = $this->em->find(User::class, $user->getId());
        self::assertInstanceOf(User::class, $user);
        $user->setTotpSecret('');
        $this->em->flush();

        $browser = $this->browser()->actingAs($user);
        $browser
            ->visit('/onboarding')
            ->fillField('form[company][companyName]', 'Acme')
            ->selectFieldOption('form[company][companyCurrency]', 'EUR')
            ->click('Continue')
            ->assertOn('/onboarding/identity')
            ->fillField('company_identity[siren]', '306138900')
            ->fillField('company_identity[siret]', '30613890001294')
            ->checkField('company_identity[vatExempt]')
            ->fillField('company_identity[street1]', '4 boulevard de Mons')
            ->fillField('company_identity[zip]', '59650')
            ->fillField('company_identity[city]', "Villeneuve-d'Ascq")
            ->click('Continue')
            ->assertOn('/onboarding/einvoicing')
            ->click('Later')
            ->assertOn('/onboarding/documents')
            ->click('Later')
            ->assertOn('/onboarding/security');

        // The identity step's address asks for the towns of a postcode during
        // the journey (30/11/2026).
        self::assertSame(["Villeneuve-d'Ascq"], $browser->get('/clients/towns/59650')->assertSuccessful()->json()->decoded());

        // Left for later, it does not close the application (07/12/2026).
        $browser
            ->visit('/onboarding/security')
            ->click('Later')
            ->assertOn('/dashboard')
            // Electronic invoicing not connected is what the way out says.
            ->assertSee('electronic invoicing is not active yet')
            ->assertSee('Set up two-factor authentication');
    }
}
