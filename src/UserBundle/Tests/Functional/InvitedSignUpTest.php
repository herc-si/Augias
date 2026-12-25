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

use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Entity\UserInvitation;
use Augias\UserBundle\Enum\CompanyRole;
use Augias\UserBundle\Enum\InvitationStatus;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * Someone invited who has no account yet signs up from the link and is in the
 * company, in the role the invitation gave: it answered a 500 (25/12/2026).
 */
#[Group('functional')]
final class InvitedSignUpTest extends WebTestCase
{
    use EnsureApplicationInstalled;
    use SolvesRegistrationChallenge;

    public function testSomeoneInvitedSignsUpAndJoins(): void
    {
        $manager = self::getContainer()->get('doctrine')->getManager();
        $inviter = new User();
        $inviter->setEmail('inviter@example.com')->setPassword('invalid')->setEnabled(true);
        $manager->persist($inviter);

        $invitation = new UserInvitation();
        $invitation->setEmail('accountant@cabinet.test')
            ->setInvitedBy($inviter)
            ->setCompany($this->company)
            ->setRole(CompanyRole::Accountant)
            ->setStatus(InvitationStatus::Pending);
        $manager->persist($invitation);
        $manager->flush();

        $id = (string) $invitation->getId();
        $company = $this->company->getId();
        self::ensureKernelShutdown();

        $client = self::createClient();
        $answer = $this->solvedChallenge($client);
        $crawler = $client->request(Request::METHOD_GET, '/register?invitation=' . $id);
        self::assertResponseIsSuccessful();
        $form = $crawler->filter('form')->form([
            'register[plainPassword]' => 'Sup3rStr0ngP@ssw0rd',
            'register[acceptTerms]' => '1',
        ]);
        $values = $form->getPhpValues();
        $values['register']['captcha'] = $answer;
        $client->request($form->getMethod(), $form->getUri(), $values);

        self::assertResponseRedirects();

        $manager = self::getContainer()->get('doctrine')->getManager();
        $user = $manager->getRepository(User::class)->findOneBy(['email' => 'accountant@cabinet.test']);
        self::assertInstanceOf(User::class, $user);
        self::assertCount(1, $user->getMemberships());
        self::assertTrue($company->equals($user->getMemberships()->first()->getCompany()->getId()));
        self::assertSame(CompanyRole::Accountant, $user->getMemberships()->first()->getRole());
        self::assertSame(0, $manager->getRepository(UserInvitation::class)->count([]));
    }
}
