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
use function mb_substr;
use function preg_match;
use function preg_replace;
use function str_split;
use function strtoupper;

/**
 * Fills in the record of the supplier an invoice comes from, imported or
 * received through the platform: a French one from the companies register, by
 * the number on the invoice, any other from the invoice itself.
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

    public function complete(Client $supplier, ?string $identifier, ?string $vatNumber = null, ?SellerAddress $written = null): void
    {
        if ($supplier->isClient()) {
            return;
        }

        $identifier = self::compact($identifier);
        $vatNumber = self::compact($vatNumber);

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

        $known = null !== $siren && self::isSiren($siren) && $this->lacksSomething($supplier) ? $this->find($siren, $siret) : null;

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

        $address = $this->address($known, $written);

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

    /**
     * Nine digits can be a number of the seller's own: a SIREN has a check
     * digit (Luhn), and the address of another company is worse than none.
     */
    private static function isSiren(string $digits): bool
    {
        $sum = 0;

        foreach (str_split($digits) as $position => $digit) {
            $value = (int) $digit * (1 === $position % 2 ? 2 : 1);
            $sum += $value > 9 ? $value - 9 : $value;
        }

        return 0 === $sum % 10;
    }

    private static function compact(?string $value): string
    {
        return strtoupper((string) preg_replace('/[^0-9A-Za-z]+/', '', (string) $value));
    }
}
