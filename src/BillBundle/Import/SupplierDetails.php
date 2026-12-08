<?php

declare(strict_types=1);

/*
 * This file is part of Augias project.
 *
 * (c) HERC SI <opensource@herc-si.fr>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Augias\BillBundle\Import;

use Augias\ClientBundle\Entity\Address;
use Augias\ClientBundle\Entity\Client;
use Augias\ClientBundle\Registry\CompanyRegistry;
use Augias\ClientBundle\Registry\RegistryCompany;
use Augias\TaxBundle\Entity\TaxIdentifier;
use Augias\TaxBundle\Form\Type\TaxIdentifierType;
use function in_array;
use function mb_substr;
use function preg_match;
use function preg_replace;
use function strtoupper;

/**
 * Fills in the record of the supplier an imported invoice comes from: a French
 * one from the companies register, by the number on the invoice, any other
 * from the invoice itself.
 *
 * Only what is missing is written. A supplier who is a client too is left
 * alone: that record is what the company's own invoices are made from.
 *
 * @see \Augias\BillBundle\Tests\Import\SupplierDetailsTest
 */
final readonly class SupplierDetails
{
    public function __construct(
        private CompanyRegistry $registry,
    ) {
    }

    public function complete(Client $supplier, SupplierInvoice $invoice): void
    {
        if ($supplier->isClient()) {
            return;
        }

        $identifier = self::compact($invoice->sellerIdentifier);
        $vatNumber = self::compact($invoice->sellerVatNumber);

        if (1 === preg_match('/^[A-Z]{2}/', $identifier)) {
            $vatNumber = $identifier;
        }

        $siret = 1 === preg_match('/^\d{14}$/', $identifier) ? $identifier : null;
        $siren = match (true) {
            1 === preg_match('/^\d{9}(?:\d{5})?$/', $identifier) => mb_substr($identifier, 0, 9),
            // A French VAT number ends with the SIREN.
            1 === preg_match('/^FR[0-9A-Z]{2}\d{9}$/', $vatNumber) => mb_substr($vatNumber, -9),
            default => null,
        };

        $this->nameIdentifiers($supplier, [$identifier, $vatNumber, (string) $siren]);

        $known = null !== $siren && $this->lacksSomething($supplier) ? $this->find($siren, $siret) : null;

        if (null === $supplier->getSiret()) {
            $supplier->setSiret($siret ?? $known?->siret);
        }

        if (null === $supplier->getSiren()) {
            $supplier->setSiren($siren);
        }

        if (null === $supplier->getVatNumber()) {
            $supplier->setVatNumber('' !== $vatNumber ? $vatNumber : $known?->vatNumber());
        }

        foreach ($supplier->getTaxIdentifiers() as $taxIdentifier) {
            $taxIdentifier->setCompany($supplier->getCompany());
        }

        $address = $this->address($known, $invoice->sellerAddress);

        if ($address instanceof Address && $supplier->getAddresses()->isEmpty()) {
            $supplier->addAddress($address->setCompany($supplier->getCompany()));
        }
    }

    /**
     * The establishment when the invoice names it, else the head office. One
     * that closed is not where the supplier is.
     */
    private function find(string $siren, ?string $siret): ?RegistryCompany
    {
        $company = null !== $siret ? $this->registry->findEstablishment($siret) : $this->registry->find($siren);

        return true === $company?->active ? $company : null;
    }

    private function lacksSomething(Client $supplier): bool
    {
        return null === $supplier->getSiret() || null === $supplier->getVatNumber() || $supplier->getAddresses()->isEmpty();
    }

    /**
     * Until 08/12/2026 the number was kept under "Tax ID", whatever it was:
     * it takes its own name.
     *
     * @param list<string> $values
     */
    private function nameIdentifiers(Client $supplier, array $values): void
    {
        foreach ($supplier->getTaxIdentifiers()->toArray() as $taxIdentifier) {
            if ('Tax ID' === $taxIdentifier->getLabel() && in_array(self::compact($taxIdentifier->getValue()), $values, true)) {
                $this->rename($supplier, $taxIdentifier);
            }
        }
    }

    private function rename(Client $supplier, TaxIdentifier $taxIdentifier): void
    {
        $label = TaxIdentifierType::labelFor((string) $taxIdentifier->getValue());

        foreach ($supplier->getTaxIdentifiers() as $other) {
            if ($other->getLabel() === $label) {
                return;
            }
        }

        $taxIdentifier->setLabel($label);
    }

    private function address(?RegistryCompany $known, ?SellerAddress $written): ?Address
    {
        // The register withholds the street of an entrepreneur who asked so:
        // the invoice, which has to carry it, is then the better source.
        if (null !== $known?->street1 || (null !== $known?->city && true !== $written?->isUsable())) {
            return new Address()
                ->setStreet1($known->street1)
                ->setStreet2($known->street2)
                ->setZip($known->zip)
                ->setCity($known->city)
                ->setCountry('FR');
        }

        if (true !== $written?->isUsable()) {
            return null;
        }

        return new Address()
            ->setStreet1($written->street1)
            ->setStreet2($written->street2)
            ->setZip($written->zip)
            ->setCity($written->city)
            ->setState($written->state)
            ->setCountry($written->country);
    }

    private static function compact(?string $value): string
    {
        return strtoupper((string) preg_replace('/[^0-9A-Za-z]+/', '', (string) $value));
    }
}
