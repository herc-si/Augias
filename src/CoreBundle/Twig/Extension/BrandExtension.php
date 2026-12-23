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

namespace Augias\CoreBundle\Twig\Extension;

use Augias\CoreBundle\Company\BankDetails;
use Augias\CoreBundle\Company\CompanyBankDetails;
use Augias\CoreBundle\Company\CompanyProfessionalInsurance;
use Augias\CoreBundle\Company\ProfessionalInsurance;
use Augias\CoreBundle\Company\TransferQrCode;
use Augias\CoreBundle\Config\DesignConfigProvider;
use Augias\SaasBundle\Feature\Feature;
use Augias\SettingsBundle\SystemConfig;
use Brick\Math\BigNumber;
use Money\Currency;
use SolidWorx\Platform\PlatformBundle\Feature\FeatureGate;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Attribute\AsTwigFunction;
use function ceil;
use function hexdec;
use function max;
use function mb_substr;
use function preg_match;
use function sprintf;
use function substr;
use function substr_count;
use function trim;

/**
 * What a company's documents carry of its own: a brand colour, a page footer
 * with free text and the professional insurance, and on an invoice the bank
 * details clients pay to.
 *
 * Everything is read defensively: a colour that is not one, or an empty
 * field, leaves the template exactly as it was.
 *
 * @see \Augias\CoreBundle\Tests\Functional\DocumentBrandingTest
 */
final readonly class BrandExtension
{
    /** Room the page footer takes with no text of the company's own. */
    private const int BASE_FOOTER_MM = 25;

    private const int MM_PER_LINE = 4;

    /** The switch that hides "Powered by Augias", a paid option on the hosted service. */
    public const string HIDE_POWERED_BY = 'system/general/hide_powered_by';

    public function __construct(
        private SystemConfig $systemConfig,
        private FeatureGate $featureGate,
        private CompanyBankDetails $bankDetails,
        private CompanyProfessionalInsurance $insurance,
        private TranslatorInterface $translator,
        private TransferQrCode $transferQrCode,
    ) {
    }

    /**
     * `hide_powered_by()`: whether PDFs, public pages and emails leave out
     * "Powered by Augias". The stored switch only counts while the plan
     * includes custom_branding: a company that leaves the paid option gets the
     * mention back everywhere at once. Self-hosted the gate lets everything
     * through, and the switch is never created there.
     */
    #[AsTwigFunction('hide_powered_by')]
    public function hidePoweredBy(): bool
    {
        return '1' === $this->systemConfig->get(self::HIDE_POWERED_BY)
            && $this->featureGate->isEnabled(Feature::CustomBranding->value);
    }

    /**
     * `brand_color()`: the company's accent, "#rrggbb", or null to keep the
     * template's own colours.
     */
    #[AsTwigFunction('brand_color')]
    public function brandColor(): ?string
    {
        $color = trim((string) $this->systemConfig->get(DesignConfigProvider::ACCENT_COLOR));

        if (1 === preg_match('/^#?([0-9a-fA-F]{3}){1,2}$/', $color)) {
            $hex = ltrim($color, '#');

            if (3 === strlen($hex)) {
                $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
            }

            return '#' . strtolower($hex);
        }

        return null;
    }

    /**
     * `brand_text_color()`: white or near-black, whichever reads on the brand
     * colour (WCAG relative luminance).
     */
    #[AsTwigFunction('brand_text_color')]
    public function brandTextColor(): string
    {
        $color = $this->brandColor();

        if (null === $color) {
            return '#ffffff';
        }

        $channels = [];

        foreach ([1, 3, 5] as $offset) {
            $value = hexdec(substr($color, $offset, 2)) / 255;
            $channels[] = $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }

        $luminance = 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];

        return $luminance > 0.45 ? '#1e293b' : '#ffffff';
    }

    /**
     * `document_footer()`: what the company prints at the foot of every page.
     *
     * @return array{text: ?string}
     */
    #[AsTwigFunction('document_footer')]
    public function documentFooter(): array
    {
        $text = trim((string) $this->systemConfig->get(DesignConfigProvider::FOOTER_TEXT));

        return [
            'text' => '' === $text ? null : mb_substr($text, 0, 400),
        ];
    }

    /**
     * `bank_details()`: the account clients pay into, or null when the
     * company gave no IBAN.
     */
    #[AsTwigFunction('bank_details')]
    public function bankDetails(): ?BankDetails
    {
        return $this->bankDetails->get();
    }

    /**
     * `transfer_qr_code(amount, currency, reference)`: the image a client
     * scans in their banking app to prepare the transfer, or null when there
     * is none to prepare (no IBAN, nothing to pay, another currency).
     *
     * @param BigNumber $amount in cents
     */
    #[AsTwigFunction('transfer_qr_code')]
    public function transferQrCode(BigNumber $amount, ?Currency $currency, string $reference): ?string
    {
        $bank = $this->bankDetails->get();

        if (! $bank instanceof BankDetails || ! $currency instanceof Currency) {
            return null;
        }

        $content = $this->transferQrCode->content(
            $bank,
            (string) $this->systemConfig->get('system/company/company_name'),
            $amount,
            $currency->getCode(),
            $reference,
        );

        return null === $content ? null : $this->transferQrCode->dataUri($content);
    }

    /**
     * `insurance_mention()`: the professional insurance, as one line printed
     * on each quote and each invoice, or null when none was entered.
     */
    #[AsTwigFunction('insurance_mention')]
    public function insuranceMention(): ?string
    {
        $insurance = $this->insurance->get();

        if (! $insurance instanceof ProfessionalInsurance) {
            return null;
        }

        $mention = $this->translator->trans('pdf.insurance.mention', [
            '%kind%' => $insurance->kind ?? $this->translator->trans('pdf.insurance.default_kind'),
            '%insurer%' => $insurance->insurer,
        ]);

        if (null !== $insurance->policyNumber) {
            $mention .= ' — ' . $this->translator->trans('pdf.insurance.policy', ['%number%' => $insurance->policyNumber]);
        }

        if (null !== $insurance->coverage) {
            $mention .= ' — ' . $this->translator->trans('pdf.insurance.coverage', ['%coverage%' => $insurance->coverage]);
        }

        return $mention;
    }

    /**
     * `pdf_footer_margin()`: the page's bottom margin, grown by the lines
     * the footer holds, so the body never runs under it.
     */
    #[AsTwigFunction('pdf_footer_margin')]
    public function pdfFooterMargin(): string
    {
        $footer = $this->documentFooter();
        $lines = 0;

        if (null !== $footer['text']) {
            // A line break, or roughly every 130 characters at this size.
            $lines += max(substr_count($footer['text'], "\n") + 1, (int) ceil(mb_strlen($footer['text']) / 130));
        }

        $insurance = $this->insuranceMention();

        if (null !== $insurance) {
            $lines += (int) ceil(mb_strlen($insurance) / 130);
        }

        return sprintf('%dmm', self::BASE_FOOTER_MM + $lines * self::MM_PER_LINE);
    }
}
