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

namespace Augias\CoreBundle\Tests\Migration;

use Augias\AccountingBundle\Entity\LedgerEntry;
use Augias\AccountingBundle\Enum\LedgerBook;
use Augias\ClientBundle\Entity\Client;
use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\ClientBundle\Test\Factory\ContactFactory;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Augias\TaxBundle\Test\Factory\TaxFactory;
use Brick\Math\BigInteger;
use DateTimeImmutable;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManagerInterface;
use DoctrineMigrations\Version40000_76;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use function str_repeat;

#[Group('functional')]
final class NamesStoredAsHtmlMigrationTest extends KernelTestCase
{
    use EnsureApplicationInstalled;

    public function testNamesAreBackToWhatWasTyped(): void
    {
        $manager = self::getContainer()->get('doctrine')->getManager();
        self::assertInstanceOf(EntityManagerInterface::class, $manager);

        $client = ClientFactory::createOne(['name' => 'Frites &amp; Co &#43; &#34;Fils&#34;', 'company' => $this->company]);
        $plain = ClientFactory::createOne(['name' => 'Moules & Cie; Lille', 'company' => $this->company]);
        $contact = ContactFactory::createOne(['firstName' => 'Anne &amp; Luc', 'lastName' => 'A&#61;B', 'client' => $client, 'company' => $this->company]);
        $tax = TaxFactory::createOne(['name' => 'TVA &amp; taxe', 'company' => $this->company]);
        $open = $this->entry($client);
        $sealed = $this->entry($client)->setHash(str_repeat('a', 64))->setLockedAt(new DateTimeImmutable());
        $manager->persist($open);
        $manager->persist($sealed);
        $manager->flush();

        new Version40000_76($manager->getConnection(), new NullLogger())->postUp(new Schema());

        foreach ([$client, $plain, $contact, $tax, $open, $sealed] as $record) {
            $manager->refresh($record);
        }

        self::assertSame('Frites & Co + "Fils"', $client->getName());
        self::assertSame('Moules & Cie; Lille', $plain->getName());
        self::assertSame('Anne & Luc', $contact->getFirstName());
        self::assertSame('A=B', $contact->getLastName());
        self::assertSame('TVA & taxe', $tax->getName());
        self::assertSame('Frites & Co', $open->getCounterpartyName());
        // Part of the entry's hash.
        self::assertSame('Frites &amp; Co', $sealed->getCounterpartyName());
    }

    private function entry(Client $client): LedgerEntry
    {
        $entry = new LedgerEntry()
            ->setBook(LedgerBook::Revenue)
            ->setEntryDate(new DateTimeImmutable('today'))
            ->setLabel('Paid')
            ->setCounterpartyName('Frites &amp; Co')
            ->setCounterparty($client)
            ->setAmount(BigInteger::of(1000))
            ->setCurrencyCode('EUR');
        $entry->setCompany($this->company);

        return $entry;
    }
}
