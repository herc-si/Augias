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

namespace Augias\CoreBundle\Generator\BillingIdGenerator;

use const PHP_INT_MAX;
use const STR_PAD_LEFT;
use DateTimeImmutable;
use Doctrine\ORM\EntityManager;
use Doctrine\Persistence\ManagerRegistry;
use function assert;
use function ctype_digit;
use function is_int;
use function is_string;
use function max;
use function min;
use function preg_match;
use function preg_quote;
use function str_contains;
use function str_pad;
use function str_replace;
use function trim;

/**
 * Numbers invoices, quotes and credit notes in one unbroken ascending run.
 *
 * The only way documents are numbered. Random numbers, timestamps, uuids and
 * ulids used to be offered too, inherited from SolidInvoice: none of them is
 * the continuous, chronological series French law asks of an invoice, and no
 * company used them (02/12/2026).
 *
 * @see \Augias\CoreBundle\Tests\Generator\BillingIdGenerator\AutoIncrementIdGeneratorTest
 */
final readonly class AutoIncrementIdGenerator
{
    /**
     * Wide enough for any series a small business keeps, narrow enough that a
     * typo does not print a number forty digits long.
     */
    public const int MAX_DIGITS = 10;

    private const string YEAR_PLACEHOLDER = '{year}';

    public function __construct(
        private ManagerRegistry $registry
    ) {
    }

    /**
     * The next number, padded with zeros to the width asked for.
     *
     * Options: `field` (the property holding the number), `prefix` and
     * `suffix` (as the settings hold them, `{year}` included — a resolved
     * year would only match this year's documents and start the series again
     * every January), `first_number` (where a new series starts, to carry on
     * the series of another software), `digits` (the least number of digits,
     * 4 giving 0001), `yearly_reset` (start again at 1 every year) and `year`
     * (the year the number is given in, the current one by default).
     *
     * The first number is read only while the series is empty. Once a number
     * has been issued the next one follows it, whatever the setting says now:
     * French law asks for one continuous series, so it can neither go back
     * under an issued number nor jump ahead and leave a gap.
     *
     * Starting again every year is allowed as long as the year is part of
     * the number, which keeps FACT-0001-2026 and FACT-0001-2027 apart. Without
     * `{year}` in the prefix or the suffix the two would be the same number,
     * so the series carries on instead.
     *
     * @param array<string, mixed> $options
     */
    public function generate(object $entity, array $options): string
    {
        $class = $entity::class;
        $field = (string) $options['field'];
        $prefix = (string) ($options['prefix'] ?? '');
        $suffix = (string) ($options['suffix'] ?? '');

        if (self::resetsYearly($options)) {
            $year = (string) ($options['year'] ?? new DateTimeImmutable()->format('Y'));
            $last = $this->lastNumber($class, $field, $prefix, $suffix, $year);
            // A year with no number yet: 1, unless nothing at all has been
            // numbered, in which case the series starts where it was asked to.
            $next = match (true) {
                $last > 0 => $last + 1,
                $this->lastNumber($class, $field, $prefix, $suffix) > 0 => 1,
                default => self::positive($options['first_number'] ?? null, 1, PHP_INT_MAX),
            };
        } else {
            $last = $this->lastNumber($class, $field, $prefix, $suffix);
            $next = $last > 0 ? $last + 1 : self::positive($options['first_number'] ?? null, 1, PHP_INT_MAX);
        }

        return str_pad((string) $next, self::positive($options['digits'] ?? null, 1, self::MAX_DIGITS), '0', STR_PAD_LEFT);
    }

    /**
     * Whether these options start the series again every year: asked for, and
     * possible because the year is part of the number.
     *
     * @param array<string, mixed> $options
     */
    public static function resetsYearly(array $options): bool
    {
        $asked = $options['yearly_reset'] ?? false;

        return (true === $asked || '1' === $asked) && self::carriesTheYear($options);
    }

    /**
     * @param array<string, mixed> $options
     */
    public static function carriesTheYear(array $options): bool
    {
        return str_contains((string) ($options['prefix'] ?? ''), self::YEAR_PLACEHOLDER)
            || str_contains((string) ($options['suffix'] ?? ''), self::YEAR_PLACEHOLDER);
    }

    /**
     * The highest number issued in the series, 0 when none has been.
     *
     * Only a number written between this prefix and this suffix counts, with
     * `{year}` standing for any year: FACT-0143-2026 carries the series on into
     * 2027, while a quote's DEV-0051-2026 or a number from before the prefix
     * was changed says nothing about it. The affixes used to be cut off by
     * their length alone, and DEV-0051-2026 read against `DEV-{year}-` gave
     * 2026 (02/12/2026).
     *
     * Given a year, only the numbers of that year count: the series of a
     * company that starts again every January.
     *
     * @param class-string $class
     */
    public function lastNumber(string $class, string $field, string $prefix, string $suffix, ?string $year = null): int
    {
        $em = $this->registry->getManagerForClass($class);
        assert($em instanceof EntityManager);

        $filters = $em->getFilters();

        $filters->disable('archivable');

        try {
            /** @var list<string|null> $ids */
            $ids = $this->registry
                ->getRepository($class)
                ->createQueryBuilder('e')
                ->select('e.' . $field)
                ->getQuery()
                ->getSingleColumnResult();
        } finally {
            $filters->enable('archivable');
        }

        // Read here rather than cut and cast in SQL: a number from before the
        // prefix was set, shorter than it or not a number once cut, made
        // PostgreSQL refuse the whole query (negative substring length,
        // invalid numeric input) and creating a quote a 500 — preprod,
        // 06/10/2026. Such a number says nothing about the next one.
        $pattern = '/^' . self::affixPattern($prefix, $year) . '(\\d+)' . self::affixPattern($suffix, $year) . '$/D';
        $lastId = 0;

        foreach ($ids as $id) {
            if (1 === preg_match($pattern, (string) $id, $match)) {
                $lastId = max($lastId, (int) $match[1]);
            }
        }

        return $lastId;
    }

    /**
     * `{year}` matches a year of this century rather than any four digits:
     * DEV-0051-2026 would otherwise read, against `DEV-{year}-`, as the year
     * 0051 followed by number 2026.
     */
    private static function affixPattern(string $affix, ?string $year): string
    {
        return str_replace(
            preg_quote(self::YEAR_PLACEHOLDER, '/'),
            null === $year ? '20\\d{2}' : preg_quote($year, '/'),
            preg_quote($affix, '/'),
        );
    }

    /**
     * A setting read as a whole number within bounds: settings are stored as
     * text, and a blank or a typo must not number a document 0 or -3.
     */
    private static function positive(mixed $value, int $default, int $max): int
    {
        if (is_int($value)) {
            $value = (string) $value;
        }

        if (! is_string($value) || ! ctype_digit($value = trim($value)) || (int) $value < 1) {
            return $default;
        }

        return min((int) $value, $max);
    }
}
