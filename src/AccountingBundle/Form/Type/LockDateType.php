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

namespace Augias\AccountingBundle\Form\Type;

use Augias\AccountingBundle\Service\AccountingProfileProvider;
use DateTimeImmutable;
use Override;
use Psr\Clock\ClockInterface;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Throwable;
use function is_string;
use function trim;

/**
 * The date up to which the books may no longer be corrected.
 *
 * Never past the last period that has ended: a period still running, or one
 * to come, is not shut — set to 31/12/2026 in December 2026, read as the end
 * of the year, it shut the quarter being kept (préprod, 21/12/2026).
 *
 * @see \Augias\AccountingBundle\Tests\Form\Type\LockDateTypeTest
 *
 * @extends AbstractType<string|null>
 */
final class LockDateType extends AbstractType
{
    public function __construct(
        private readonly AccountingProfileProvider $profiles,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * The end of the last period that has ended: the day before the one
     * running today starts.
     */
    public function latestAllowed(): DateTimeImmutable
    {
        $profile = $this->profiles->forCompany();
        $today = DateTimeImmutable::createFromInterface($this->clock->now())->setTime(0, 0);

        return $profile->declarationPeriodicity->startOf($today, $profile->fiscalYearStartMonth)->modify('-1 day');
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            // Settings round-trip as plain strings.
            'input' => 'string',
            'widget' => 'single_text',
            'required' => false,
            'constraints' => [
                new Callback(function (mixed $value, ExecutionContextInterface $context): void {
                    if (! is_string($value) || trim($value) === '') {
                        return;
                    }

                    try {
                        $date = new DateTimeImmutable($value)->setTime(0, 0);
                    } catch (Throwable) {
                        return;
                    }

                    $latest = $this->latestAllowed();

                    if ($date > $latest) {
                        $context->buildViolation('accounting.lock_date.after_last_period')
                            ->setParameter('%date%', $latest->format('d/m/Y'))
                            ->addViolation();
                    }
                }),
            ],
        ]);
    }

    #[Override]
    public function getParent(): string
    {
        return DateType::class;
    }
}
