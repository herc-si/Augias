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

use Augias\ClientBundle\Entity\Client;
use Augias\ClientBundle\Entity\Contact;
use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\ClientBundle\Test\Factory\ContactFactory;
use Augias\CoreBundle\Pdf\Generator;
use Augias\CoreBundle\Test\LiveComponentTest;
use Augias\InvoiceBundle\DTO\InvoiceFormDTO;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Entity\Line as InvoiceLine;
use Augias\InvoiceBundle\Twig\Components\CreateInvoice;
use Augias\QuoteBundle\DTO\QuoteFormDTO;
use Augias\QuoteBundle\Entity\Line as QuoteLine;
use Augias\QuoteBundle\Entity\Quote;
use Augias\QuoteBundle\Twig\Components\CreateQuote;
use Carbon\CarbonImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Mpdf\MpdfException;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Log\NullLogger;
use Throwable;

/**
 * A document whose PDF could not be made, on "Save and send" (recette,
 * 21/12/2026). The quote had been saved as sent all the same: tried again, it
 * made a second one. The invoice ended in an error page once issued: saved
 * again, it issued a second invoice.
 */
#[CoversClass(CreateQuote::class)]
#[CoversClass(CreateInvoice::class)]
final class SendFailureTest extends LiveComponentTest
{
    protected function setUp(): void
    {
        parent::setUp();

        self::getContainer()->set(Generator::class, new class() extends Generator {
            public function __construct()
            {
                parent::__construct(sys_get_temp_dir(), new NullLogger());
            }

            #[Override]
            public function generate(string $html, bool $protect = true): string
            {
                throw new MpdfException('The HTML code size is larger than pcre.backtrack_limit 1000000.');
            }
        });
    }

    public function testAQuoteThatCouldNotBeSentIsNotSaved(): void
    {
        $dto = new QuoteFormDTO();
        [$dto->client, $contact] = $this->clientWithContact();
        $dto->users->add($contact);
        $dto->lines->add(new QuoteLine()->setDescription('Pose')->setPrice(5500)->setQty(3)->updateTotal());

        try {
            $this->createLiveComponent(name: CreateQuote::class, data: ['dto' => $dto], client: $this->client)
                ->actingAs($this->getUser())
                ->call('saveSend');
        } catch (Throwable) {
            // Said to the user as an error; nothing is left behind.
        }

        self::assertSame(0, $this->entityManager()->getRepository(Quote::class)->count([]));
    }

    public function testAnInvoiceThatCouldNotBeEmailedStaysIssuedOnce(): void
    {
        $dto = new InvoiceFormDTO();
        [$dto->client, $contact] = $this->clientWithContact();
        $dto->users->add($contact);
        $dto->invoiceDate = CarbonImmutable::now();
        $dto->lines->add(new InvoiceLine()->setDescription('Pose')->setPrice(5500)->setQty(3)->updateTotal());

        $component = $this->createLiveComponent(name: CreateInvoice::class, data: ['dto' => $dto], client: $this->client)
            ->actingAs($this->getUser())
            ->call('saveSend');

        $invoices = $this->entityManager()->getRepository(Invoice::class)->findAll();
        self::assertCount(1, $invoices);
        self::assertNotSame('', $invoices[0]->getInvoiceId());
        self::assertTrue($component->response()->isRedirect('/invoices/view/' . $invoices[0]->getId()));
    }

    private function entityManager(): EntityManagerInterface
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();

        return $entityManager;
    }

    /**
     * @return array{Client, Contact}
     */
    private function clientWithContact(): array
    {
        $client = ClientFactory::createOne(['company' => $this->company, 'currencyCode' => 'EUR', 'contacts' => []]);
        $contact = ContactFactory::createOne(['client' => $client, 'company' => $this->company, 'email' => 'client@example.org']);
        $client->addContact($contact);

        return [$client, $contact];
    }
}
