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

namespace Augias\McpBundle\Tests\Assistant;

use Augias\McpBundle\Assistant\ResultFitter;
use PHPUnit\Framework\TestCase;
use function array_column;
use function array_map;
use function json_decode;
use function mb_strlen;
use function mb_strpos;
use function range;
use function str_repeat;

final class ResultFitterTest extends TestCase
{
    public function testAShortResultIsGivenAsItIs(): void
    {
        self::assertSame('{"results":[{"id":1,"notes":null}],"total":1}', ResultFitter::encode(['results' => [['id' => 1, 'notes' => null]], 'total' => 1], 6000));
    }

    /**
     * The twelve drafts announced as nine (17/12/2026): all there once the
     * lines and the terms are left out, with the figures ahead.
     */
    public function testARowLosesItsDetailsBeforeTheListLosesRows(): void
    {
        $json = ResultFitter::encode([
            'results' => $this->quotes(12),
            'total' => 12,
            'totals' => [['currency' => 'EUR', 'documents' => 12, 'total' => '1 200,00 €']],
        ], 5000, 'https://example.com/quotes/');
        $result = json_decode($json, true);

        self::assertLessThanOrEqual(5000, mb_strlen($json));
        self::assertCount(12, $result['results']);
        self::assertArrayNotHasKey('incomplete', $result);
        self::assertArrayNotHasKey('lines', $result['results'][0]);
        self::assertSame('2026-12-14', $result['results'][0]['created']);
        self::assertLessThan(mb_strpos($json, '"results"'), mb_strpos($json, '"totals"'));
    }

    public function testAListThatStillDoesNotFitSaysHowManyThereAre(): void
    {
        $json = ResultFitter::encode(['results' => $this->quotes(60), 'count' => 60, 'total' => 75], 5000, 'https://example.com/quotes/');
        $result = json_decode($json, true);
        $given = count($result['results']);

        self::assertLessThanOrEqual(5000, mb_strlen($json));
        self::assertGreaterThan(15, $given);
        self::assertSame(range(1, $given), array_column($result['results'], 'quote_number'), 'The first ones, whole.');
        self::assertSame(75, $result['total']);
        self::assertSame($given, $result['count']);
        self::assertStringStartsWith('Only ' . $given . ' of 75 rows', $result['incomplete']);
        self::assertStringEndsWith('https://example.com/quotes/', $result['incomplete']);
    }

    public function testFewerRowsAskedForThanThereAreIsSaidToo(): void
    {
        $result = json_decode(ResultFitter::encode(['results' => [['id' => 1]], 'total' => 40], 6000), true);

        self::assertStringStartsWith('Only 1 of 40 rows', $result['incomplete']);
    }

    /**
     * A report: the sums come after the long list, and one level down.
     */
    public function testTheFiguresOfAReportAreKept(): void
    {
        $json = ResultFitter::encode(['year' => 2026, 'by_currency' => ['EUR' => [
            'clients' => array_map(static fn (int $i): array => ['client' => 'Client ' . $i, 'net' => '100,00 €'], range(1, 200)),
            'net' => '20 000,00 €',
        ]]], 2000);
        $table = json_decode($json, true)['by_currency']['EUR'];

        self::assertLessThanOrEqual(2000, mb_strlen($json));
        self::assertSame('20 000,00 €', $table['net']);
        self::assertSame(200, $table['clients_in_all']);
        self::assertStringStartsWith('Only ' . count($table['clients']) . ' of 200 rows', $table['clients_incomplete']);
    }

    /**
     * One record: nothing of it is a row to leave out, its lines are kept.
     */
    public function testARecordTooLongIsLeftToBeCut(): void
    {
        $json = ResultFitter::encode(['id' => 1, 'terms' => str_repeat('a', 300), 'lines' => [['description' => 'Pose']]], 100);

        self::assertStringContainsString('Pose', $json);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function quotes(int $count): array
    {
        return array_map(static fn (int $i): array => [
            'id' => '01a28327-e9bc-a656-fa43-77de839c4084',
            'quote_number' => $i,
            'client' => ['id' => '01a28327-e9bc-a656-fa43-77de839c4084', 'name' => 'Client ' . $i],
            'total' => '100,00 €',
            'due' => null,
            'created' => '2026-12-14T12:25:01+00:00',
            'terms' => str_repeat('Conditions. ', 20),
            'lines' => [['description' => 'Formation', 'total' => '100,00 €']],
        ], range(1, $count));
    }
}
