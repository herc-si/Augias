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

use Augias\ClientBundle\Entity\Client;
use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Augias\TaxBundle\Entity\TaxIdentifier;
use Augias\TaxBundle\Test\Factory\TaxIdentifierFactory;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManagerInterface;
use DoctrineMigrations\Version40000_77;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[Group('functional')]
final class SupplierNumberLabelMigrationTest extends KernelTestCase
{
    use EnsureApplicationInstalled;

    public function testANumberTakesTheNameOfWhatItIs(): void
    {
        $manager = self::getContainer()->get('doctrine')->getManager();
        self::assertInstanceOf(EntityManagerInterface::class, $manager);

        $expected = [];

        foreach (['85332291500010' => 'SIRET', '853 322 915' => 'SIREN', 'IE4276970QH' => 'TVA intracommunautaire', '12-34' => 'Autre'] as $value => $label) {
            $expected[] = [$this->identifier(ClientFactory::createOne(['company' => $this->company]), 'Tax ID', (string) $value), $label];
        }

        $known = ClientFactory::createOne(['company' => $this->company]);
        $expected[] = [$this->identifier($known, 'SIREN', '306138900'), 'SIREN'];
        $expected[] = [$this->identifier($known, 'Tax ID', '306138900'), 'Autre'];
        $expected[] = [$this->identifier($known, 'Adresse électronique', '306138900_COMPTA'), 'Adresse électronique'];

        new Version40000_77($manager->getConnection(), new NullLogger())->postUp(new Schema());

        foreach ($expected as [$identifier, $label]) {
            $manager->refresh($identifier);
            self::assertSame($label, $identifier->getLabel(), (string) $identifier->getValue());
        }
    }

    private function identifier(Client $client, string $label, string $value): TaxIdentifier
    {
        return TaxIdentifierFactory::createOne(['company' => $this->company, 'client' => $client, 'label' => $label, 'value' => $value]);
    }
}
