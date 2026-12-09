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

namespace Augias\ElectronicInvoicingBundle\Tests\Form\Type;

use Augias\CoreBundle\Company\CompanySelector;
use Augias\ElectronicInvoicingBundle\Form\Type\EReportingSwitchType;
use Augias\ElectronicInvoicingBundle\Reform\EReportingObligation;
use Augias\ElectronicInvoicingBundle\Reform\ReformCalendar;
use Augias\ElectronicInvoicingBundle\Repository\ReformDateRepository;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Augias\SettingsBundle\Form\Extension\CheckBoxExtension;
use Augias\TaxBundle\Entity\TaxIdentifier;
use Augias\TaxBundle\Form\Type\TaxIdentifierType;
use Augias\TaxBundle\Repository\TaxIdentifierRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\Forms;

#[CoversClass(EReportingSwitchType::class)]
final class EReportingSwitchTypeTest extends KernelTestCase
{
    use EnsureApplicationInstalled;

    #[DataProvider('submissions')]
    public function testKeepsTheDayItWasSwitchedOn(?string $stored, ?string $submitted, ?string $expected): void
    {
        $form = $this->factory('2026-12-08 10:00')->create(EReportingSwitchType::class, null, ['data' => $stored]);
        self::assertSame(null !== $stored, $form->createView()->vars['checked']);

        $form->submit($submitted);

        self::assertSame($expected, $form->getData());
    }

    /**
     * @return iterable<string, array{?string, ?string, ?string}>
     */
    public static function submissions(): iterable
    {
        yield 'switched on today' => [null, '1', '2026-12-08'];
        yield 'saved again, left on' => ['2026-10-01', '1', '2026-10-01'];
        yield 'switched off' => ['2026-10-01', null, null];
        yield 'left off' => [null, null, null];
    }

    /**
     * From the date the law sets, the box is ticked and greyed out, and nothing
     * posted turns it off: the browser does not send a disabled box.
     */
    public function testOnceCompulsoryItIsTickedGreyedAndStaysOn(): void
    {
        $this->french();

        $before = $this->factory('2027-08-31 10:00')->create(EReportingSwitchType::class, null, ['data' => null]);
        self::assertArrayNotHasKey('disabled', $before->createView()->vars['attr']);

        $form = $this->factory('2027-09-01 10:00')->create(EReportingSwitchType::class, null, ['data' => null]);
        $view = $form->createView();
        self::assertTrue($view->vars['checked']);
        self::assertSame('disabled', $view->vars['attr']['disabled']);

        $form->submit(null);
        self::assertSame('2027-09-01', $form->getData());

        $kept = $this->factory('2027-09-01 10:00')->create(EReportingSwitchType::class, null, ['data' => '2027-01-15']);
        $kept->submit(null);
        self::assertSame('2027-01-15', $kept->getData());
    }

    private function factory(string $now): FormFactoryInterface
    {
        $container = self::getContainer();
        $clock = new MockClock($now);
        $entityManager = $container->get('doctrine.orm.entity_manager');
        $obligation = new EReportingObligation(
            new ReformCalendar($container->get(ReformDateRepository::class), $entityManager, $clock),
            $container->get(TaxIdentifierRepository::class),
            $container->get(CompanySelector::class),
            $entityManager,
            $clock,
        );

        return Forms::createFormFactoryBuilder()
            ->addType(new EReportingSwitchType($clock, $obligation))
            ->addTypeExtension(new CheckBoxExtension())
            ->getFormFactory();
    }

    private function french(): void
    {
        $siren = new TaxIdentifier()->setLabel(TaxIdentifierType::SIREN)->setValue('732829320');
        $siren->setCompany($this->company);
        $entityManager = self::getContainer()->get('doctrine.orm.entity_manager');
        $entityManager->persist($siren);
        $entityManager->flush();
    }
}
