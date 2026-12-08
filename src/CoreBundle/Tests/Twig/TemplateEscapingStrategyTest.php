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

namespace Augias\CoreBundle\Tests\Twig;

use Augias\ClientBundle\Entity\Client;
use Augias\CoreBundle\Twig\TemplateEscapingStrategy;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Twig\Environment;

#[CoversClass(TemplateEscapingStrategy::class)]
#[Group('functional')]
final class TemplateEscapingStrategyTest extends KernelTestCase
{
    use EnsureApplicationInstalled;

    public function testOnlyTextTemplatesAreLeftUnescaped(): void
    {
        $strategy = new TemplateEscapingStrategy();

        self::assertFalse($strategy->guess('@AugiasClient/Email/client_create.text.twig'));
        self::assertFalse($strategy->guess('@AugiasPayment/Email/payment.txt.twig'));
        self::assertSame('html', $strategy->guess('@AugiasClient/Email/client_create.html.twig'));
        self::assertSame('html', $strategy->guess('__string_template__0123456789'));
    }

    public function testTheTextVersionOfAnEmailShowsTheNameAsTyped(): void
    {
        $client = new Client();
        $client->setName('Frites & Co');
        $twig = self::getContainer()->get(Environment::class);

        self::assertStringContainsString('Frites & Co', $twig->render('@AugiasClient/Email/client_create.text.twig', ['client' => $client]));
        self::assertSame('Frites &amp; Co', $twig->createTemplate('{{ name }}')->render(['name' => 'Frites & Co']));
    }
}
