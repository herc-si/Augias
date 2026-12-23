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

namespace Augias\QuoteBundle\Tests\Functional;

use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Augias\QuoteBundle\Entity\Line;
use Augias\QuoteBundle\Entity\Quote;
use Augias\QuoteBundle\Enum\QuoteStatus;
use Augias\QuoteBundle\Test\Factory\QuoteFactory;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Twig\Environment;
use function array_map;
use function basename;
use function dirname;
use function glob;

/**
 * The email of a quote said how much, never for what (Rémi, 23/12/2026).
 */
#[CoversNothing]
#[Group('functional')]
final class QuoteEmailLinesTest extends KernelTestCase
{
    use EnsureApplicationInstalled;

    /**
     * @return iterable<string, array{string}>
     */
    public static function emails(): iterable
    {
        yield 'default' => ['@AugiasQuote/Email/quote.html.twig'];

        $designs = glob(dirname(__DIR__, 2) . '/Resources/views/Templates/*/email.html.twig') ?: [];

        foreach (array_map(static fn (string $file): string => basename(dirname($file)), $designs) as $design) {
            yield $design => ['@AugiasQuote/Templates/' . $design . '/email.html.twig'];
        }
    }

    #[DataProvider('emails')]
    public function testItSaysWhatIsQuoted(string $template): void
    {
        $quote = QuoteFactory::createOne([
            'client' => ClientFactory::createOne(['currencyCode' => 'EUR', 'company' => $this->company]),
            'company' => $this->company,
            'status' => QuoteStatus::Pending,
        ]);
        self::assertInstanceOf(Quote::class, $quote);
        $quote->setSubject('Bathroom repairs');
        $quote->addLine(new Line()->setDescription('Boiler repair')->setPrice(10000)->setQty(2)->setTotal(20000));
        $quote->addLine(new Line()->setDescription('Call-out charge')->setPrice(3000)->setQty(1)->setTotal(3000));
        $quote->addLine(new Line()->setDescription('Works on weekdays only')->setNote(true)->setPrice(0)->setQty(1));

        $html = self::getContainer()->get(Environment::class)->render($template, ['quote' => $quote]);

        self::assertStringContainsString('Bathroom repairs', $html);
        self::assertMatchesRegularExpression('/Boiler repair \(2\D+100/', $html);
        self::assertStringContainsString('200', $html);
        self::assertStringContainsString('Call-out charge', $html);
        self::assertStringNotContainsString('Call-out charge (', $html);
        self::assertStringContainsString('Works on weekdays only', $html);
    }
}
