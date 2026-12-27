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

namespace Augias\InvoiceBundle\Tests\Functional\Api;

use Augias\ApiBundle\Test\ApiTestCase;
use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\ClientBundle\Test\Factory\ContactFactory;
use Augias\CoreBundle\Company\CompanySelector;
use Augias\CoreBundle\Entity\Discount;
use Augias\CoreBundle\Test\Factory\CompanyFactory;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Entity\Line;
use Augias\InvoiceBundle\Enum\InvoiceStatus;
use Augias\InvoiceBundle\Test\Factory\InvoiceFactory;
use Augias\UserBundle\Entity\ApiTokenHistory;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Uid\Ulid;
use Symfony\Component\Uid\Uuid;
use function array_map;

#[Group('functional')]
final class InvoiceTest extends ApiTestCase
{
    protected function getResourceClass(): string
    {
        return Invoice::class;
    }

    public function testGetCollection(): void
    {
        $client = ClientFactory::createOne();
        $contacts = ContactFactory::createMany(1, ['client' => $client]);
        InvoiceFactory::createMany(3, static fn (): array => [
            'client' => $client,
            'users' => $contacts,
            'discount' => new Discount()
                ->setType(Discount::TYPE_PERCENTAGE)->setValue(0),
            'lines' => [new Line()->setDescription('Test Item')->setQty(1)->setPrice(10000)],
        ]);

        $data = $this->requestGetCollection('/api/invoices');

        self::assertArraySubset([
            '@context' => $this->getContextForResource(Invoice::class),
            '@id' => '/api/invoices',
            '@type' => 'Collection',
        ], $data);
    }

    /**
     * A field on its own: everything left unsaid stays as it was. Changing the
     * subject took every line off the invoice (trial of 27/12/2026).
     */
    #[TestWith([InvoiceStatus::Draft])]
    #[TestWith([InvoiceStatus::Pending])]
    public function testChangingOneFieldKeepsTheLines(InvoiceStatus $status): void
    {
        $client = ClientFactory::createOne(['currencyCode' => 'EUR']);
        $invoice = InvoiceFactory::createOne([
            'client' => $client,
            'users' => ContactFactory::createMany(1, ['client' => $client]),
            'status' => $status,
            'invoiceId' => 'FACT-PATCH',
            'discount' => new Discount(),
            'lines' => [new Line()->setDescription('Pose')->setQty(3)->setPrice(10010)->updateTotal()],
        ]);

        $response = self::$client->request('PATCH', '/api/invoices/' . $invoice->getId(), [
            'json' => ['subject' => 'Chantier Durand'],
            'headers' => ['content-type' => 'application/merge-patch+json', 'accept' => 'application/ld+json'],
        ]);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['Chantier Durand', 1], $this->subjectAndLines());
    }

    /**
     * A refusal leaves everything as it was. The history of the token, written
     * after the answer, used to save what the refused request had begun: the
     * change answered 422 was kept, and a deletion answered 409 took the
     * lines of the issued invoice away (trial of 27/12/2026).
     */
    public function testARefusedRequestChangesNothing(): void
    {
        $client = ClientFactory::createOne(['currencyCode' => 'EUR']);
        $invoice = InvoiceFactory::createOne([
            'client' => $client,
            'users' => ContactFactory::createMany(1, ['client' => $client]),
            'status' => InvoiceStatus::Pending,
            'invoiceId' => 'FACT-KEPT',
            'subject' => 'Chantier Durand',
            'discount' => new Discount(),
            'lines' => [new Line()->setDescription('Pose')->setQty(3)->setPrice(10010)->updateTotal()],
        ]);
        $iri = '/api/invoices/' . $invoice->getId();

        $response = self::$client->request('PATCH', $iri, [
            'json' => ['subject' => 'Refused', 'lines' => []],
            'headers' => ['content-type' => 'application/merge-patch+json', 'accept' => 'application/ld+json'],
        ]);
        self::assertSame(422, $response->getStatusCode());
        self::assertSame(['Chantier Durand', 1], $this->subjectAndLines());

        $response = self::$client->request('DELETE', $iri, ['headers' => ['accept' => 'application/ld+json']]);
        self::assertSame(409, $response->getStatusCode());
        self::assertSame(['Chantier Durand', 1], $this->subjectAndLines());

        $response = self::$client->request('DELETE', '/api/clients/' . $client->getId(), ['headers' => ['accept' => 'application/ld+json']]);
        self::assertSame(409, $response->getStatusCode());
        self::assertSame(['Chantier Durand', 1], $this->subjectAndLines());
        self::assertSame(1, (int) self::getContainer()->get('doctrine.dbal.default_connection')->fetchOne('SELECT COUNT(*) FROM contacts'));

        // And the history still says how each request was answered.
        $statuses = array_map(
            static fn (ApiTokenHistory $line): ?int => $line->getStatusCode(),
            self::getContainer()->get('doctrine')->getRepository(ApiTokenHistory::class)->findBy([], ['id' => 'ASC']),
        );
        self::assertSame([422, 409, 409], $statuses);
    }

    /**
     * @return array{string, int}
     */
    private function subjectAndLines(): array
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');

        return [(string) $connection->fetchOne('SELECT subject FROM invoices'), (int) $connection->fetchOne('SELECT COUNT(*) FROM invoice_lines')];
    }

    /**
     * What the caller got wrong is answered as such, not as a failure of the
     * server (trial of 27/12/2026).
     */
    #[TestWith(['{"client": "/api/clients/01MAVTEJKDK5HKC4KQV9YSNHP3", "lines": []}'])]
    #[TestWith(['{"client": "/api/nowhere/1", "lines": []}'])]
    #[TestWith(['{"client": '])]
    public function testARequestThatCannotBeReadIsABadRequest(string $body): void
    {
        self::$client->request('POST', '/api/invoices', [
            'body' => $body,
            'headers' => ['content-type' => 'application/ld+json', 'accept' => 'application/ld+json'],
        ]);

        self::assertResponseStatusCodeSame(400);
    }

    public function testGetInvoicesForClient(): void
    {
        $client = ClientFactory::createOne();
        $contacts = ContactFactory::createMany(1, ['client' => $client]);
        InvoiceFactory::createMany(2, static fn (): array => [
            'client' => $client,
            'users' => $contacts,
            'discount' => new Discount()
                ->setType(Discount::TYPE_PERCENTAGE)->setValue(0),
            'lines' => [new Line()->setDescription('Test Item')->setQty(1)->setPrice(10000)],
        ]);

        $data = $this->requestGetCollection($this->getIriFromResource($client) . '/invoices');

        self::assertArraySubset([
            '@context' => $this->getContextForResource(Invoice::class),
            '@type' => 'Collection',
        ], $data);
    }

    public function testCannotAccessInvoiceFromDifferentCompany(): void
    {
        $otherCompany = CompanyFactory::new()->create();
        self::getContainer()->get(CompanySelector::class)->switchCompany($otherCompany->getId());
        $foreignClient = ClientFactory::createOne(['company' => $otherCompany]);
        $foreignInvoice = InvoiceFactory::createOne(['client' => $foreignClient]);
        self::getContainer()->get(CompanySelector::class)->switchCompany($this->company->getId());

        $response = self::$client->request('GET', $this->getIriFromResource($foreignInvoice), [
            'headers' => ['accept' => 'application/ld+json'],
        ]);
        self::assertResponseStatusCodeSame(404);
    }

    public function testCreate(): void
    {
        $client = ClientFactory::createOne();

        $contacts = array_map(
            $this->getIriFromResource(...),
            ContactFactory::createMany($this->faker->numberBetween(1, 5), ['client' => $client])
        );

        $data = [
            'users' => $contacts,
            'client' => $this->getIriFromResource($client),
            'discount' => [
                'type' => 'percentage',
                'value' => 10,
            ],
            'lines' => [
                [
                    'price' => 100,
                    'qty' => 1,
                    'description' => 'Foo Item',
                ],
            ],
        ];

        $result = $this->requestPost('/api/invoices', $data);

        self::assertTrue(Ulid::isValid($result['id'], Ulid::FORMAT_BASE_32));
        self::assertTrue(Uuid::isValid($result['uuid']));
        self::assertTrue(Ulid::isValid($result['lines'][0]['id'], Ulid::FORMAT_BASE_32));

        self::assertJsonContains([
            '@context' => $this->getContextForResource($this->getResourceClass()),
            '@type' => 'Invoice',
            'client' => $this->getIriFromResource($client),
            'balance' => 90,
            'due' => null,
            'invoiceDate' => Carbon::now()->format('Y-m-d\T00:00:00+02:00'),
            'deliveryDate' => null,
            'paidDate' => null,
            'lines' => [
                [
                    'description' => 'Foo Item',
                    'price' => 100,
                    'qty' => 1,
                    'total' => 100,
                    'disbursement' => false,
                    'supplyType' => 'services',
                    'note' => false,
                    'position' => 0,
                    'unit' => 'unit',
                    'taxes' => [],
                ],
            ],
            'users' => $contacts,
            'status' => 'draft',
            'total' => 90,
            'baseTotal' => 100,
            'tax' => 0,
            'discount' => [
                'type' => 'percentage',
                'value' => 10,
            ],
            'terms' => null,
            'notes' => null,
        ]);
    }

    public function testDelete(): void
    {
        $client = ClientFactory::createOne();
        $invoice = InvoiceFactory::createOne(['client' => $client, 'status' => InvoiceStatus::Draft]);

        $this->requestDelete($this->getIriFromResource($invoice));
    }

    /**
     * An issued invoice is kept, whoever asks: the API gets a conflict and a
     * reason, not a 500, and the invoice is still there.
     */
    public function testDeletingAnIssuedInvoiceIsRefused(): void
    {
        $client = ClientFactory::createOne();
        $invoice = InvoiceFactory::createOne(['client' => $client, 'status' => InvoiceStatus::Pending]);

        self::$client->request('DELETE', $this->getIriFromResource($invoice), ['headers' => ['accept' => 'application/ld+json']]);

        self::assertResponseStatusCodeSame(409);
        self::assertStringContainsString('must be kept', self::$client->getResponse()?->getContent(false) ?? '');

        self::getContainer()->get('doctrine')->getManager()->clear();
        self::assertNotNull(self::getContainer()->get('doctrine')->getRepository(Invoice::class)->find($invoice->getId()));
    }

    public function testGet(): void
    {
        $client = ClientFactory::createOne();
        $contacts = ContactFactory::createMany($this->faker->numberBetween(1, 5), ['client' => $client]);

        /** @var Invoice $invoice */
        $invoice = InvoiceFactory::createOne([
            'client' => $client,
            'users' => $contacts,
            'due' => CarbonImmutable::parse('2005-01-20'),
            // The DATE_IMMUTABLE column truncates the time when persisting. Without
            // Foundry's proxy auto-refresh (unavailable on Symfony 8), the in-memory
            // entity keeps whatever time it was created with, so use an explicit
            // midnight value to stay consistent with the database round-trip.
            'invoiceDate' => CarbonImmutable::today(),
            'paidDate' => null,
            'discount' => new Discount()
                ->setType(Discount::TYPE_PERCENTAGE)
                ->setValue(0),
            'lines' => [
                new Line()
                    ->setDescription('Test Item')
                    ->setQty(1)
                    ->setPrice(10000),
            ],
        ]);

        $data = $this->requestGet($this->getIriFromResource($invoice));

        self::assertEqualsCanonicalizing([
            '@context' => '/api/contexts/Invoice',
            '@id' => $this->getIriFromResource($invoice),
            '@type' => 'Invoice',
            'id' => $invoice->getId()
                ->toString(),
            'invoiceId' => '',
            'uuid' => $invoice->getUuid()
                ->toString(),
            'client' => '/api/clients/' . $invoice->getClient()->getId(),
            'balance' => 100,
            'due' => '2005-01-20T00:00:00+02:00',
            'invoiceDate' => Carbon::now()->format('Y-m-d\T00:00:00+02:00'),
            'deliveryDate' => null,
            'paidDate' => null,
            'payments' => [],
            'quote' => null,
            'lines' => [
                [
                    '@id' => $this->getIriFromResource($invoice->getLines()->first()),
                    '@type' => 'InvoiceLine',
                    'id' => $invoice->getLines()
                        ->first()
                        ->getId()
                        ->toString(),
                    'description' => 'Test Item',
                    'price' => 100,
                    'qty' => 1,
                    'total' => 100,
                    'disbursement' => false,
                    'supplyType' => 'services',
                    'note' => false,
                    'position' => 0,
                    'unit' => 'unit',
                    'taxes' => [],
                ],
            ],
            'users' => array_map($this->getIriFromResource(...), $contacts),
            'status' => $invoice->getStatus()?->value,
            'total' => 100,
            'baseTotal' => 100,
            'tax' => 0,
            'discount' => [
                'type' => $invoice->getDiscount()
                    ->getType(),
                'value' => 0,
            ],
            'subject' => $invoice->getSubject(),
            'terms' => $invoice->getTerms(),
            'notes' => $invoice->getNotes(),
            'withholdingAmount' => 0,
            'disbursementTotal' => 0,
            'payableAmount' => 100,
            'invoiceTaxes' => [],
            'customFields' => [],
        ], $data);
    }

    public function testEdit(): void
    {
        $client = ClientFactory::createOne();
        $contacts = ContactFactory::createMany($this->faker->numberBetween(1, 5), ['client' => $client]);

        /** @var Invoice $invoice */
        $invoice = InvoiceFactory::createOne([
            'client' => $client,
            'due' => CarbonImmutable::parse('2005-01-20'),
            'paidDate' => null,
            'users' => $contacts,
            'lines' => [
                new Line()
                    ->setDescription('Test Item')
                    ->setQty(1)
                    ->setPrice(10000),
                new Line()
                    ->setDescription('Test Item Too')
                    ->setQty(1)
                    ->setPrice(10000),
            ],
        ]);

        $data = $this->requestPatch(
            $this->getIriFromResource($invoice),
            [
                'discount' => [
                    'type' => 'percentage',
                    'value' => 10,
                ],
                'lines' => [
                    [
                        'price' => 10000,
                        'qty' => 1,
                        'description' => 'Foo Item',
                    ],
                ],
            ]
        );

        self::assertEqualsCanonicalizing([
            '@context' => '/api/contexts/Invoice',
            '@id' => $this->getIriFromResource($invoice),
            '@type' => 'Invoice',
            'id' => $invoice->getId()
                ->toString(),
            'invoiceId' => '',
            'uuid' => $invoice->getUuid()
                ->toString(),
            'client' => $this->getIriFromResource($invoice->getClient()),
            'balance' => 9000,
            'due' => '2005-01-20T00:00:00+02:00',
            'invoiceDate' => Carbon::now()->format('Y-m-d\T00:00:00+02:00'),
            'deliveryDate' => null,
            'paidDate' => null,
            'payments' => [],
            'quote' => null,
            'lines' => [
                [
                    '@id' => $this->getIriFromResource($invoice->getLines()->first()),
                    '@type' => 'InvoiceLine',
                    'id' => $invoice->getLines()
                        ->first()
                        ->getId()
                        ->toString(),
                    'description' => 'Foo Item',
                    'price' => 10000,
                    'qty' => 1,
                    'total' => 10000,
                    'disbursement' => false,
                    'supplyType' => 'services',
                    'note' => false,
                    'position' => 0,
                    'unit' => 'unit',
                    'taxes' => [],
                ],
            ],
            'users' => array_map($this->getIriFromResource(...), $contacts),
            'status' => $invoice->getStatus()?->value,
            'total' => 9000,
            'baseTotal' => 10000,
            'tax' => 0,
            'discount' => [
                'type' => $invoice->getDiscount()
                    ->getType(),
                'value' => 10,
            ],
            'subject' => $invoice->getSubject(),
            'terms' => $invoice->getTerms(),
            'notes' => $invoice->getNotes(),
            'withholdingAmount' => 0,
            'disbursementTotal' => 0,
            'payableAmount' => 9000,
            'invoiceTaxes' => [],
            'customFields' => [],
        ], $data);
    }
}
