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

use Augias\ClientBundle\Entity\Address;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Address::class)]
final class AddressTest extends TestCase
{
    /**
     * « 69003 Lyon », as French mail reads it, not « Lyon, 69003 » (recette
     * du 21/12/2026).
     */
    public function testThePostcodeComesBeforeTheTownOnOneLine(): void
    {
        $address = new Address()
            ->setStreet1('12 rue de la République')
            ->setZip('69003')
            ->setCity('Lyon')
            ->setCountry('FR');

        self::assertSame("12 rue de la République\n69003 Lyon\nFrance", (string) $address);
    }

    public function testATownWithoutPostcodeStandsAlone(): void
    {
        self::assertSame('Lyon', (string) new Address()->setCity('Lyon'));
    }
}
