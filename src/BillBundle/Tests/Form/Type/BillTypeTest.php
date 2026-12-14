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

namespace Augias\BillBundle\Tests\Form\Type;

use Augias\BillBundle\Entity\Bill;
use Augias\BillBundle\Form\Type\BillType;
use Augias\ClientBundle\Entity\Address;
use Augias\ClientBundle\Entity\Client;
use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\CoreBundle\Billing\DefaultSupplyType;
use Augias\CoreBundle\Form\Type\SupplyTypeType;
use Augias\CoreBundle\Repository\CategoryRepository;
use Augias\CoreBundle\Tests\FormTestCase;
use Augias\ElectronicInvoicingBundle\Manager\ForeignSaleBuilder;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Augias\SettingsBundle\SystemConfig;
use Brick\Math\BigInteger;
use Doctrine\ORM\EntityManagerInterface;
use Money\Currency;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormTypeInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @see \Augias\BillBundle\Form\Type\BillType
 */
final class BillTypeTest extends FormTestCase
{
    use EnsureApplicationInstalled;

    public function testSubmit(): void
    {
        $supplier = ClientFactory::createOne(['company' => $this->company, 'isClient' => false, 'isSupplier' => true]);

        $formData = [
            'supplier' => (string) $supplier->getId(),
            'newSupplierName' => '',
            'billNumber' => 'SUP-0001',
            'currencyCode' => 'USD',
            'totalAmount' => '100',
        ];

        $form = $this->factory->create(BillType::class, new Bill(), ['currency' => new Currency('USD')]);
        $form->submit($formData, false);

        self::assertTrue($form->isSynchronized());
        self::assertCount(0, $form->get('supplier')->getErrors());
        // `supplier` is unmapped — the Action reads it from the form directly
        // and calls Bill::setSupplier() itself, rather than the form doing it,
        // since the "create a new supplier inline" path can't be expressed as
        // a plain property mapping (see BillType::buildForm()).
        self::assertSame($supplier, $form->get('supplier')->getData());
    }

    public function testSubmitFailsWithoutAnExistingOrANewSupplier(): void
    {
        $formData = [
            'supplier' => '',
            'newSupplierName' => '',
            'billNumber' => 'SUP-0001',
            'currencyCode' => 'USD',
            'totalAmount' => '100',
        ];

        $form = $this->factory->create(BillType::class, new Bill(), ['currency' => new Currency('USD')]);
        $form->submit($formData, false);

        $errors = $form->get('supplier')->getErrors();

        self::assertGreaterThan(0, $errors->count());
        // The sentence, not the key. A FormError added by hand does not pass
        // through the form theme's translator the way a constraint violation
        // does, so `bill.constraint.supplier_required` was what reached the
        // page.
        self::assertStringContainsString('existing supplier', $errors[0]->getMessage());
    }

    public function testSubmitAcceptsANewSupplierNameWithoutAnExistingSupplierSelected(): void
    {
        $formData = [
            'supplier' => '',
            'newSupplierName' => 'Brand New Supplier Inc.',
            'billNumber' => 'SUP-0001',
            'currencyCode' => 'USD',
            'totalAmount' => '100',
        ];

        $form = $this->factory->create(BillType::class, new Bill(), ['currency' => new Currency('USD')]);
        $form->submit($formData, false);

        self::assertCount(0, $form->get('supplier')->getErrors());
        self::assertSame('Brand New Supplier Inc.', $form->get('newSupplierName')->getData());
        self::assertNull($form->get('supplier')->getData());
    }

    /**
     * In franchise en base, « Non » to « La facture comporte-t-elle de la
     * TVA ? » drops an amount left in the field, or read from a PDF: the
     * purchase then owes its VAT.
     */
    public function testFranchiseNoClearsTheVat(): void
    {
        $form = $this->franchiseForm(['chargesVat' => 'no', 'taxAmount' => '3.60']);

        self::assertTrue($form->isValid());
        self::assertNull($form->getData()->getTaxAmount());
    }

    public function testFranchiseYesKeepsTheVat(): void
    {
        $form = $this->franchiseForm(['chargesVat' => 'yes', 'taxAmount' => '3.60']);

        self::assertTrue($form->isValid());
        self::assertSame('360', (string) $form->getData()->getTaxAmount()?->toBigInteger());
    }

    /**
     * Without the amount, a « Oui » would pass for an invoice bearing none,
     * and a VAT return would be owed.
     */
    public function testFranchiseYesNeedsTheAmount(): void
    {
        $form = $this->franchiseForm(['chargesVat' => 'yes', 'taxAmount' => '']);

        self::assertFalse($form->isValid());
        self::assertGreaterThan(0, $form->get('taxAmount')->getErrors()->count());
    }

    /**
     * The page shows the questions for a supplier abroad only.
     */
    public function testFranchiseMarksSuppliersAbroad(): void
    {
        self::getContainer()->get(SystemConfig::class)->set(SystemConfig::VAT_EXEMPT_CONFIG_PATH, '1');
        $abroad = $this->supplierIn('US');
        $home = ClientFactory::createOne(['company' => $this->company, 'isClient' => false, 'isSupplier' => true, 'isCompany' => true]);

        $view = $this->factory->create(BillType::class, new Bill(), ['currency' => new Currency('EUR')])->createView();
        $attributes = [];

        foreach ($view['supplier']->vars['choices'] as $choice) {
            $attributes[$choice->value] = $choice->attr;
        }

        self::assertSame(['data-abroad' => '1'], $attributes[(string) $abroad->getId()]);
        self::assertSame([], $attributes[(string) $home->getId()]);
    }

    /**
     * @param array<string, string> $answers
     *
     * @return FormInterface<Bill>
     */
    private function franchiseForm(array $answers): FormInterface
    {
        self::getContainer()->get(SystemConfig::class)->set(SystemConfig::VAT_EXEMPT_CONFIG_PATH, '1');
        $supplier = $this->supplierIn('US');

        $bill = new Bill();
        $bill->setTaxAmount(BigInteger::of(100));
        $form = $this->factory->create(BillType::class, $bill, ['currency' => new Currency('EUR')]);
        $form->submit([
            'supplier' => (string) $supplier->getId(),
            'newSupplierName' => '',
            'currencyCode' => 'EUR',
            'totalAmount' => '21.60',
            'receivedDate' => '2026-12-01',
            'supplyType' => 'services',
            ...$answers,
        ], false);

        return $form;
    }

    private function supplierIn(string $country): Client
    {
        $supplier = ClientFactory::createOne(['company' => $this->company, 'isClient' => false, 'isSupplier' => true, 'isCompany' => true, 'name' => 'Supplier ' . $country]);
        $entityManager = self::getContainer()->get('doctrine')->getManager();
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $supplier = $entityManager->find(Client::class, $supplier->getId());
        self::assertInstanceOf(Client::class, $supplier);

        $address = new Address()->setStreet1('1 Main Street')->setCountry($country);
        $address->setCompany($supplier->getCompany());
        $supplier->addAddress($address);
        $entityManager->flush();

        return $supplier;
    }

    /**
     * BillType takes SystemConfig (for the currency default) and a translator
     * (for the one error it raises by hand), so the bare form factory used here
     * cannot build it from its class name alone.
     *
     * @return list<FormTypeInterface<Bill>>
     */
    protected function getTypes(): array
    {
        return [...parent::getTypes(), new SupplyTypeType(self::getContainer()->get(DefaultSupplyType::class)), new BillType(
            self::getContainer()->get(SystemConfig::class),
            self::getContainer()->get(TranslatorInterface::class),
            self::getContainer()->get(CategoryRepository::class),
            self::getContainer()->get(ForeignSaleBuilder::class),
        )];
    }
}
