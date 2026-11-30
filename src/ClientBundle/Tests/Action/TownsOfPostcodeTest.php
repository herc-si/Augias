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

namespace Augias\ClientBundle\Tests\Action;

use Augias\ClientBundle\Action\TownsOfPostcode;
use Augias\CoreBundle\Test\Traits\DoctrineTestTrait;
use Augias\UserBundle\Test\Factory\UserFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Browser\Test\HasBrowser;

#[CoversClass(TownsOfPostcode::class)]
#[Group('functional')]
final class TownsOfPostcodeTest extends WebTestCase
{
    use HasBrowser;
    use DoctrineTestTrait;

    public function testAPostcodeGivesItsTowns(): void
    {
        $user = UserFactory::createOne(['companies' => [$this->company]]);

        $browser = $this->browser()->actingAs($user);

        self::assertSame(["Villeneuve-d'Ascq"], $browser->get('/clients/towns/59650')->assertSuccessful()->assertJson()->json()->decoded());
        self::assertSame([], $browser->get('/clients/towns/00000')->assertSuccessful()->json()->decoded());
    }

    public function testOnlyAPostcodeIsAsked(): void
    {
        $user = UserFactory::createOne(['companies' => [$this->company]]);

        $this->browser()
            ->actingAs($user)
            ->get('/clients/towns/Paris')
            ->assertStatus(404);
    }
}
