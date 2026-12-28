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

namespace Augias\SettingsBundle\Mcp;

use const JSON_THROW_ON_ERROR;
use Augias\AccountingBundle\AccountingSettings;
use Augias\ClientBundle\Registry\CompanyRegistry;
use Augias\ClientBundle\Registry\RegistryCompany;
use Augias\ClientBundle\Registry\RegistryUnavailable;
use Augias\CoreBundle\Company\CompanyBankDetails;
use Augias\CoreBundle\Enum\VatExemptGround;
use Augias\ElectronicInvoicingBundle\Onboarding\CompanyIdentity;
use Augias\ElectronicInvoicingBundle\Onboarding\ElectronicInvoicingOnboarding;
use Augias\McpBundle\Mcp\Attribute\McpScopeRequired;
use Augias\McpBundle\Mcp\McpScopeGuard;
use Augias\McpBundle\Security\McpScope;
use Augias\PaymentBundle\Repository\PaymentMethodRepository;
use Augias\QuoteBundle\Config\ConfigProvider;
use Augias\SettingsBundle\SystemConfig;
use Augias\TaxBundle\Repository\TaxRepository;
use Augias\UserBundle\Enum\CompanyPermission;
use JsonException;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Exception\ToolCallException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use function array_filter;
use function array_key_exists;
use function array_keys;
use function count;
use function implode;
use function in_array;
use function is_array;
use function is_numeric;
use function is_scalar;
use function is_string;
use function json_decode;
use function json_encode;
use function mb_strimwidth;
use function mb_strtoupper;
use function preg_replace;
use function sprintf;
use function str_contains;
use function str_replace;
use function str_starts_with;
use function Symfony\Component\String\u;
use function trim;

/**
 * Whether the company is set up as it should be, and the few settings the
 * assistant may change once the person has confirmed it.
 *
 * Asked « vérifie que ma société est bien paramétrée » (14/12/2026), the
 * assistant had only get_company_info, whose currency was always empty: it
 * said the currency was missing, could not tell where to fix anything, and
 * could change nothing. The check reads what the settings screens hold and
 * says, item by item, what is missing and where it is set.
 *
 * @see \Augias\SettingsBundle\Tests\Mcp\CompanySetupToolsTest
 */
final readonly class CompanySetupTools
{
    public const string OK = 'ok';

    /** Missing, and the documents or the law need it. */
    public const string MISSING = 'missing';

    /** Missing, and worth setting. */
    public const string ADVISED = 'advised';

    /** Could not be compared: the register does not make it public, or did not answer. */
    public const string UNVERIFIED = 'unverified';

    /**
     * What update_company_settings writes, by argument: the settings path,
     * and how the value is checked. Identity (SIRET, VAT), the regime, VAT,
     * numbering and e-invoicing stay on their own screens, where the register
     * is looked up and the consequences are explained.
     */
    private const array WRITABLE = [
        'email' => 'system/company/contact_details/email',
        'phone_number' => 'system/company/contact_details/phone_number',
        'currency' => SystemConfig::CURRENCY_CONFIG_PATH,
        'bank_name' => CompanyBankDetails::BANK_NAME,
        'iban' => CompanyBankDetails::IBAN,
        'bic' => CompanyBankDetails::BIC,
        'invoice_terms_business' => 'invoice/default_terms/business',
        'invoice_terms_individual' => 'invoice/default_terms/individual',
        'quote_terms_business' => 'quote/default_terms/business',
        'quote_terms_individual' => 'quote/default_terms/individual',
        'default_markup' => ConfigProvider::DEFAULT_MARKUP,
    ];

    private const array ADDRESS_PARTS = ['street1', 'street2', 'zip', 'city', 'country'];

    public function __construct(
        private SystemConfig $config,
        private ElectronicInvoicingOnboarding $einvoicing,
        private TaxRepository $taxes,
        private PaymentMethodRepository $paymentMethods,
        private UrlGeneratorInterface $urls,
        private TranslatorInterface $translator,
        private AuthorizationCheckerInterface $authorization,
        private ValidatorInterface $validator,
        private CompanyRegistry $registry,
        private McpScopeGuard $scopeGuard,
    ) {
    }

    /**
     * @return array{summary: string, checks: list<array{item: string, status: string, value?: string, where: string, url: string}>}
     */
    #[McpTool(
        name: 'check_company_setup',
        description: 'Check how the active company is set up, item by item: identity (name, address, SIREN, SIRET, VAT number), contact details, logo, currency, bank details, accounting regime and VAT, numbering, default terms, tax rates, payment methods, electronic invoicing. Each item has a status (ok, missing = needed, advised = worth setting), its current value, and the screen and link where it is set. Use it for any question about the company\'s settings or whether it is ready to invoice.',
    )]
    #[McpScopeRequired(McpScope::Read)]
    public function checkCompanySetup(): array
    {
        $this->scopeGuard->require(McpScope::Read);

        $identity = $this->einvoicing->identity();
        $progress = $this->einvoicing->progress();
        $vatExempt = $this->config->isVatExempt();
        $address = $this->address();
        $checks = [];

        $add = function (string $item, string $status, ?string $value, string $where, string $route, array $parameters = []) use (&$checks): void {
            $check = ['item' => $this->translator->trans('assistant.setup.item.' . $item), 'status' => $status];

            if ($value !== null && trim($value) !== '') {
                $check['value'] = mb_strimwidth(trim($value), 0, 160, '…');
            }

            $check['where'] = $where;
            $check['url'] = $this->urls->generate($route, $parameters, UrlGeneratorInterface::ABSOLUTE_URL);
            $checks[] = $check;
        };

        $company = $this->where('menu.top.settings', 'settings.page.tab.system');
        $setup = $this->translator->trans('menu.top.einvoicing');

        $add('company_name', $this->filled('system/company/company_name') ? self::OK : self::MISSING, $this->config->get('system/company/company_name'), $company, '_settings', ['section' => 'system']);
        $add('address', ($address['city'] ?? '') !== '' && ($address['zip'] ?? '') !== '' ? self::OK : self::MISSING, implode(', ', array_filter([$address['street1'] ?? '', $address['street2'] ?? '', trim(($address['zip'] ?? '') . ' ' . ($address['city'] ?? '')), $address['country'] ?? ''])), $company, '_settings', ['section' => 'system']);
        $add('siren', $identity->siren !== null ? self::OK : self::MISSING, $identity->siren, $setup, '_einvoicing_setup');
        $add('siret', $identity->siret !== null ? self::OK : self::MISSING, $identity->siret, $setup, '_einvoicing_setup');
        $add('vat_number', $identity->vatNumber !== null || $vatExempt ? self::OK : self::MISSING, $identity->vatNumber ?? ($vatExempt ? $this->translator->trans('assistant.setup.value.vat_exempt') : null), $setup, '_einvoicing_setup');
        $add('email', $this->filled('system/company/contact_details/email') ? self::OK : self::ADVISED, $this->config->get('system/company/contact_details/email'), $company, '_settings', ['section' => 'system']);
        $add('phone_number', $this->filled('system/company/contact_details/phone_number') ? self::OK : self::ADVISED, $this->config->get('system/company/contact_details/phone_number'), $company, '_settings', ['section' => 'system']);
        $add('logo', $this->filled('system/company/logo') ? self::OK : self::ADVISED, null, $company, '_settings', ['section' => 'system']);
        $add('currency', $this->filled(SystemConfig::CURRENCY_CONFIG_PATH) ? self::OK : self::MISSING, $this->config->get(SystemConfig::CURRENCY_CONFIG_PATH), $company, '_settings', ['section' => 'system']);
        $add('iban', $this->filled(CompanyBankDetails::IBAN) ? self::OK : self::ADVISED, $this->config->get(CompanyBankDetails::IBAN), $company, '_settings', ['section' => 'system']);
        $add('bic', $this->filled(CompanyBankDetails::BIC) ? self::OK : self::ADVISED, $this->config->get(CompanyBankDetails::BIC), $company, '_settings', ['section' => 'system']);

        $accounting = $this->where('menu.top.settings', 'settings.page.tab.accounting');
        $add('regime', $this->filled(AccountingSettings::REGIME) ? self::OK : self::MISSING, $this->regime(), $accounting, '_settings', ['section' => 'accounting']);
        $add('activity_start_date', $this->filled(AccountingSettings::ACTIVITY_START_DATE) ? self::OK : self::ADVISED, $this->config->get(AccountingSettings::ACTIVITY_START_DATE), $accounting, '_settings', ['section' => 'accounting']);
        $add('vat', self::OK, $this->translator->trans(match (true) {
            ! $vatExempt => 'assistant.setup.value.vat_liable',
            VatExemptGround::Care === $this->config->vatExemptGround() => 'assistant.setup.value.vat_exempt_care',
            default => 'assistant.setup.value.vat_exempt',
        }) . ($vatExempt ? ' — ' . $this->config->vatExemptMention() : ''), $accounting, '_settings', ['section' => 'accounting']);

        if (! $vatExempt) {
            $add('tax_rates', $this->taxes->taxRatesConfigured() ? self::OK : self::MISSING, null, $this->translator->trans('menu.top.tax'), '_tax_rates');
        }

        foreach (['invoice', 'quote'] as $document) {
            $where = $this->where('menu.top.settings', 'settings.page.tab.' . $document);
            $add($document . '_numbering', self::OK, $this->numbering($document), $where, '_settings', ['section' => $document]);
            $add($document . '_terms', $this->filled($document . '/default_terms/business') || $this->filled($document . '/default_terms/individual') ? self::OK : self::ADVISED, $this->config->get($document . '/default_terms/business') ?? $this->config->get($document . '/default_terms/individual'), $where, '_settings', ['section' => $document]);
        }

        $add('default_markup', $this->filled(ConfigProvider::DEFAULT_MARKUP) ? self::OK : self::ADVISED, $this->config->get(ConfigProvider::DEFAULT_MARKUP), $this->where('menu.top.settings', 'settings.page.tab.quote'), '_settings', ['section' => 'quote']);

        // Named, the offline ones too: « 0 » read as « no payment method at
        // all » for a company taking transfers (préprod, 14/12/2026).
        $online = [];
        $offline = [];

        foreach ($this->paymentMethods->getAvailablePaymentMethods(true) as $method) {
            $method->isInternal() ? $offline[] = (string) $method->getName() : $online[] = (string) $method->getName();
        }

        $none = $this->translator->trans('assistant.setup.value.none');
        $add('payment_methods', $online !== [] ? self::OK : self::ADVISED, $this->translator->trans('assistant.setup.value.payment_methods', [
            '%online%' => $online !== [] ? implode(', ', $online) : $none,
            '%offline%' => $offline !== [] ? implode(', ', $offline) : $none,
        ]), $this->translator->trans('payment.menu.methods'), '_payment_settings_index');

        $add('einvoicing', $progress->isDone() ? self::OK : self::MISSING, $this->translator->trans(match (true) {
            $progress->isDone() => 'assistant.setup.value.einvoicing_done',
            $progress->connected => 'assistant.setup.value.einvoicing_unverified',
            $progress->identityDone => 'assistant.setup.value.einvoicing_unconnected',
            default => 'assistant.setup.value.einvoicing_identity',
        }), $setup, '_einvoicing_setup');

        $this->registryChecks($identity, $address, $add, $setup);

        $count = static fn (string $status): int => count(array_filter($checks, static fn (array $check): bool => $check['status'] === $status));

        return [
            'summary' => sprintf('%d missing, %d advised, %d unverified, %d ok. Items named « (annuaire) » compare the settings with the French companies register (recherche-entreprises.api.gouv.fr): say so, and that the register is public data that may lag behind. The person sets these on the screen given; update_company_settings changes only contact details, address, currency, bank details, default terms and the usual markup.', $count(self::MISSING), $count(self::ADVISED), $count(self::UNVERIFIED), $count(self::OK)),
            'checks' => $checks,
        ];
    }

    /**
     * The identity held in the settings, compared with the French companies
     * register: the establishment exists and is open, the SIRET is the
     * SIREN's, and the name, address, VAT number and start date agree. An
     * individual entrepreneur in partial diffusion has no public name nor
     * street: said unverified, never wrong.
     *
     * @param array<string, string|null> $address
     * @param callable(string, string, ?string, string, string, array<string, string>=): void $add
     */
    private function registryChecks(CompanyIdentity $identity, array $address, callable $add, string $where): void
    {
        $number = $identity->siret ?? $identity->siren;

        if ($number === null) {
            return;
        }

        $value = fn (string $key, array $parameters = []): string => $this->translator->trans('assistant.setup.registry.' . $key, $parameters);

        if ($identity->siret !== null && $identity->siren !== null && ! str_starts_with($identity->siret, $identity->siren)) {
            $add('registry_establishment', self::MISSING, $value('siret_mismatch', ['%siret%' => $identity->siret, '%siren%' => $identity->siren]), $where, '_einvoicing_setup');

            return;
        }

        try {
            $found = $this->registry->lookUp($number);
        } catch (RegistryUnavailable) {
            $add('registry_establishment', self::UNVERIFIED, $value('unavailable'), $where, '_einvoicing_setup');

            return;
        }

        if (! $found instanceof RegistryCompany) {
            $add('registry_establishment', self::MISSING, $value('not_found', ['%number%' => $number]), $where, '_einvoicing_setup');

            return;
        }

        $add('registry_establishment', $found->active ? self::OK : self::MISSING, $value($found->active ? 'active' : 'closed', [
            '%number%' => $number,
            '%activity%' => $found->activityCode ?? '?',
        ]), $where, '_einvoicing_setup');

        $name = trim((string) $this->config->get('system/company/company_name'));

        if ($found->name === null) {
            $add('registry_name', self::UNVERIFIED, $value('withheld'), $where, '_einvoicing_setup');
        } else {
            $same = $name !== '' && (str_contains(self::plain($found->name), self::plain($name)) || str_contains(self::plain($name), self::plain($found->name)));
            $add('registry_name', $same ? self::OK : self::ADVISED, $same ? $value('same', ['%value%' => $found->name]) : $value('differs', ['%registry%' => $found->name, '%settings%' => $name]), $where, '_einvoicing_setup');
        }

        $this->compareAddress($found, $address, $add, $value, $where);

        if ($identity->vatNumber !== null) {
            $expected = $found->vatNumber();
            $same = mb_strtoupper((string) preg_replace('/\s+/', '', $identity->vatNumber)) === $expected;
            $add('registry_vat_number', $same ? self::OK : self::MISSING, $same ? $value('same', ['%value%' => $expected]) : $value('vat_differs', ['%registry%' => $expected, '%settings%' => $identity->vatNumber]), $where, '_einvoicing_setup');
        }

        $start = trim((string) $this->config->get(AccountingSettings::ACTIVITY_START_DATE));

        if ($found->createdOn !== null) {
            $same = $start !== '' && str_starts_with($start, $found->createdOn);
            $add('registry_start_date', $same ? self::OK : self::ADVISED, $same ? $value('same', ['%value%' => $found->createdOn]) : $value('differs', ['%registry%' => $found->createdOn, '%settings%' => $start !== '' ? $start : '—']), $this->where('menu.top.settings', 'settings.page.tab.accounting'), '_settings', ['section' => 'accounting']);
        }
    }

    /**
     * The postcode and the town, which the register gives even when the
     * street is withheld (the town alone, then).
     *
     * @param array<string, string|null> $address
     * @param callable(string, string, ?string, string, string, array<string, string>=): void $add
     * @param callable(string, array<string, string>=): string $value
     */
    private function compareAddress(RegistryCompany $found, array $address, callable $add, callable $value, string $where): void
    {
        $registry = trim(($found->zip ?? '') . ' ' . ($found->city ?? ''));

        if ($registry === '') {
            $add('registry_address', self::UNVERIFIED, $value('withheld'), $where, '_einvoicing_setup');

            return;
        }

        $settings = trim(($address['zip'] ?? '') . ' ' . ($address['city'] ?? ''));
        $same = self::plain($settings) === self::plain($registry);

        if ($found->zip === null && $found->city !== null) {
            $same = self::plain($address['city'] ?? '') === self::plain($found->city);
        }

        $text = $same
            ? $value($found->withheld ? 'same_town' : 'same', ['%value%' => $registry])
            : $value('differs', ['%registry%' => $registry . ($found->street1 !== null ? ', ' . $found->street1 : ''), '%settings%' => $settings !== '' ? $settings : '—']);

        $add('registry_address', $same ? self::OK : self::ADVISED, $text, $where, '_einvoicing_setup');
    }

    /**
     * Upper case, no accents, words only: « Saint-Étienne » is « SAINT ETIENNE ».
     */
    private static function plain(string $text): string
    {
        return trim((string) preg_replace('/[^A-Z0-9]+/', ' ', u($text)->ascii()->upper()->toString()));
    }

    /**
     * @param array{street1?: string, street2?: string, zip?: string, city?: string, country?: string}|null $address
     *
     * @return array{changed: list<string>}
     */
    #[McpTool(
        name: 'update_company_settings',
        description: 'Change some of the active company\'s settings: contact e-mail and phone, address (street1, street2, zip, city, country as a 2-letter code), currency (ISO code, EUR), bank details (bank_name, iban, bic), default terms for invoices and quotes (to a business or an individual), and the usual markup (a coefficient, 1.4). Give only what changes. SIRET, VAT number, logo, regime, VAT, numbering and electronic invoicing are set in Augias: see check_company_setup for the link.',
    )]
    #[McpScopeRequired(McpScope::Write)]
    public function updateCompanySettings(
        ?string $email = null,
        ?string $phone_number = null,
        ?array $address = null,
        ?string $currency = null,
        ?string $bank_name = null,
        ?string $iban = null,
        ?string $bic = null,
        ?string $invoice_terms_business = null,
        ?string $invoice_terms_individual = null,
        ?string $quote_terms_business = null,
        ?string $quote_terms_individual = null,
        ?string $default_markup = null,
    ): array {
        $this->scopeGuard->require(McpScope::Write);

        [$values, $address] = $this->changes([
            'email' => $email, 'phone_number' => $phone_number, 'address' => $address, 'currency' => $currency,
            'bank_name' => $bank_name, 'iban' => $iban, 'bic' => $bic,
            'invoice_terms_business' => $invoice_terms_business, 'invoice_terms_individual' => $invoice_terms_individual,
            'quote_terms_business' => $quote_terms_business, 'quote_terms_individual' => $quote_terms_individual,
            'default_markup' => $default_markup,
        ]);

        $changed = [];

        foreach ($values as $argument => $value) {
            $this->write(self::WRITABLE[$argument], $value);
            $changed[] = $argument;
        }

        if ($address !== null) {
            $this->write('system/company/contact_details/address', json_encode($address, JSON_THROW_ON_ERROR));
            $changed[] = 'address';
        }

        return ['changed' => $changed];
    }

    /**
     * Why a change the assistant proposes would not go through, said before
     * the person is asked to confirm it; null when it would.
     *
     * @param array<string, mixed> $arguments
     */
    public function updateProblem(array $arguments): ?string
    {
        try {
            $this->changes($arguments);
        } catch (ToolCallException $exception) {
            return $exception->getMessage();
        }

        return null;
    }

    /**
     * The settings to write, checked: the person's right to change them,
     * each value, and the address merged over the one kept.
     *
     * @param array<string, mixed> $arguments
     *
     * @return array{0: array<string, string>, 1: array<string, string|null>|null}
     */
    private function changes(array $arguments): array
    {
        if (! $this->authorization->isGranted(CompanyPermission::Settings->value)) {
            throw new ToolCallException('Your role in this company does not allow changing its settings: ask its owner or an administrator.');
        }

        $values = [];

        foreach (array_keys(self::WRITABLE) as $argument) {
            if (is_scalar($arguments[$argument] ?? null)) {
                $values[$argument] = (string) $arguments[$argument];
            }
        }

        $values = $this->normalised($values);
        $this->validate($values);

        $address = $arguments['address'] ?? null;
        $address = is_array($address) ? $this->newAddress($address) : null;

        if ($values === [] && $address === null) {
            throw new ToolCallException('Nothing to change: give at least one setting.');
        }

        return [$values, $address];
    }

    /**
     * @param array<string, string> $values
     *
     * @return array<string, string>
     */
    private function normalised(array $values): array
    {
        foreach ($values as $argument => $value) {
            $value = trim($value);

            $values[$argument] = match ($argument) {
                'currency' => mb_strtoupper($value),
                'iban', 'bic' => mb_strtoupper((string) preg_replace('/\s+/', '', $value)),
                // « 1,4 » as the person says it; stored as the form does.
                'default_markup' => str_replace(',', '.', $value),
                default => $value,
            };
        }

        return $values;
    }

    /**
     * @param array<string, string> $values
     */
    private function validate(array $values): void
    {
        /** @var array<string, list<Constraint>> $constraints */
        $constraints = [
            'email' => [new Assert\Email()],
            'currency' => [new Assert\NotBlank(), new Assert\Currency()],
            'iban' => [new Assert\Iban()],
            'bic' => [new Assert\Bic()],
            'bank_name' => [new Assert\Length(max: 100)],
            'phone_number' => [new Assert\Length(max: 50)],
        ];

        foreach ($values as $argument => $value) {
            if ($argument === 'default_markup' && $value !== '' && (! is_numeric($value) || (float) $value < 1 || (float) $value > 100)) {
                throw new ToolCallException('default_markup is a coefficient between 1 and 100, such as 1.4.');
            }

            $violations = $value === '' && $argument !== 'currency' ? [] : $this->validator->validate($value, $constraints[$argument] ?? []);

            if (count($violations) > 0) {
                throw new ToolCallException(sprintf('%s: %s', $argument, $violations[0]->getMessage()));
            }
        }
    }

    /**
     * The address with the parts given changed, the others kept.
     *
     * @param array<mixed> $given
     *
     * @return array<string, string|null>
     */
    private function newAddress(array $given): array
    {
        $address = $this->address();
        $known = false;

        foreach (self::ADDRESS_PARTS as $part) {
            if (! array_key_exists($part, $given)) {
                continue;
            }

            $value = is_scalar($given[$part]) ? trim((string) $given[$part]) : '';
            $address[$part] = $value === '' ? null : ($part === 'country' ? mb_strtoupper($value) : $value);
            $known = true;
        }

        if (! $known) {
            throw new ToolCallException('address takes street1, street2, zip, city and country: ' . implode(', ', array_keys($given)) . ' given.');
        }

        $country = $address['country'] ?? null;

        if (is_string($country) && count($this->validator->validate($country, [new Assert\Country()])) > 0) {
            throw new ToolCallException('address.country is a 2-letter code, such as FR.');
        }

        $address['country'] ??= 'FR';

        return $address;
    }

    /**
     * Written, then read back: the settings store only updates a row it has,
     * and a change said to be made must be one.
     */
    private function write(string $path, string $value): void
    {
        $this->config->set($path, $value === '' ? null : $value);

        if ((string) $this->config->get($path) !== $value) {
            throw new ToolCallException(sprintf('The setting "%s" could not be saved: set it in Augias, in the settings.', $path));
        }
    }

    /**
     * @return array<string, string|null>
     */
    private function address(): array
    {
        $raw = $this->config->get('system/company/contact_details/address');

        try {
            $address = is_string($raw) && trim($raw) !== '' ? json_decode($raw, true, 512, JSON_THROW_ON_ERROR) : [];
        } catch (JsonException) {
            return [];
        }

        if (! is_array($address)) {
            return [];
        }

        $parts = [];

        foreach ([...self::ADDRESS_PARTS, 'state'] as $part) {
            $parts[$part] = is_string($address[$part] ?? null) && trim($address[$part]) !== '' ? trim($address[$part]) : null;
        }

        return $parts;
    }

    /**
     * The regime as the settings screen names it, not its code.
     */
    private function regime(): ?string
    {
        $code = trim((string) $this->config->get(AccountingSettings::REGIME));

        if ($code === '') {
            return null;
        }

        $key = 'accounting.regime.' . $code . '.label';
        $label = $this->translator->trans($key);

        return $label === $key ? $code : $label;
    }

    private function filled(string $path): bool
    {
        return trim((string) $this->config->get($path)) !== '';
    }

    private function where(string $menu, string $tab): string
    {
        return $this->translator->trans($menu) . ' › ' . $this->translator->trans($tab);
    }

    /**
     * The prefix, the first number and the digits, as the settings hold them.
     */
    private function numbering(string $document): string
    {
        $parts = [];

        foreach (['id_prefix', 'first_number', 'digits', 'id_suffix'] as $part) {
            $value = trim((string) $this->config->get($document . '/id_generation/' . $part));

            if ($value !== '' && ! in_array($value, ['0'], true)) {
                $parts[] = $part . ' ' . $value;
            }
        }

        return implode(', ', $parts);
    }
}
