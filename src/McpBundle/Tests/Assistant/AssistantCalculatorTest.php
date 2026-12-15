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

use Augias\McpBundle\Assistant\AssistantCalculator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The sums the assistant is asked for are worked out here, exactly, and
 * nothing but arithmetic is read (13/12/2026: a liner for a pool, the rolls
 * it takes, the price to ask).
 */
#[CoversClass(AssistantCalculator::class)]
final class AssistantCalculatorTest extends TestCase
{
    public function testAPoolLinerIsWorkedOutStepByStep(): void
    {
        $result = AssistantCalculator::run(['steps' => [
            ['name' => 'fond', 'expression' => '8 * 4'],
            ['name' => 'parois', 'expression' => '2 * (8 + 4) * (1.2 + 1.8) / 2'],
            ['name' => 'surface', 'expression' => '(fond + parois) * 1.1'],
            ['name' => 'rouleaux', 'expression' => 'ceil(surface / (1.65 * 25))'],
            ['name' => 'achat', 'expression' => 'rouleaux * 600'],
            ['name' => 'vente', 'expression' => 'round(achat * 1.4, 2)'],
        ]]);

        self::assertSame(
            "fond = 8 * 4 = 32\n"
            . "parois = 2 * (8 + 4) * (1.2 + 1.8) / 2 = 36\n"
            . "surface = (fond + parois) * 1.1 = 74.8\n"
            . "rouleaux = ceil(surface / (1.65 * 25)) = 2\n"
            . "achat = rouleaux * 600 = 1200\n"
            . 'vente = round(achat * 1.4, 2) = 1680',
            $result,
        );
    }

    public function testTheStepsAreWrittenForThePerson(): void
    {
        $result = AssistantCalculator::run(['steps' => [
            ['name' => 'largeur', 'expression' => '1.25'],
            ['name' => 'parois_longues', 'expression' => '2 * 8 * 1.5'],
            ['name' => 'rouleaux', 'expression' => 'ceil(parois_longues / (largeur * 60))'],
        ]]);

        self::assertSame([
            'largeur : 1,25',
            'parois longues : 2 × 8 × 1,5 = 24',
            'rouleaux : arrondi au-dessus(parois longues ÷ (largeur × 60)) = 1',
        ], AssistantCalculator::shown($result));
        self::assertSame([], AssistantCalculator::shown(AssistantCalculator::run(['steps' => [['name' => 'a', 'expression' => '1 +']]])));
    }

    /**
     * Told to name its steps in French, the model still wrote « rise »,
     * « escalier_tread », « area_rouleau » (14/12/2026).
     */
    public function testEnglishStepNamesAreShownInFrench(): void
    {
        $result = AssistantCalculator::run(['steps' => [
            ['name' => 'rise', 'expression' => '1.5 / 4'],
            ['name' => 'escalier_tread', 'expression' => '4 * rise * 1'],
            ['name' => 'area_rouleau', 'expression' => '1.65 * 25'],
            ['name' => 'floor', 'expression' => '8 * 4'],
            ['name' => 'rolls', 'expression' => 'ceil(floor / area_rouleau) + floor(0.5) + round(0.25, 1)'],
        ]]);

        self::assertSame([
            'hauteur de marche : 1,5 ÷ 4 = 0,375',
            'escalier girons : 4 × hauteur de marche × 1 = 1,5',
            'surface rouleau : 1,65 × 25 = 41,25',
            'fond : 8 × 4 = 32',
            'rouleaux : arrondi au-dessus(fond ÷ surface rouleau) + arrondi au-dessous(0,5) + arrondi(0,25, 1) = 1,3',
        ], AssistantCalculator::shown($result));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function expressions(): iterable
    {
        yield 'precedence' => ['2 + 3 * 4', '14'];
        yield 'brackets' => ['(2 + 3) * 4', '20'];
        yield 'no float error' => ['0.1 + 0.2', '0.3'];
        yield 'division' => ['10 / 4', '2.5'];
        yield 'shown to 4 decimals' => ['1 / 3', '0.3333'];
        yield 'power' => ['2 ^ 10', '1024'];
        yield 'negative power' => ['2 ^ -2', '0.25'];
        yield 'unary minus' => ['-3 + 5', '2'];
        yield 'percent' => ['250 * 20%', '50'];
        yield 'round pool' => ['round(pi * 2 ^ 2, 2)', '12.57'];
        yield 'square root' => ['sqrt(16)', '4'];
        yield 'floor' => ['floor(2.9)', '2'];
        yield 'min and max' => ['max(1, 3, 2) - min(4, 5)', '-1'];
        yield 'written as a person does' => ['3 × 4 ÷ 2', '6'];
    }

    #[DataProvider('expressions')]
    public function testAnExpressionIsWorkedOutExactly(string $expression, string $expected): void
    {
        self::assertSame('x = ' . $expression . ' = ' . $expected, AssistantCalculator::run(['steps' => [['name' => 'x', 'expression' => $expression]]]));
    }

    public function testOneExpressionMayBeGivenAlone(): void
    {
        self::assertSame('resultat = 6 * 7 = 42', AssistantCalculator::run(['expression' => '6 * 7']));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refused(): iterable
    {
        yield 'division by zero' => ['1 / 0', 'division by zero'];
        yield 'code' => ['system("ls")', 'not understood'];
        yield 'unknown function' => ['exec(1)', 'no function « exec »'];
        yield 'unknown name' => ['largeur * 2', '« largeur » is not a step before this one'];
        yield 'unfinished' => ['2 +', 'stops too early'];
        yield 'unclosed' => ['(2 + 3', '« ) » missing'];
        yield 'huge power' => ['10 ^ 1000', 'whole power up to 100'];
    }

    #[DataProvider('refused')]
    public function testWhatIsNotArithmeticIsRefused(string $expression, string $reason): void
    {
        $result = AssistantCalculator::run(['steps' => [['name' => 'x', 'expression' => $expression]]]);

        self::assertStringContainsString('Error', $result);
        self::assertStringContainsString($reason, $result);
    }

    public function testTheStepsBeforeAnErrorAreKept(): void
    {
        $result = AssistantCalculator::run(['steps' => [
            ['name' => 'a', 'expression' => '2 * 3'],
            ['name' => 'b', 'expression' => 'a / 0'],
        ]]);

        self::assertStringStartsWith("a = 2 * 3 = 6\nError in « b »", $result);
    }

    public function testStepsAreAskedFor(): void
    {
        self::assertStringStartsWith('Error', AssistantCalculator::run([]));
        self::assertStringStartsWith('Error', AssistantCalculator::run(['steps' => [['name' => '1abc', 'expression' => '1']]]));
    }
}
