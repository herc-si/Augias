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

namespace Augias\ClientBundle\Tests\Entity;

use Augias\ClientBundle\Entity\Client;
use Augias\ClientBundle\Entity\Contact;
use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\ConstraintViolationInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Two people may have the same name, two businesses of one name are the same
 * one entered twice (Rémi, 25/12/2026).
 */
#[Group('functional')]
final class ClientNamesakesTest extends KernelTestCase
{
    use EnsureApplicationInstalled;

    #[TestWith([false, false, false])]
    #[TestWith([true, true, true])]
    #[TestWith([true, false, false])]
    #[TestWith([false, true, false])]
    public function testOnlyABusinessKeepsItsNameToItself(bool $first, bool $second, bool $refused): void
    {
        ClientFactory::createOne(['company' => $this->company, 'name' => 'Odile Garnier', 'isCompany' => $first, 'archived' => null]);

        $namesake = new Client()->setName('Odile Garnier')->setIsCompany($second);
        $namesake->setCompany($this->company);

        $messages = array_map(
            static fn (ConstraintViolationInterface $violation): string => $violation->getPropertyPath() . ' ' . $violation->getMessageTemplate(),
            iterator_to_array(self::getContainer()->get(ValidatorInterface::class)->validate($namesake)),
        );

        self::assertSame($refused, in_array('name client.name.already_used', $messages, true));

        if (! $refused) {
            $manager = self::getContainer()->get('doctrine')->getManager();
            $manager->persist($namesake);
            $manager->flush();
            self::assertCount(2, $manager->getRepository(Client::class)->findBy(['name' => 'Odile Garnier']));
        }
    }

    public function testAnIndividualIsChosenByNameAndAddress(): void
    {
        $contact = new Contact()->setFirstName('Odile')->setEmail('odile@cabinet.test');
        $client = new Client()->setName('Odile Garnier')->addContact($contact);

        self::assertSame('Odile Garnier', $client->labelInLists());
        self::assertSame('Odile Garnier (odile@cabinet.test)', $client->setIsCompany(false)->labelInLists());
        self::assertSame('Paul', new Client()->setName('Paul')->setIsCompany(false)->labelInLists());
    }
}
