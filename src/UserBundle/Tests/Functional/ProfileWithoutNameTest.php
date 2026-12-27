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

use Augias\CoreBundle\Test\Factory\CompanyFactory;
use Augias\CoreBundle\Test\Traits\DoctrineTestTrait;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Test\Factory\UserFactory;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Zenstruck\Browser\Test\HasBrowser;
use function str_repeat;

/**
 * Sign-up asks for an address and a password, never for a name: the profile
 * works without one (trial of 27/12/2026, where choosing a language was
 * refused for want of a first name).
 */
#[Group('functional')]
final class ProfileWithoutNameTest extends WebTestCase
{
    use HasBrowser;
    use DoctrineTestTrait;

    public function testTheMobileIsSavedWithoutAName(): void
    {
        $user = $this->account();

        $this->browser()
            ->actingAs($user)
            ->visit('/profile/edit')
            ->fillField('profile[mobile]', '0601020304')
            ->fillField('profile[current_password]', 'password')
            ->interceptRedirects()
            ->click('button.btn-save')
            ->assertRedirected();

        self::assertSame('+33601020304', $this->fresh($user)->getMobile());
        self::assertNull($this->fresh($user)->getFirstName());
    }

    public function testTheProfileShowsTheAddressInPlaceOfAMissingName(): void
    {
        $this->browser()
            ->actingAs($this->account())
            ->visit('/profile')
            ->assertSuccessful()
            ->assertSeeIn('.profile-name', 'nameless@profile.test')
            ->assertSeeIn('.profile-avatar', 'N');
    }

    public function testTheAddressIsStillChecked(): void
    {
        $user = $this->account();
        UserFactory::createOne(['email' => 'taken@profile.test', 'companies' => [CompanyFactory::createOne()]]);

        $refusals = [
            '' => 'This value should not be blank.',
            'not-an-address' => 'This value is not a valid email address.',
            'taken@profile.test' => 'This address is already used by another account.',
            'someone@mailinator.com' => 'Disposable or temporary email addresses are not allowed.',
        ];

        foreach ($refusals as $email => $refusal) {
            $this->browser()
                ->actingAs($user)
                ->visit('/profile/edit')
                ->fillField('profile[email]', $email)
                ->fillField('profile[current_password]', 'password')
                ->interceptRedirects()
                ->click('button.btn-save')
                ->assertStatus(200)
                ->assertFieldEquals('profile[email]', $email)
                ->assertSee($refusal)
                // Refused, not signed out: the session keeps the stored account.
                ->visit('/profile')
                ->assertOn('/profile')
                ->assertSeeIn('.profile-name', 'nameless@profile.test');

            self::assertSame('nameless@profile.test', $this->fresh($user)->getEmail());
        }
    }

    public function testAWrongPasswordOrATooLongNameIsRefused(): void
    {
        $user = $this->account();

        foreach ([['Jo', 'wrong'], [str_repeat('a', 46), 'password']] as [$name, $password]) {
            $this->browser()
                ->actingAs($user)
                ->visit('/profile/edit')
                ->fillField('profile[firstName]', $name)
                ->fillField('profile[current_password]', $password)
                ->interceptRedirects()
                ->click('button.btn-save')
                ->assertStatus(200);

            self::assertNull($this->fresh($user)->getFirstName());
        }
    }

    private function fresh(User $user): User
    {
        $this->em->clear();
        $fresh = $this->em->find(User::class, $user->getId());
        self::assertInstanceOf(User::class, $fresh);

        return $fresh;
    }

    private function account(): User
    {
        $user = UserFactory::createOne([
            'email' => 'nameless@profile.test',
            'companies' => [CompanyFactory::createOne(['name' => 'Alpha Inc'])],
            'verified' => true,
            'firstName' => null,
            'lastName' => null,
            'mobile' => '',
        ]);

        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        self::assertInstanceOf(UserPasswordHasherInterface::class, $hasher);

        $user->setPassword($hasher->hashPassword($user, 'password'));
        $this->em->flush();

        return $user;
    }
}
