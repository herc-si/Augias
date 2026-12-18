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

namespace Augias\InvoiceBundle\Tests\DTO;

use Augias\InvoiceBundle\DTO\CreditNoteFormDTO;
use Augias\InvoiceBundle\Entity\Invoice;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

/**
 * A credit note says what it corrects: an invoice, or the period of the
 * invoices a global rebate covers (BOI-TVA-DECLA-30-20-20-20).
 */
#[CoversClass(CreditNoteFormDTO::class)]
final class CreditNoteFormDTOTest extends TestCase
{
    public function testAnInvoiceIsEnough(): void
    {
        $dto = new CreditNoteFormDTO();
        $dto->creditedInvoice = new Invoice();

        self::assertSame([], $this->periodViolations($dto));
    }

    public function testWithoutAnInvoiceThePeriodIsRequired(): void
    {
        self::assertSame(
            ['creditedPeriodStart' => 'credit_note.period.required', 'creditedPeriodEnd' => 'credit_note.period.required'],
            $this->periodViolations(new CreditNoteFormDTO()),
        );
    }

    public function testThePeriodEndsAfterItStarts(): void
    {
        $dto = new CreditNoteFormDTO();
        $dto->creditedPeriodStart = new DateTimeImmutable('2026-12-31');
        $dto->creditedPeriodEnd = new DateTimeImmutable('2026-01-01');

        self::assertSame(['creditedPeriodEnd' => 'credit_note.period.order'], $this->periodViolations($dto));

        $dto->creditedPeriodEnd = new DateTimeImmutable('2026-12-31');

        self::assertSame([], $this->periodViolations($dto));
    }

    /**
     * @return array<string, string>
     */
    private function periodViolations(CreditNoteFormDTO $dto): array
    {
        $violations = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator()->validate($dto);

        $found = [];

        foreach ($violations as $violation) {
            if (str_starts_with($violation->getPropertyPath(), 'creditedPeriod')) {
                $found[$violation->getPropertyPath()] = (string) $violation->getMessageTemplate();
            }
        }

        return $found;
    }
}
