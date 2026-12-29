<?php

declare(strict_types=1);

/*
 * This file is part of Augias project.
 *
 * (c) Pierre du Plessis <open-source@solidworx.co>
 * (c) HERC SI <opensource@herc-si.fr>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Augias\SaasBundle\Payment\Stripe;

use Augias\ClientBundle\Entity\Address;
use Augias\ClientBundle\Entity\Client;
use Augias\ClientBundle\Entity\Contact;
use Augias\CoreBundle\Billing\TotalCalculator;
use Augias\CoreBundle\Company\CompanySelector;
use Augias\CoreBundle\Entity\Company;
use Augias\CoreBundle\Generator\BillingIdGenerator;
use Augias\CoreBundle\Generator\NumberingLock;
use Augias\InvoiceBundle\Email\InvoiceEmail;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Entity\Line;
use Augias\InvoiceBundle\Manager\ElectronicInvoiceDelivery;
use Augias\InvoiceBundle\Manager\InvoiceManager;
use Augias\InvoiceBundle\Model\Graph;
use Augias\PaymentBundle\Entity\Payment;
use Augias\PaymentBundle\Entity\PaymentMethod;
use Augias\PaymentBundle\Enum\PaymentStatus;
use Augias\PaymentBundle\Event\PaymentCompleteEvent;
use Augias\PaymentBundle\Event\PaymentEvents;
use Augias\SettingsBundle\SystemConfig;
use Augias\TaxBundle\Entity\TaxIdentifier;
use Augias\TaxBundle\Form\Type\TaxIdentifierType;
use Augias\TaxBundle\Repository\TaxIdentifierRepository;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use SolidWorx\Platform\SaasBundle\Entity\Plan;
use SolidWorx\Platform\SaasBundle\Entity\Subscription;
use SolidWorx\Platform\SaasBundle\Repository\PlanRepositoryInterface;
use SolidWorx\Platform\SaasBundle\Repository\SubscriptionRepositoryInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Uid\Ulid;
use Symfony\Component\Workflow\WorkflowInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use function array_filter;
use function array_values;
use function in_array;
use function is_array;
use function is_int;
use function is_string;
use function min;
use function strcasecmp;
use function strtoupper;

/**
 * Issues HERC SI's invoice for a subscription payment Stripe collected.
 *
 * HERC SI sells the subscription: the invoice is Augias's own, in HERC SI's
 * company on the hosted instance (AUGIAS_SAAS_BILLING_COMPANY), numbered in
 * its sequence, marked paid, emailed to the subscriber, and sent as an
 * electronic invoice when the subscriber has a SIREN. Stripe's invoice is
 * only its record of the charge and is never sent.
 *
 * Stripe may deliver `invoice.paid` more than once: the Stripe invoice id is
 * kept as the payment's reference, and a payment already recorded under it
 * means the invoice exists.
 *
 * A payment Stripe gives back gets its credit note (SubscriptionRefundCreditor).
 *
 * The subscriber is found among HERC SI's clients by SIREN, then by email,
 * so that one already invoiced for something else stays one client. Each
 * invoice brings that client up to date with what the subscriber declares
 * now (name, SIREN, SIRET, VAT number, billing address, email): a SIREN added
 * after the first payment turns the client into a company, and the next
 * invoice goes out electronically.
 *
 * @see \Augias\SaasBundle\Tests\Payment\Stripe\SubscriptionInvoiceIssuerTest
 */
final readonly class SubscriptionInvoiceIssuer
{
    public const string PAYMENT_GATEWAY = 'stripe';

    public function __construct(
        private StripeApi $api,
        private SubscriptionRepositoryInterface $subscriptions,
        private PlanRepositoryInterface $plans,
        private CompanySelector $companySelector,
        private EntityManagerInterface $entityManager,
        private TaxIdentifierRepository $taxIdentifiers,
        private SystemConfig $systemConfig,
        private InvoiceManager $invoiceManager,
        private BillingIdGenerator $billingIdGenerator,
        private NumberingLock $numberingLock,
        private TotalCalculator $totalCalculator,
        #[Autowire(service: 'state_machine.invoice')]
        private WorkflowInterface $invoiceStateMachine,
        private EventDispatcherInterface $eventDispatcher,
        private MailerInterface $mailer,
        private ElectronicInvoiceDelivery $electronicInvoiceDelivery,
        private TranslatorInterface $translator,
        private LoggerInterface $logger,
        private SubscriberPurchaseRecorder $subscriberPurchases,
        private SubscriptionRefundCreditor $refunds,
        #[Autowire(env: 'AUGIAS_SAAS_BILLING_COMPANY')]
        private string $billingCompany,
        private ClockInterface $clock,
    ) {
    }

    public function issue(string $stripeInvoiceId): ?Invoice
    {
        $remote = [];
        $invoice = $this->issueInvoice($stripeInvoiceId, $remote);

        // Refunded before Stripe reported it paid — a second subscription
        // cancelled at once (StripeSubscriptionSync): its refund found no
        // invoice to credit then.
        if ($invoice instanceof Invoice && is_array($remote['charge'] ?? null)) {
            $this->refunds->credit($remote['charge']);
        }

        return $invoice;
    }

    /**
     * @param array<string, mixed> $remote set to Stripe's invoice, its charge expanded
     */
    private function issueInvoice(string $stripeInvoiceId, array &$remote): ?Invoice
    {
        if ($this->billingCompany === '') {
            $this->logger->warning('AUGIAS_SAAS_BILLING_COMPANY is not set: no invoice issued for a Stripe payment.', ['stripe_invoice' => $stripeInvoiceId]);

            return null;
        }

        $remote = $this->api->get('invoices/' . $stripeInvoiceId, ['expand' => ['charge.refunds']]);
        $amount = $remote['amount_paid'] ?? 0;

        // A trial's first invoice, or one a credit covered: nothing was paid.
        if (! is_int($amount) || $amount <= 0 || ($remote['status'] ?? null) !== 'paid') {
            return null;
        }

        $subscription = $this->findSubscription($remote);

        if (! $subscription instanceof Subscription) {
            $this->logger->warning('Stripe payment for a subscription unknown here: no invoice issued.', ['stripe_invoice' => $stripeInvoiceId]);

            return null;
        }

        $subscriber = $subscription->getSubscriber();
        if (! $subscriber instanceof Company) {
            return null;
        }

        // Read while no company is selected: the subscriber's identifiers
        // are out of reach once HERC SI's company filters the queries.
        $this->companySelector->reset();
        $identifiers = $this->subscriberIdentifiers($subscriber);

        $this->companySelector->switchCompany(Ulid::fromString($this->billingCompany));

        try {
            $existing = $this->entityManager->getRepository(Payment::class)->findOneBy(['reference' => $stripeInvoiceId]);
            if ($existing instanceof Payment) {
                return $existing->getInvoice();
            }

            $client = $this->client($subscriber, $remote, $identifiers);
            $paidAt = $this->paidAt($remote);

            $invoice = new Invoice();
            $invoice->setClient($client);
            $invoice->setInvoiceDate($paidAt);
            $invoice->setDue($paidAt);
            $invoice->addLine(new Line()
                ->setDescription($this->description($remote, $subscription))
                ->setQty(1)
                ->setPrice($amount));
            foreach ($this->recipients($client, $remote) as $contact) {
                $invoice->addUser($contact);
            }
            $this->numberingLock->hold($invoice);
            $invoice->setInvoiceId($this->billingIdGenerator->generate($invoice, ['field' => 'invoiceId']));
            $this->totalCalculator->calculateTotals($invoice);

            $this->invoiceManager->create($invoice);
            $this->invoiceStateMachine->apply($invoice, Graph::TRANSITION_ACCEPT);

            $this->recordPayment($invoice, $client, $amount, strtoupper((string) ($remote['currency'] ?? 'eur')), $stripeInvoiceId, $paidAt);

            // The same payment on the subscriber's side: their purchase from
            // HERC SI, paid by card. Comes back to HERC SI's company after.
            $this->subscriberPurchases->record($invoice, $subscriber, $paidAt, $stripeInvoiceId);

            $this->deliver($invoice);

            return $invoice;
        } finally {
            $this->companySelector->reset();
        }
    }

    /**
     * @param array<string, mixed> $remote
     */
    private function findSubscription(array $remote): ?Subscription
    {
        $details = $remote['subscription_details'] ?? null;
        $reference = is_array($details) && is_array($details['metadata'] ?? null) ? ($details['metadata'][StripeIntegration::METADATA_KEY] ?? null) : null;

        if (is_string($reference)) {
            try {
                $subscription = $this->subscriptions->findOneBy(['id' => Ulid::fromBase58($reference)]);
                if ($subscription instanceof Subscription) {
                    return $subscription;
                }
            } catch (InvalidArgumentException) {
                // Not one of ours: fall back on the Stripe subscription id.
            }
        }

        $subscription = is_string($remote['subscription'] ?? null) ? $this->subscriptions->findOneBy(['subscriptionId' => $remote['subscription']]) : null;

        return $subscription instanceof Subscription ? $subscription : null;
    }

    /**
     * @return array<string, string> the subscriber's SIREN, SIRET, VAT number and e-invoicing address, by label
     */
    private function subscriberIdentifiers(Company $subscriber): array
    {
        $identifiers = [];
        foreach ($this->taxIdentifiers->findCompanyIdentifiers($subscriber->getId()) as $identifier) {
            $label = (string) $identifier->getLabel();
            if (in_array($label, [...TaxIdentifierType::PROMINENT_LABELS, TaxIdentifierType::ELECTRONIC_ADDRESS], true) && ! isset($identifiers[$label]) && (string) $identifier->getValue() !== '') {
                $identifiers[$label] = (string) $identifier->getValue();
            }
        }

        return $identifiers;
    }

    /**
     * @param array<string, mixed>  $remote
     * @param array<string, string> $identifiers
     */
    private function client(Company $subscriber, array $remote, array $identifiers): Client
    {
        $email = is_string($remote['customer_email'] ?? null) ? $remote['customer_email'] : null;

        $client = $this->findClient($identifiers[TaxIdentifierType::SIREN] ?? null, $email);
        if (! $client instanceof Client) {
            $client = new Client();
            $client->setCurrencyCode('EUR');
            // A private individual until a SIREN or SIRET says otherwise (below).
            $client->setIsCompany(false);
            $this->entityManager->persist($client);
        }

        $client->setName($subscriber->getName());

        // Only what the subscriber has: an identifier they never gave is not
        // taken away from a client HERC SI completed by hand.
        foreach ([TaxIdentifierType::SIREN => $client->setSiren(...), TaxIdentifierType::SIRET => $client->setSiret(...), TaxIdentifierType::VAT_NUMBER => $client->setVatNumber(...)] as $label => $set) {
            if (isset($identifiers[$label])) {
                $set($identifiers[$label]);
            }
        }

        if ($client->getSiren() !== null || $client->getSiret() !== null) {
            $client->setIsCompany(true);
        }

        // Where the subscriber's platform delivers its invoices, as it
        // registered it: the e-invoice goes there rather than to the SIREN,
        // which the French directory may not list yet — and never does for a
        // sandbox company (test instance, 19/11/2026).
        if (isset($identifiers[TaxIdentifierType::ELECTRONIC_ADDRESS])) {
            $this->setElectronicAddress($client, $identifiers[TaxIdentifierType::ELECTRONIC_ADDRESS]);
        }

        $address = $remote['customer_address'] ?? null;
        if (is_array($address) && self::string($address['line1'] ?? null) !== null) {
            $current = $client->getAddresses()->first();
            if (! $current instanceof Address) {
                $current = new Address();
                $client->addAddress($current);
            }

            $current
                ->setStreet1(self::string($address['line1'] ?? null))
                ->setStreet2(self::string($address['line2'] ?? null))
                ->setZip(self::string($address['postal_code'] ?? null))
                ->setCity(self::string($address['city'] ?? null))
                ->setCountry(self::string($address['country'] ?? null));

            if (($address['country'] ?? 'FR') !== 'FR') {
                $this->logger->warning('Subscription paid from outside France, where the service is not sold yet.', ['country' => $address['country']]);
            }
        }

        if ($email !== null && ! $this->hasContact($client, $email)) {
            $client->addContact(new Contact()
                ->setFirstName(self::string($remote['customer_name'] ?? null) ?? $subscriber->getName())
                ->setEmail($email));
        }

        return $client;
    }

    private function setElectronicAddress(Client $client, string $address): void
    {
        foreach ($client->getTaxIdentifiers() as $identifier) {
            if ($identifier->getLabel() === TaxIdentifierType::ELECTRONIC_ADDRESS) {
                $identifier->setValue($address);

                return;
            }
        }

        $client->addTaxIdentifier(new TaxIdentifier()->setLabel(TaxIdentifierType::ELECTRONIC_ADDRESS)->setValue($address));
    }

    private function hasContact(Client $client, string $email): bool
    {
        foreach ($client->getContacts() as $contact) {
            if (strcasecmp((string) $contact->getEmail(), $email) === 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * Who the invoice goes to: the address that paid. The client keeps every
     * address it ever paid from — a subscriber who changed theirs, or two of
     * them under one SIREN — and each would otherwise get every invoice
     * (test instance, 26/11/2026: FACT-17 went to three test accounts).
     * Every contact only when Stripe gives no address.
     *
     * @param array<string, mixed> $remote
     *
     * @return list<Contact>
     */
    private function recipients(Client $client, array $remote): array
    {
        $email = is_string($remote['customer_email'] ?? null) ? $remote['customer_email'] : null;
        $contacts = array_values($client->getContacts()->toArray());

        if ($email === null) {
            return $contacts;
        }

        return array_values(array_filter($contacts, static fn (Contact $contact): bool => strcasecmp((string) $contact->getEmail(), $email) === 0)) ?: $contacts;
    }

    private function findClient(?string $siren, ?string $email): ?Client
    {
        if ($siren !== null) {
            $identifier = $this->taxIdentifiers->findOneBy(['label' => TaxIdentifierType::SIREN, 'value' => $siren]);
            if ($identifier instanceof TaxIdentifier && $identifier->getClient() instanceof Client) {
                return $identifier->getClient();
            }
        }

        if ($email !== null) {
            $contact = $this->entityManager->getRepository(Contact::class)->findOneBy(['email' => $email]);
            if ($contact instanceof Contact && $contact->getClient() instanceof Client) {
                return $contact->getClient();
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $remote
     */
    private function description(array $remote, Subscription $subscription): string
    {
        $lines = is_array($remote['lines']['data'] ?? null) ? array_values($remote['lines']['data']) : [];

        // A change of plan is billed as prorations: the unused part of the
        // old plan credited, the rest of the period on the new one charged.
        // Stripe also says "subscription_update" for a trial ended early,
        // which bills a full period: only prorations make it a change of
        // plan (FACT-19-2026 on app-test read "au prorata", 01/12/2026).
        $prorated = array_filter($lines, static fn (mixed $line): bool => is_array($line) && ($line['proration'] ?? false) === true);
        $charged = array_values(array_filter($lines, static fn (mixed $line): bool => is_array($line) && is_int($line['amount'] ?? null) && $line['amount'] > 0));
        $line = $charged[0] ?? $lines[0] ?? [];
        $priceId = $line['price']['id'] ?? null;
        $plan = is_string($priceId) ? $this->plans->find($priceId) : null;
        $planName = ($plan instanceof Plan ? $plan : $subscription->getPlan())->getName();

        $start = $line['period']['start'] ?? null;
        $end = $line['period']['end'] ?? null;
        $locale = (string) ($this->systemConfig->get('system/company/locale') ?? 'fr');

        $key = $prorated !== [] ? 'saas.billing.invoice_line.plan_change' : 'saas.billing.invoice_line.subscription';

        return $this->translator->trans($key, [
            '%plan%' => $planName,
            '%from%' => is_int($start) ? StripeIntegration::fromTimestamp($start)->format('d/m/Y') : '',
            '%to%' => is_int($end) ? StripeIntegration::fromTimestamp($end)->format('d/m/Y') : '',
        ], 'messages', $locale);
    }

    /**
     * @param array<string, mixed> $remote
     */
    private function paidAt(array $remote): DateTimeImmutable
    {
        $now = DateTimeImmutable::createFromInterface($this->clock->now());
        $paidAt = $remote['status_transitions']['paid_at'] ?? null;
        $paidAt = is_int($paidAt) ? StripeIntegration::fromTimestamp($paidAt) : $now;

        // Never later than today: an invoice dated in the future is refused by
        // the e-invoicing platform (BT-2 after the date of its check). A Stripe
        // test clock moved forward reports payments in the future — app-test
        // issued FACT-24 and FACT-25-2026 dated January and February 2027 on
        // 01/12/2026, and SUPER PDP turned both down.
        return min($paidAt, $now);
    }

    private function recordPayment(Invoice $invoice, Client $client, int $amount, string $currency, string $stripeInvoiceId, DateTimeImmutable $paidAt): void
    {
        $payment = new Payment();
        $payment->setInvoice($invoice);
        $payment->setClient($client);
        $payment->setMethod($this->paymentMethod());
        $payment->setTotalAmount($amount);
        $payment->setCurrencyCode($currency);
        $payment->setDescription('');
        $payment->setNumber($invoice->getId()?->toString());
        $payment->setReference($stripeInvoiceId);
        $payment->setNotes('Stripe');
        $payment->setStatus(PaymentStatus::Captured);
        $payment->setCompleted($paidAt);
        $payment->setCompany($invoice->getCompany());
        $invoice->addPayment($payment);

        $this->entityManager->persist($payment);
        $this->entityManager->flush();

        // Balance, paid status and the notification, as for a payment typed in.
        $this->eventDispatcher->dispatch(new PaymentCompleteEvent($payment), PaymentEvents::PAYMENT_COMPLETE);
    }

    /**
     * HERC SI's "card (Stripe)" method, created the first time it is needed.
     * Falling back on any offline method recorded card payments as cash, as
     * a bank transfer, or as the client's credit, which it is not.
     */
    private function paymentMethod(): PaymentMethod
    {
        $repository = $this->entityManager->getRepository(PaymentMethod::class);
        $method = $repository->findOneBy(['factoryName' => PaymentMethod::FACTORY_OFFLINE, 'gatewayName' => self::PAYMENT_GATEWAY]);

        if ($method instanceof PaymentMethod) {
            return $method;
        }

        $company = $this->entityManager->getReference(Company::class, Ulid::fromString($this->billingCompany));
        $locale = (string) ($this->systemConfig->get('system/company/locale') ?? 'fr');

        $method = new PaymentMethod()
            ->setName($this->translator->trans('saas.billing.payment_method', locale: $locale))
            ->setGatewayName(self::PAYMENT_GATEWAY)
            ->setFactoryName(PaymentMethod::FACTORY_OFFLINE)
            ->setInternal(true)
            ->setEnabled(true);
        $method->setCompany($company);
        $this->entityManager->persist($method);

        return $method;
    }

    /**
     * The email and the electronic invoice are two deliveries of the same
     * invoice: neither failing undoes it, nor keeps the other from going.
     */
    private function deliver(Invoice $invoice): void
    {
        if (! $invoice->getUsers()->isEmpty()) {
            try {
                $this->mailer->send(new InvoiceEmail($invoice));
            } catch (TransportExceptionInterface $e) {
                $this->logger->error('Could not email a subscription invoice.', ['exception' => $e, 'invoice' => $invoice->getInvoiceId()]);
            }
        }

        // Already deposited when it was issued (SendIssuedInvoiceElectronicallyListener):
        // this only makes sure it went, without sending it twice.
        $this->electronicInvoiceDelivery->sendIfEligible($invoice);
    }

    private static function string(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
