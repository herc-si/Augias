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

use Augias\ClientBundle\Entity\Client;
use Augias\ClientBundle\Entity\Contact;
use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\CoreBundle\Test\LiveComponentTest;
use Augias\InvoiceBundle\DTO\InvoiceFormDTO;
use Augias\InvoiceBundle\Email\InvoiceEmail;
use Augias\InvoiceBundle\Entity\CreditNote;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Entity\Line;
use Augias\InvoiceBundle\Enum\InvoiceStatus;
use Augias\InvoiceBundle\Listener\Workflow\NegativeInvoiceGuard;
use Augias\InvoiceBundle\Model\Graph;
use Augias\InvoiceBundle\Twig\Components\CreateInvoice;
use Augias\InvoiceBundle\Twig\Extension\InvoiceTemplateExtension;
use Augias\SettingsBundle\SystemConfig;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Workflow\WorkflowInterface;
use Symfony\UX\LiveComponent\Test\TestLiveComponent;
use Twig\Environment;
use function array_filter;

/**
 * What a tester could issue and should not have (25/12/2026).
 */
#[CoversClass(NegativeInvoiceGuard::class)]
final class IssuingRefusalsTest extends LiveComponentTest
{
    #[TestWith(['savePublish'])]
    #[TestWith(['saveSend'])]
    public function testANegativeInvoiceIsNotIssuedAndTheFormSaysWhy(string $action): void
    {
        $page = $this->page('-80');
        $page->call($action);

        self::assertNotInstanceOf(RedirectResponse::class, $page->response());
        self::assertCount(1, $page->render()->crawler()->filter('[data-issue-refusal]'));
        self::assertSame(0, self::getContainer()->get('doctrine')->getRepository(Invoice::class)->count([]));
    }

    public function testItMayStayADraftThatNothingIssues(): void
    {
        $page = $this->page('-80');
        $page->call('saveDraft');

        self::assertInstanceOf(RedirectResponse::class, $page->response());
        $invoice = self::getContainer()->get('doctrine')->getRepository(Invoice::class)->findOneBy([]);
        self::assertInstanceOf(Invoice::class, $invoice);

        $workflow = self::getContainer()->get('state_machine.invoice');
        self::assertInstanceOf(WorkflowInterface::class, $workflow);
        self::assertFalse($workflow->can($invoice, Graph::TRANSITION_ACCEPT));

        $browser = $this->client;
        $browser->loginUser($this->getUser());
        $browser->request('GET', '/invoices/action/send/' . $invoice->getId());

        self::assertSame(InvoiceStatus::Draft, $invoice->getStatus());
        self::assertSame([], array_filter(self::getMailerMessages(), static fn (object $mail): bool => $mail instanceof InvoiceEmail));
    }

    public function testTheDueDateCannotPrecedeTheInvoice(): void
    {
        $page = $this->page('100');
        $page->set('invoice.due', '2020-01-01');

        $this->expectException(UnprocessableEntityHttpException::class);
        $this->expectExceptionMessage('The due date cannot be before the invoice date.');
        $page->call('saveDraft');
    }

    public function testAPaidInvoiceIsNoLongerDue(): void
    {
        $extension = self::getContainer()->get(InvoiceTemplateExtension::class);
        $invoice = new Invoice()->setStatus(InvoiceStatus::Pending);
        self::assertSame('invoice.total_due', $extension->amountLabel($invoice));
        self::assertSame('invoice.total_paid', $extension->amountLabel($invoice->setStatus(InvoiceStatus::Paid)));
    }

    /**
     * A credit note follows the rules of an invoice, and its PDF had neither.
     */
    public function testACreditNotePrintsTheVatMention(): void
    {
        self::getContainer()->get(SystemConfig::class)->set(SystemConfig::VAT_EXEMPT_CONFIG_PATH, '1');

        $creditNote = new CreditNote();
        $creditNote->setCompany($this->company);
        $creditNote->setClient($this->buyer());
        $creditNote->setCreditNoteDate(CarbonImmutable::parse('2026-12-25'));

        self::assertStringContainsString('293 B', self::getContainer()->get(Environment::class)->render('@AugiasInvoice/CreditNote/pdf.html.twig', ['creditNote' => $creditNote]));
    }

    private function page(string $price): TestLiveComponent
    {
        $dto = new InvoiceFormDTO();
        $dto->client = $this->buyer();
        $dto->invoiceDate = CarbonImmutable::parse('2026-12-25');
        $dto->lines->add(new Line()->setDescription('Pose')->setQty(1));

        $page = $this->createLiveComponent(name: CreateInvoice::class, data: ['dto' => $dto])->actingAs($this->getUser());
        $page->render();
        $page->set('invoice.lines.0.price', $price);

        return $page;
    }

    private function buyer(): Client
    {
        $client = ClientFactory::createOne(['company' => $this->company, 'currencyCode' => 'EUR', 'contacts' => []]);
        $contact = new Contact()->setFirstName('Paul')->setEmail('paul@example.com');
        $contact->setCompany($this->company);
        $client->addContact($contact);
        $manager = self::getContainer()->get('doctrine')->getManager();
        $manager->persist($contact);
        $manager->flush();

        return $client;
    }
}
