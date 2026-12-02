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

namespace Augias\CoreBundle\Generator;

use Augias\CoreBundle\Generator\BillingIdGenerator\AutoIncrementIdGenerator;
use Augias\CoreBundle\Generator\BillingIdGenerator\IdGeneratorInterface;
use Augias\InvoiceBundle\Entity\CreditNote;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\QuoteBundle\Entity\Quote;
use Augias\SettingsBundle\SystemConfig;
use DateTimeImmutable;
use InvalidArgumentException;
use Psr\Container\ContainerExceptionInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;
use Symfony\Component\DependencyInjection\ServiceLocator;
use function str_replace;

/**
 * @see \Augias\CoreBundle\Tests\Generator\BillingIdGeneratorTest
 */
final readonly class BillingIdGenerator
{
    /**
     * Placeholders a prefix or a suffix may carry, resolved every time an id is
     * generated.
     *
     * A year has to be written this way rather than typed into the setting:
     * a literal `-2026` would still be `-2026` next January, and every document
     * of the new year would carry the old one. The convention matches the
     * `{id}` placeholder the invoice email subject already uses.
     */
    private const string YEAR_PLACEHOLDER = '{year}';

    /**
     * Each series, the document it numbers and the property holding the number.
     */
    private const array SERIES = [
        'invoice' => [Invoice::class, 'invoiceId'],
        'quote' => [Quote::class, 'quoteId'],
        'credit_note' => [CreditNote::class, 'creditNoteId'],
    ];

    /**
     * @param ServiceLocator<IdGeneratorInterface> $generators
     */
    public function __construct(
        #[AutowireLocator(IdGeneratorInterface::class)]
        private ServiceLocator $generators,
        private SystemConfig $config,
    ) {
    }

    /**
     * @param array<string, mixed> $options
     *
     * @throws ContainerExceptionInterface
     */
    public function generate(object $entity, array $options = [], ?string $strategy = null): string
    {
        $settingSection = match (true) {
            // Before Invoice: a credit note is not one, but keeping the two
            // apart is the point — they are numbered in separate series.
            $entity instanceof CreditNote => 'credit_note',
            $entity instanceof Invoice => 'invoice',
            $entity instanceof Quote => 'quote',
            default => throw new InvalidArgumentException('Invalid entity type'),
        };

        $strategy = $strategy ?: $this->config->get($settingSection . '/id_generation/strategy');

        $prefixTemplate = $this->config->get($settingSection . '/id_generation/id_prefix') ?? '';
        $suffixTemplate = $this->config->get($settingSection . '/id_generation/id_suffix') ?? '';
        $prefix = $this->resolve($prefixTemplate);
        $suffix = $this->resolve($suffixTemplate);

        // As set, `{year}` included: the sequential strategy finds the last
        // number by matching the documents against them, and has to match
        // last year's documents as well as this year's.
        $options['prefix'] = $prefixTemplate;
        $options['suffix'] = $suffixTemplate;
        // Read by the sequential strategy only: where a new series starts, and
        // how many digits a number is padded to.
        $options['first_number'] ??= $this->config->get($settingSection . '/id_generation/first_number');
        $options['digits'] ??= $this->config->get($settingSection . '/id_generation/digits');
        $options['yearly_reset'] ??= $this->config->get($settingSection . '/id_generation/yearly_reset');
        $options['year'] ??= new DateTimeImmutable()->format('Y');

        $invoiceId = $this->generators->get($strategy ?? 'auto_increment')
            ->generate($entity, $options);

        return sprintf(
            '%s%s%s',
            $prefix,
            $invoiceId,
            $suffix
        );
    }

    /**
     * The number the next document of a series would take with these settings,
     * and the last one issued — for the settings page, before anything is
     * saved, so it reads the values being typed rather than the stored ones.
     *
     * Only the sequential strategy can say which number comes next; for the
     * others `next` is null and the page shows a placeholder.
     *
     * @param 'invoice'|'quote'|'credit_note' $section
     *
     * `reset_needs_year` tells the page that starting again every year was
     * asked for without `{year}` in the number, and is not happening.
     *
     * @return array{next: string|null, last: string|null, reset_needs_year: bool}
     *
     * @throws ContainerExceptionInterface
     */
    public function preview(string $section, ?string $strategy, ?string $prefix, ?string $suffix, ?string $firstNumber, ?string $digits, ?string $yearlyReset = null): array
    {
        [$class, $field] = self::SERIES[$section] ?? throw new InvalidArgumentException('Invalid series ' . $section);

        $generator = $this->generators->get($strategy ?: 'auto_increment');

        if (! $generator instanceof AutoIncrementIdGenerator) {
            return ['next' => null, 'last' => null, 'reset_needs_year' => false];
        }

        $options = [
            'field' => $field,
            'prefix' => $prefix ?? '',
            'suffix' => $suffix ?? '',
            'first_number' => $firstNumber,
            'digits' => $digits,
            'yearly_reset' => $yearlyReset,
            'year' => new DateTimeImmutable()->format('Y'),
        ];
        $prefix = $options['prefix'];
        $suffix = $options['suffix'];

        $last = $generator->lastNumber($class, $field, $prefix, $suffix);
        $next = $generator->generate(new $class(), $options);

        return [
            'reset_needs_year' => '1' === $yearlyReset && ! AutoIncrementIdGenerator::carriesTheYear($options),
            'next' => $this->resolve($prefix) . $next . $this->resolve($suffix),
            // Shown as a count, not as the document's own number: the stored
            // one may have been padded differently.
            'last' => $last > 0 ? (string) $last : null,
        ];
    }

    /**
     * The year is the current one rather than the document's own date: the id
     * is handed to the form before the user has picked a date, so there is no
     * document date to read at that point.
     */
    private function resolve(string $affix): string
    {
        return str_replace(self::YEAR_PLACEHOLDER, new DateTimeImmutable()->format('Y'), $affix);
    }
}
