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

use Augias\ClientBundle\Action\AddressSearch;
use Augias\CoreBundle\Test\Traits\DoctrineTestTrait;
use Augias\UserBundle\Test\Factory\UserFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Browser\Test\HasBrowser;

#[CoversClass(AddressSearch::class)]
#[Group('functional')]
final class AddressSearchTest extends WebTestCase
{
    use HasBrowser;
    use DoctrineTestTrait;

    /**
     * Answered in JSON, to someone signed in; too short to be asked of the
     * service (AddressesTest covers what it answers).
     */
    public function testAnswersInJson(): void
    {
        $user = UserFactory::createOne(['companies' => [$this->company]]);

        self::assertSame([], $this->browser()->actingAs($user)->get('/clients/addresses?q=4b')->assertSuccessful()->assertJson()->json()->decoded());
    }
}
