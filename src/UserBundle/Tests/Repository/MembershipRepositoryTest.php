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

namespace Augias\UserBundle\Tests\Repository;

use Augias\CoreBundle\Company\CompanySelector;
use Augias\CoreBundle\Entity\Company;
use Augias\CoreBundle\Test\Factory\CompanyFactory;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Augias\UserBundle\Entity\Membership;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Enum\CompanyRole;
use Augias\UserBundle\Repository\MembershipRepository;
use Augias\UserBundle\Test\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[CoversClass(MembershipRepository::class)]
#[Group('functional')]
final class MembershipRepositoryTest extends KernelTestCase
{
    use EnsureApplicationInstalled;

    /**
     * Where a client's reply goes when the company has no address of its
     * own: its owners, not those who only work in it, nor another company's.
     */
    public function testOwnerEmailsAreTheCompanysOwnersOnly(): void
    {
        $company = $this->em()->find(Company::class, $this->company->getId());
        $other = $this->em()->find(Company::class, CompanyFactory::createOne()->getId());
        self::assertInstanceOf(Company::class, $company);
        self::assertInstanceOf(Company::class, $other);

        $this->member($company, 'zoe@owner.test', CompanyRole::Owner);
        $this->member($company, 'anna@owner.test', CompanyRole::Owner);
        $this->member($company, 'bob@billing.test', CompanyRole::Billing);
        $this->member($other, 'eve@elsewhere.test', CompanyRole::Owner);
        $this->em()->flush();

        // Asked while the company is selected, as a message is sent: the
        // company filter reads memberships too.
        self::getContainer()->get(CompanySelector::class)->switchCompany($company->getId());

        $repository = $this->em()->getRepository(Membership::class);
        self::assertInstanceOf(MembershipRepository::class, $repository);

        self::assertSame(['anna@owner.test', 'zoe@owner.test'], $repository->ownerEmails($company->getId()));
    }

    private function member(Company $company, string $email, CompanyRole $role): void
    {
        $user = $this->em()->find(User::class, UserFactory::createOne(['email' => $email, 'companies' => []])->getId());
        self::assertInstanceOf(User::class, $user);
        $user->addCompany($company, $role);
    }

    private function em(): EntityManagerInterface
    {
        $em = self::getContainer()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $em);

        return $em;
    }
}
