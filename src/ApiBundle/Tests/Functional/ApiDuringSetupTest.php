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

namespace Augias\ApiBundle\Tests\Functional;

use Augias\ApiBundle\Test\ApiTestCase;
use Augias\ClientBundle\Entity\Client;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Onboarding\Journey\SetupJourney;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;

/**
 * A valid token was answered with a redirect to the setup pages as long as its
 * owner had not finished them: a token signs in on each request, and signing
 * in is where the setup is picked up again (26/12/2026).
 *
 * @see \Augias\UserBundle\Onboarding\EventSubscriber\OnboardingLoginListener
 */
#[Group('functional')]
final class ApiDuringSetupTest extends ApiTestCase
{
    protected function getResourceClass(): string
    {
        return Client::class;
    }

    public function testATokenIsAnsweredWhileTheSetupIsUnderWay(): void
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $journey = self::getContainer()->get(SetupJourney::class);

        foreach ($entityManager->getRepository(User::class)->findAll() as $user) {
            $journey->start($user);
            self::assertTrue($journey->isUnderWay($user));
        }

        self::$client->request('GET', '/api/clients', ['headers' => ['accept' => 'application/ld+json']]);

        self::assertResponseStatusCodeSame(200);
    }
}
