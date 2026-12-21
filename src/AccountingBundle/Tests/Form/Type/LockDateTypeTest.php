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

namespace Augias\AccountingBundle\Tests\Form\Type;

use Augias\AccountingBundle\AccountingSettings;
use Augias\AccountingBundle\Enum\PeriodType;
use Augias\AccountingBundle\Form\Type\LockDateType;
use Augias\AccountingBundle\Service\AccountingProfileProvider;
use Augias\CoreBundle\Test\Traits\DoctrineTestTrait;
use Augias\SettingsBundle\SystemConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\FormFactoryBuilder;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\PreloadedExtension;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Set to 31/12/2026 in December 2026, read as the end of the year, the lock
 * date shut the quarter being kept (préprod, 21/12/2026). Only a period that
 * has ended can be shut.
 */
#[CoversClass(LockDateType::class)]
final class LockDateTypeTest extends KernelTestCase
{
    use DoctrineTestTrait;

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function latest(): iterable
    {
        // periodicity, today => the latest date that may be set
        yield 'quarterly, in December' => [PeriodType::Quarter->value, '2026-12-21', '2026-09-30'];
        yield 'quarterly, on the first day of a quarter' => [PeriodType::Quarter->value, '2027-01-01', '2026-12-31'];
        yield 'monthly' => [PeriodType::Month->value, '2026-12-21', '2026-11-30'];
    }

    #[DataProvider('latest')]
    public function testOnlyAPeriodThatHasEndedCanBeShut(string $periodicity, string $today, string $latest): void
    {
        $this->config()->set(AccountingSettings::DECLARATION_PERIODICITY, $periodicity);

        self::assertSame($latest, $this->type($today)->latestAllowed()->format('Y-m-d'));
    }

    public function testTheEndOfAYearNotYetEndedIsRefused(): void
    {
        $this->config()->set(AccountingSettings::DECLARATION_PERIODICITY, PeriodType::Quarter->value);
        $forms = $this->forms('2026-12-21');

        $refused = $forms->create(LockDateType::class);
        $refused->submit('2026-12-31');
        self::assertFalse($refused->isValid());
        self::assertStringContainsString('30/09/2026', (string) $refused->getErrors()->current()->getMessage());

        $accepted = $forms->create(LockDateType::class);
        $accepted->submit('2026-09-30');
        self::assertTrue($accepted->isValid());
        self::assertSame('2026-09-30', $accepted->getData());

        $empty = $forms->create(LockDateType::class);
        $empty->submit('');
        self::assertTrue($empty->isValid(), 'It is optional.');
    }

    private function type(string $today): LockDateType
    {
        $profiles = self::getContainer()->get(AccountingProfileProvider::class);
        self::assertInstanceOf(AccountingProfileProvider::class, $profiles);

        return new LockDateType($profiles, new MockClock($today . ' 10:00:00'));
    }

    private function forms(string $today): FormFactoryInterface
    {
        $validator = self::getContainer()->get(ValidatorInterface::class);
        self::assertInstanceOf(ValidatorInterface::class, $validator);

        return new FormFactoryBuilder()
            ->addExtension(new ValidatorExtension($validator))
            ->addExtension(new PreloadedExtension([$this->type($today)], []))
            ->getFormFactory();
    }

    private function config(): SystemConfig
    {
        $config = self::getContainer()->get(SystemConfig::class);
        self::assertInstanceOf(SystemConfig::class, $config);

        return $config;
    }
}
