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

namespace Augias\InvoiceBundle\Tests\Listener\Mailer;

use Augias\CoreBundle\Company\DocumentLanguage;
use Augias\CoreBundle\Contracts\PaidSubscriptionGateInterface;
use Augias\CoreBundle\Entity\Company;
use Augias\CoreBundle\Pdf\Generator;
use Augias\CoreBundle\Templates\BillingTemplateRegistry;
use Augias\CoreBundle\Templates\BillingTemplateResolver;
use Augias\InvoiceBundle\Email\InvoiceEmail;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Listener\Mailer\InvoicePdfListener;
use Augias\SettingsBundle\Repository\SettingsRepository;
use Augias\SettingsBundle\SystemConfig;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery as M;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\PlatformBundle\Feature\FeatureGate;
use SolidWorx\Toggler\ToggleInterface;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Event\MessageEvent;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Part\DataPart;
use Symfony\Component\Translation\LocaleSwitcher;
use Twig\Environment;

final class InvoicePdfListenerTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    public function testListener(): void
    {
        $invoice = new Invoice();
        $invoice->setCompany(new Company());

        $mailer = M::mock(MailerInterface::class);
        $mailer->shouldReceive('send');

        $twig = M::mock(Environment::class);
        $twig->shouldReceive('render')
            ->once()
            ->with('@AugiasInvoice/Pdf/invoice.html.twig', ['invoice' => $invoice])
            ->andReturn('<p>Invoice #1</p>');

        $pdf = M::mock(Generator::class);
        $pdf->shouldReceive('canPrintPdf')
            ->andReturnTrue();

        $pdf->shouldReceive('generate')
            ->with('<p>Invoice #1</p>')
            ->andReturn('PDF: Invoice #1');

        $listener = new InvoicePdfListener($pdf, $twig, $this->createTemplateResolver(), new DocumentLanguage(new LocaleSwitcher('en', []), new SystemConfig(null, $this->createStub(SettingsRepository::class)), 'en'));

        $message = new InvoiceEmail($invoice);
        $listener(new MessageEvent($message, Envelope::create($message), 'smtp'));

        self::assertEquals(
            [new DataPart('PDF: Invoice #1', sprintf('invoice_%s.pdf', $invoice->getId()), 'application/pdf')],
            $message->getAttachments()
        );
    }

    public function testEvents(): void
    {
        self::assertSame([MessageEvent::class], \array_keys(InvoicePdfListener::getSubscribedEvents()));
    }

    /**
     * A resolver with the SaaS toggle off, which always resolves the built-in
     * default template.
     */
    private function createTemplateResolver(): BillingTemplateResolver
    {
        $toggle = M::mock(ToggleInterface::class);
        $toggle->allows('isActive')->with('saas_enabled')->andReturnFalse();

        return new BillingTemplateResolver(
            new BillingTemplateRegistry([]),
            M::mock(SystemConfig::class, ['get' => null]),
            M::mock(FeatureGate::class),
            M::mock(PaidSubscriptionGateInterface::class),
            $toggle,
        );
    }
}
