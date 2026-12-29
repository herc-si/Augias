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

namespace Augias\CoreBundle\Tests\Functional;

use Augias\ClientBundle\Repository\InterventionPhotoRepository;
use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\ClientBundle\Test\Factory\ContactFactory;
use Augias\CoreBundle\Action\ViewBilling;
use Augias\CoreBundle\Activity\DocumentActivityRecorder;
use Augias\CoreBundle\Company\CompanySelector;
use Augias\CoreBundle\Company\DocumentLanguage;
use Augias\CoreBundle\Company\PublicDocumentLocator;
use Augias\CoreBundle\Contracts\EmailVerificationGateInterface;
use Augias\CoreBundle\Entity\Company;
use Augias\CoreBundle\Entity\DocumentActivity;
use Augias\CoreBundle\Enum\DocumentActivityType;
use Augias\CoreBundle\Enum\RecordKind;
use Augias\CoreBundle\Listener\DocumentEmailActivityListener;
use Augias\CoreBundle\Pdf\Generator;
use Augias\CoreBundle\Repository\DocumentActivityRepository;
use Augias\CoreBundle\Templates\BillingTemplateResolver;
use Augias\CoreBundle\Test\Factory\CompanyFactory;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Augias\InvoiceBundle\Enum\InvoiceStatus;
use Augias\InvoiceBundle\Test\Factory\InvoiceFactory;
use Augias\QuoteBundle\Email\QuoteEmail;
use Augias\QuoteBundle\Entity\Quote;
use Augias\QuoteBundle\Enum\QuoteStatus;
use Augias\QuoteBundle\Mailer\QuoteMailer;
use Augias\QuoteBundle\Model\Graph;
use Augias\QuoteBundle\Test\Factory\QuoteFactory;
use Augias\UserBundle\Test\Factory\UserFactory;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Mailer\Event\FailedMessageEvent;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Uid\Ulid;
use Symfony\Component\Workflow\WorkflowInterface;
use Twig\Environment;
use function array_map;

#[CoversClass(DocumentActivityRecorder::class)]
#[CoversClass(DocumentEmailActivityListener::class)]
final class DocumentActivityTest extends KernelTestCase
{
    use EnsureApplicationInstalled;

    public function testSendingAQuoteRecordsWhenAndToWhom(): void
    {
        $quote = $this->createQuote(QuoteStatus::Pending);

        $mailer = self::getContainer()->get(QuoteMailer::class);
        self::assertInstanceOf(QuoteMailer::class, $mailer);
        $mailer->send($quote);

        $sent = $this->history($quote, DocumentActivityType::Sent);

        self::assertCount(1, $sent);
        self::assertSame(['client@example.org'], $sent[0]->getRecipients());
    }

    public function testPublishingIsAStepButNotASending(): void
    {
        $quote = $this->createQuote(QuoteStatus::Draft);

        $workflow = self::getContainer()->get('state_machine.quote');
        self::assertInstanceOf(WorkflowInterface::class, $workflow);
        $workflow->apply($quote, Graph::TRANSITION_PUBLISH);

        $steps = $this->history($quote, DocumentActivityType::Status);

        self::assertSame(['publish'], array_map(static fn (DocumentActivity $a): ?string => $a->getDetail(), $steps));
        self::assertSame([], $this->history($quote, DocumentActivityType::Sent));
    }

    public function testAFailedSendingIsRecordedWithItsReason(): void
    {
        $quote = $this->createQuote(QuoteStatus::Pending);
        $email = new QuoteEmail($quote);
        $email->to('client@example.org');

        $listener = self::getContainer()->get(DocumentEmailActivityListener::class);
        self::assertInstanceOf(DocumentEmailActivityListener::class, $listener);
        $listener->onFailed(new FailedMessageEvent($email, new TransportException('Connection refused')));

        $failed = $this->history($quote, DocumentActivityType::SendFailed);

        self::assertCount(1, $failed);
        self::assertSame('Connection refused', $failed[0]->getDetail());
        self::assertSame(['client@example.org'], $failed[0]->getRecipients());
    }

    /**
     * Opening the client's link is a reading; reloading it straight away is
     * the same reading, and the PDF is a download of its own.
     */
    public function testTheClientOpeningTheLinkIsRecordedOnce(): void
    {
        $quote = $this->createQuote(QuoteStatus::Pending);
        $action = $this->buildViewAction(loggedIn: false);
        $uuid = $quote->getUuid()->toString();

        $browser = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/129.0 Safari/537.36';
        $action->quoteAction(Request::create('/view/quote/' . $uuid, server: ['HTTP_USER_AGENT' => $browser]), $uuid);
        $action->quoteAction(Request::create('/view/quote/' . $uuid, server: ['HTTP_USER_AGENT' => $browser]), $uuid);

        $viewed = $this->history($quote, DocumentActivityType::Viewed);

        self::assertCount(1, $viewed);
        self::assertNull($viewed[0]->getUser());
        self::assertFalse($viewed[0]->isLikelyAutomated());
    }

    public function testTheCompanysOwnUsersAreNotTheClient(): void
    {
        $quote = $this->createQuote(QuoteStatus::Pending);
        $uuid = $quote->getUuid()->toString();

        $this->buildViewAction(loggedIn: true)->quoteAction(Request::create('/view/quote/' . $uuid), $uuid);

        self::assertSame([], $this->history($quote, DocumentActivityType::Viewed));
    }

    /**
     * Signed in to another company (or another account) in the same browser:
     * the link still opens the client's page, it does not look missing.
     */
    public function testTheLinkOpensFromASessionInAnotherCompany(): void
    {
        $quote = $this->createQuote(QuoteStatus::Pending);
        $uuid = $quote->getUuid()->toString();
        UserFactory::createOne(['companies' => [$this->company]]);

        $selector = self::getContainer()->get(CompanySelector::class);
        self::assertInstanceOf(CompanySelector::class, $selector);
        $other = CompanyFactory::createOne(['name' => 'Elsewhere']);
        $selector->switchCompany($other->getId());

        // A fresh unit of work, as in a real request: nothing of the quote's
        // company is loaded yet when the link is opened.
        self::getContainer()->get('doctrine')->getManager()->clear();

        // Like the hosted e-mail gate, which reads the company's users.
        $gate = $this->createStub(EmailVerificationGateInterface::class);
        $gate->method('isCompanyGated')->willReturnCallback(static function (Company $company): bool {
            foreach ($company->getUsers() as $user) {
                $user->isVerified();
            }

            return false;
        });

        $response = $this->buildViewAction(loggedIn: true, gate: $gate)->quoteAction(Request::create('/view/quote/' . $uuid), $uuid);

        self::assertIsArray($response);
        self::assertSame($quote->getId()->toString(), $response['quote']->getId()->toString());
    }

    public function testAnInvoiceLinkOpensFromASessionInAnotherCompany(): void
    {
        $client = ClientFactory::createOne(['company' => $this->company, 'currencyCode' => 'EUR']);
        $invoice = InvoiceFactory::createOne(['company' => $this->company, 'client' => $client, 'status' => InvoiceStatus::Pending, 'archived' => null]);
        $uuid = $invoice->getUuid()->toString();
        UserFactory::createOne(['companies' => [$this->company]]);

        $selector = self::getContainer()->get(CompanySelector::class);
        self::assertInstanceOf(CompanySelector::class, $selector);
        $selector->switchCompany(CompanyFactory::createOne(['name' => 'Elsewhere'])->getId());
        self::getContainer()->get('doctrine')->getManager()->clear();

        $response = $this->buildViewAction(loggedIn: true)->invoiceAction(Request::create('/view/invoice/' . $uuid), $uuid);

        self::assertIsArray($response);
        self::assertSame($invoice->getId()->toString(), $response['invoice']->getId()->toString());
    }

    /**
     * Someone taken off the company: the history still shows what they did,
     * without their name, instead of failing the page.
     */
    public function testTheHistoryOutlivesAUserTheCompanyNoLongerSees(): void
    {
        $quote = $this->createQuote(QuoteStatus::Pending);
        $stranger = UserFactory::createOne(['companies' => [CompanyFactory::createOne(['name' => 'Elsewhere'])]]);
        self::getContainer()->get(CompanySelector::class)->switchCompany($this->company->getId());

        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $em->getConnection()->insert(DocumentActivity::TABLE_NAME, [
            'id' => new Ulid(),
            'company_id' => $this->company->getId(),
            'kind' => RecordKind::Quote->value,
            'record_id' => $quote->getId(),
            'type' => DocumentActivityType::Status->value,
            'occurred_at' => new DateTimeImmutable(),
            'user_id' => $stranger->getId(),
        ], ['id' => UlidType::NAME, 'company_id' => UlidType::NAME, 'record_id' => UlidType::NAME, 'occurred_at' => Types::DATETIME_IMMUTABLE, 'user_id' => UlidType::NAME]);
        $em->clear();

        $steps = $this->history($quote, DocumentActivityType::Status);

        self::assertCount(1, $steps);
        self::assertNull($steps[0]->getUser());
    }

    public function testTheCompanysOwnUsersAreSentInsideTheApp(): void
    {
        $quote = $this->createQuote(QuoteStatus::Pending);
        $uuid = $quote->getUuid()->toString();

        $response = $this->buildViewAction(loggedIn: true)->quoteAction(Request::create('/view/quote/' . $uuid), $uuid);

        self::assertInstanceOf(RedirectResponse::class, $response);
    }

    private function createQuote(QuoteStatus $status): Quote
    {
        $client = ClientFactory::createOne(['company' => $this->company, 'currencyCode' => 'EUR']);
        $contact = ContactFactory::createOne(['client' => $client, 'company' => $this->company, 'email' => 'client@example.org']);

        return QuoteFactory::createOne([
            'company' => $this->company,
            'client' => $client,
            'status' => $status,
            'archived' => null,
            'users' => [$contact],
        ]);
    }

    /**
     * @return list<DocumentActivity>
     */
    private function history(Quote $quote, DocumentActivityType $type): array
    {
        $repository = self::getContainer()->get(DocumentActivityRepository::class);
        self::assertInstanceOf(DocumentActivityRepository::class, $repository);

        return array_values(array_filter(
            $repository->forDocument(RecordKind::Quote, $quote->getId()),
            static fn (DocumentActivity $a): bool => $a->getType() === $type,
        ));
    }

    private function buildViewAction(bool $loggedIn, ?EmailVerificationGateInterface $gate = null): ViewBilling
    {
        $container = self::getContainer();

        if (! $gate instanceof EmailVerificationGateInterface) {
            $gate = $this->createStub(EmailVerificationGateInterface::class);
            $gate->method('isCompanyGated')->willReturn(false);
        }

        $authChecker = $this->createStub(AuthorizationCheckerInterface::class);
        $authChecker->method('isGranted')->willReturn($loggedIn);

        $router = $this->createStub(RouterInterface::class);
        $router->method('generate')->willReturn('/quotes/view');

        return new ViewBilling(
            $authChecker,
            $router,
            $container->get(CompanySelector::class),
            $container->get(Generator::class),
            $container->get(Environment::class),
            $gate,
            $container->get(BillingTemplateResolver::class),
            $container->get(DocumentActivityRecorder::class),
            $container->get(PublicDocumentLocator::class),
            $container->get(DocumentLanguage::class),
            self::getContainer()->get(InterventionPhotoRepository::class),
        );
    }
}
