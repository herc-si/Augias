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

namespace Augias\InvoiceBundle\Tests\Functional;

use Augias\ClientBundle\Entity\Address;
use Augias\ClientBundle\Entity\Client;
use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\CoreBundle\Billing\DefaultLineTax;
use Augias\CoreBundle\Test\LiveComponentTest;
use Augias\InvoiceBundle\DTO\InvoiceFormDTO;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Entity\Line;
use Augias\InvoiceBundle\Twig\Components\CreateInvoice;
use Augias\QuoteBundle\DTO\QuoteFormDTO;
use Augias\QuoteBundle\Twig\Components\CreateQuote;
use Augias\SettingsBundle\SystemConfig;
use Augias\TaxBundle\Entity\Tax;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\UX\LiveComponent\Test\TestLiveComponent;

/**
 * A company that charges VAT issued a final invoice without any, and nothing
 * said so (recette, 22/12/2026).
 */
#[CoversClass(DefaultLineTax::class)]
final class DefaultLineTaxTest extends LiveComponentTest
{
    private Tax $normal;

    private Tax $reduced;

    protected function setUp(): void
    {
        parent::setUp();

        $this->reduced = $this->tax('TVA 10 %', 10.0);
        $this->normal = $this->tax('TVA 20 %', 20.0);
    }

    #[TestWith([CreateInvoice::class, 'invoice'])]
    #[TestWith([CreateQuote::class, 'quote'])]
    public function testAnAddedLineOpensWithTheNormalRate(string $component, string $form): void
    {
        $page = $this->page($component, $form, $this->client());
        $page->call('addCollectionItem', ['name' => $form . '[lines]']);

        self::assertSame((string) $this->normal->getId(), $this->rates($page)[0]);
    }

    public function testTheNoteCarriesNoTax(): void
    {
        $page = $this->page(CreateInvoice::class, 'invoice', $this->client());
        $page->call('addNote');

        self::assertSame([(string) $this->normal->getId(), null], $this->rates($page));
    }

    public function testABusinessAbroadGetsNoRate(): void
    {
        $page = $this->page(CreateInvoice::class, 'invoice', $this->client('DE'));
        $page->call('addCollectionItem', ['name' => 'invoice[lines]']);

        self::assertSame([null, null], $this->rates($page));
    }

    public function testACompanyOutsideVatGetsNoRate(): void
    {
        self::getContainer()->get(SystemConfig::class)->set(SystemConfig::VAT_EXEMPT_CONFIG_PATH, '1');

        self::assertNull(self::getContainer()->get(DefaultLineTax::class)->forClient($this->client()));
    }

    /**
     * The rate the line opened with is only a suggestion: the snapshot taken
     * on saving must be the chosen one's.
     */
    public function testAnotherRateMayBeChosen(): void
    {
        $dto = new InvoiceFormDTO();
        $dto->client = $this->client();
        $dto->invoiceDate = CarbonImmutable::parse('2026-12-22');
        $dto->lines->add(self::getContainer()->get(DefaultLineTax::class)->open(new Line(), $dto->client));

        $page = $this->createLiveComponent(name: CreateInvoice::class, data: ['dto' => $dto])->actingAs($this->getUser());
        self::assertSame([(string) $this->normal->getId()], $this->rates($page));

        $page->set('invoice.lines.0.description', 'Pose');
        $page->set('invoice.lines.0.price', '100');
        $page->set('invoice.lines.0.taxes.0.tax', (string) $this->reduced->getId());
        $page->call('saveDraft');

        self::assertInstanceOf(RedirectResponse::class, $page->response());
        $invoice = self::getContainer()->get('doctrine')->getRepository(Invoice::class)->findOneBy([]);
        self::assertInstanceOf(Invoice::class, $invoice);
        self::assertSame('1000', (string) $invoice->getTax());
        self::assertSame('2027-01-21', $invoice->getDue()?->format('Y-m-d'));
    }

    public function testIssuingWarnsAboutALineWithoutVat(): void
    {
        $dto = new InvoiceFormDTO();
        $dto->client = $this->client();
        $dto->lines->add(new Line()->setDescription('Pose')->setPrice(10000)->setQty(1));

        $page = $this->createLiveComponent(name: CreateInvoice::class, data: ['dto' => $dto])->actingAs($this->getUser());

        self::assertGreaterThan(0, $page->render()->crawler()->filter('[data-untaxed-lines="1"]')->count());

        $page->call('addCollectionItem', ['name' => 'invoice[lines][0][taxes]']);
        $page->set('invoice.lines.0.taxes.0.tax', (string) $this->normal->getId());

        self::assertCount(0, $page->render()->crawler()->filter('[data-untaxed-lines]'));
    }

    public function testTheDueDateFollowsTheInvoiceDateUntilItIsChanged(): void
    {
        $dto = new InvoiceFormDTO();
        $dto->client = $this->client();
        $dto->invoiceDate = CarbonImmutable::parse('2026-12-22');

        $page = $this->createLiveComponent(name: CreateInvoice::class, data: ['dto' => $dto])->actingAs($this->getUser());
        self::assertSame('2027-01-21', $page->component()->formValues['due']);

        $page->set('invoice.invoiceDate', '2026-12-01');
        self::assertSame('2026-12-31', $page->component()->formValues['due']);

        $page->set('invoice.due', '2026-12-15');
        $page->set('invoice.invoiceDate', '2026-12-05');
        self::assertSame('2026-12-15', $page->component()->formValues['due']);
    }

    private function page(string $component, string $form, Client $client): TestLiveComponent
    {
        $dto = 'invoice' === $form ? new InvoiceFormDTO() : new QuoteFormDTO();
        $dto->client = $client;

        return $this->createLiveComponent(name: $component, data: ['dto' => $dto])->actingAs($this->getUser());
    }

    /**
     * @return list<string|null>
     */
    private function rates(TestLiveComponent $page): array
    {
        return array_values(array_map(
            static fn (array $line): ?string => $line['taxes'][0]['tax'] ?? null,
            $page->component()->formValues['lines'],
        ));
    }

    private function client(?string $country = null): Client
    {
        $client = ClientFactory::createOne(['company' => $this->company, 'currencyCode' => 'EUR', 'contacts' => [], 'isCompany' => true]);

        if (null !== $country) {
            $client->addAddress(new Address()->setStreet1('Hauptstr. 1')->setCity('Berlin')->setCountry($country));
        }

        return $client;
    }

    private function tax(string $name, float $rate): Tax
    {
        $tax = new Tax()->setName($name)->setRate($rate)->setType(Tax::TYPE_EXCLUSIVE);
        $tax->setCompany($this->company);

        $entityManager = self::getContainer()->get('doctrine')->getManager();
        $entityManager->persist($tax);
        $entityManager->flush();

        return $tax;
    }
}
