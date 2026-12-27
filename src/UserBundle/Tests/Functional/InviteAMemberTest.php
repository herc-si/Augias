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
use Augias\UserBundle\Test\Factory\UserFactory;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Browser\Test\HasBrowser;

#[Group('functional')]
final class InviteAMemberTest extends WebTestCase
{
    use HasBrowser;
    use DoctrineTestTrait;

    public function testAMemberIsNotInvitedAgainAndTheRefusalIsTranslated(): void
    {
        $user = UserFactory::createOne([
            'email' => 'owner@invite.test',
            'companies' => [CompanyFactory::createOne()],
            'verified' => true,
        ]);

        $this->browser()
            ->actingAs($user)
            ->visit('/users/invite')
            ->fillField('user_invite[email]', 'owner@invite.test')
            ->selectFieldOption('user_invite[role]', 'billing')
            ->click('button[type=submit].btn-primary')
            ->assertOn('/users')
            ->assertSee('This person already has access to this company.');
    }
}
