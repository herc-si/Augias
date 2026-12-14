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

namespace Augias\McpBundle\Assistant;

use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;
use InvalidArgumentException;
use function array_key_exists;
use function array_map;
use function array_pop;
use function array_shift;
use function count;
use function explode;
use function implode;
use function in_array;
use function is_array;
use function is_scalar;
use function is_string;
use function mb_strtolower;
use function mb_substr;
use function preg_match;
use function preg_replace;
use function preg_replace_callback;
use function sprintf;
use function str_contains;
use function str_replace;
use function strlen;
use function substr;
use function trim;

/**
 * The sums the assistant is asked for, done here rather than in its head:
 * a pool to line, the rolls it takes, a price from a purchase price and a
 * margin (13/12/2026: asked to work out a liner, the model was forbidden
 * any sum and gave nothing). A model reckoning by itself gets them wrong.
 *
 * Steps are named and each may use the ones before it, so the person sees
 * how the result was reached. Only arithmetic is read: numbers, + - * / ^,
 * brackets, a few functions and pi. No code is ever run.
 *
 * @see \Augias\McpBundle\Tests\Assistant\AssistantCalculatorTest
 */
final class AssistantCalculator
{
    /** The tool's name, offered with every request. */
    public const string TOOL = 'calculate';

    public const int MAX_STEPS = 30;

    private const int SCALE = 10;

    private const string PI = '3.14159265358979323846';

    private const array FUNCTIONS = ['ceil', 'floor', 'round', 'sqrt', 'min', 'max', 'abs'];

    /** The words of a step's name or a function shown in French. */
    private const array FRENCH = [
        'area' => 'surface', 'surface' => 'surface', 'width' => 'largeur', 'length' => 'longueur', 'height' => 'hauteur', 'depth' => 'profondeur',
        'roll' => 'rouleau', 'rolls' => 'rouleaux', 'per' => 'par', 'number' => 'nombre', 'count' => 'nombre',
        'pool' => 'piscine', 'floor' => 'fond', 'bottom' => 'fond', 'wall' => 'paroi', 'walls' => 'parois', 'long' => 'longues', 'short' => 'courtes', 'side' => 'côté', 'sides' => 'côtés',
        'stair' => 'escalier', 'stairs' => 'escalier', 'staircase' => 'escalier', 'step' => 'marche', 'steps' => 'marches',
        'rise' => 'hauteur de marche', 'run' => 'giron', 'tread' => 'girons', 'treads' => 'girons', 'riser' => 'contremarches', 'risers' => 'contremarches',
        'perimeter' => 'périmètre', 'water' => 'eau', 'waste' => 'chutes', 'overlap' => 'recouvrement', 'margin' => 'marge', 'markup' => 'coefficient',
        'price' => 'prix', 'cost' => 'coût', 'purchase' => 'achat', 'sale' => 'vente', 'selling' => 'vente', 'unit' => 'unitaire', 'quantity' => 'quantité',
        'needed' => 'nécessaire', 'required' => 'nécessaire', 'with' => 'avec', 'without' => 'sans', 'and' => 'et', 'of' => 'de',
    ];

    /** The functions, as the person reads them. */
    private const array FRENCH_FUNCTIONS = ['ceil' => 'arrondi au-dessus', 'floor' => 'arrondi au-dessous', 'round' => 'arrondi', 'sqrt' => 'racine'];

    /** @var list<array{0: string, 1: string}> */
    private array $tokens = [];

    private int $position = 0;

    /** @var array<string, BigDecimal> */
    private array $variables = [];

    /**
     * The tool as the model is shown it.
     *
     * @return array{type: 'function', function: array{name: string, description: string, parameters: array<string, mixed>}}
     */
    public static function definition(): array
    {
        return [
            'type' => 'function',
            'function' => [
                'name' => self::TOOL,
                'description' => 'Works out sums exactly: measurements, areas, quantities, rolls or packs needed, prices from a purchase price and a margin. Give named steps; a step may use the names of the steps before it. Numbers with a dot (1.65), operators + - * / ^, brackets, pi, and ceil(x), floor(x), round(x, decimals), sqrt(x), min(a, b…), max(a, b…), abs(x). Example: [{"name": "fond", "expression": "8 * 4"}, {"name": "rouleaux", "expression": "ceil(fond / (1.65 * 25))"}]. The steps are shown to the person under your answer: name them in French words they understand (fond, parois_longues, escalier, chutes). Use it for every sum, never reckon in your head.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'steps' => [
                            'type' => 'array',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'name' => ['type' => 'string', 'description' => 'A short name, letters, digits and _, e.g. surface_parois'],
                                    'expression' => ['type' => 'string'],
                                ],
                                'required' => ['name', 'expression'],
                            ],
                        ],
                    ],
                    'required' => ['steps'],
                ],
            ],
        ];
    }

    /**
     * The result of every step, one per line, or why it could not be
     * worked out. Never throws.
     *
     * @param array<string, mixed> $arguments
     */
    public static function run(array $arguments): string
    {
        $steps = $arguments['steps'] ?? null;

        // One expression given on its own.
        if (! is_array($steps) && is_string($arguments['expression'] ?? null)) {
            $steps = [['name' => 'resultat', 'expression' => $arguments['expression']]];
        }

        if (! is_array($steps) || $steps === []) {
            return 'Error: give steps, a list of {"name", "expression"}.';
        }

        if (count($steps) > self::MAX_STEPS) {
            return sprintf('Error: at most %d steps.', self::MAX_STEPS);
        }

        $calculator = new self();
        $lines = [];

        foreach ($steps as $index => $step) {
            $name = is_array($step) && is_string($step['name'] ?? null) ? trim($step['name']) : '';
            $expression = is_array($step) && is_scalar($step['expression'] ?? null) ? trim((string) $step['expression']) : '';
            $label = $name !== '' ? $name : 'step ' . ($index + 1);

            if ($name !== '' && preg_match('/^[\p{L}_][\p{L}\d_]*$/u', $name) !== 1) {
                return sprintf('Error in « %s »: a name is letters, digits and _, starting with a letter.', $label);
            }

            try {
                $value = $calculator->evaluate($expression);
            } catch (InvalidArgumentException | MathException $e) {
                return sprintf('%sError in « %s » (%s): %s', $lines === [] ? '' : implode("\n", $lines) . "\n", $label, $expression, $e->getMessage());
            }

            if ($name !== '') {
                $calculator->variables[mb_strtolower($name)] = $value;
            }

            $lines[] = sprintf('%s = %s = %s', $label, $expression, self::written($value));
        }

        return implode("\n", $lines);
    }

    /**
     * The steps of a worked-out result as the person reads them, under the
     * answer: « fond : 8 × 4 = 32 ». Asked to give them, the model gave a
     * bare « 80 m² » that nobody could check (14/12/2026), so they are shown
     * whatever it writes. Nothing for a result that failed.
     *
     * @return list<string>
     */
    public static function shown(string $result): array
    {
        if ($result === '' || str_contains($result, 'Error')) {
            return [];
        }

        $lines = [];

        foreach (explode("\n", $result) as $line) {
            $parts = explode(' = ', $line);

            if (count($parts) < 3) {
                continue;
            }

            $label = self::readable((string) array_shift($parts));
            $value = self::readable((string) array_pop($parts));
            $expression = self::readable(implode(' = ', $parts));

            $lines[] = $expression === $value ? sprintf('%s : %s', $label, $value) : sprintf('%s : %s = %s', $label, $expression, $value);
        }

        return $lines;
    }

    /**
     * « surface_parois * 1.5 » written « surface parois × 1,5 », and the
     * English the model names its steps in although told to use French
     * (« rise », « tread », « area_rouleau », 14/12/2026) said in French.
     */
    private static function readable(string $text): string
    {
        $text = (string) preg_replace('/(\d)\.(\d)/', '$1,$2', $text);
        $text = (string) preg_replace_callback('/(\p{L}[\p{L}\d_]*)(\s*\()?/u', static function (array $match): string {
            $called = isset($match[2]);

            if ($called && isset(self::FRENCH_FUNCTIONS[$match[1]])) {
                return self::FRENCH_FUNCTIONS[$match[1]] . '(';
            }

            $words = explode('_', $match[1]);

            return implode(' ', array_map(static fn (string $word): string => self::FRENCH[mb_strtolower($word)] ?? $word, $words)) . ($called ? $match[2] : '');
        }, $text);

        return str_replace(['*', '/'], ['×', '÷'], $text);
    }

    private function evaluate(string $expression): BigDecimal
    {
        if ($expression === '') {
            throw new InvalidArgumentException('the expression is empty.');
        }

        $this->tokens = self::tokens($expression);
        $this->position = 0;
        $value = $this->sum();

        if ($this->position < count($this->tokens)) {
            throw new InvalidArgumentException(sprintf('unexpected « %s ».', $this->tokens[$this->position][1]));
        }

        return $value;
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    private static function tokens(string $expression): array
    {
        // × and ÷ as a person writes them, the narrow spaces of « 1 250 » dropped.
        $expression = str_replace(['×', '÷', '−', "\u{202f}", "\u{a0}"], ['*', '/', '-', '', ''], $expression);
        $tokens = [];
        $offset = 0;
        $length = strlen($expression);

        while ($offset < $length) {
            if (preg_match('/\G\s+/', $expression, $match, 0, $offset) === 1) {
                $offset += strlen($match[0]);

                continue;
            }

            if (preg_match('/\G\d+(\.\d+)?|\G\.\d+/', $expression, $match, 0, $offset) === 1) {
                $tokens[] = ['number', $match[0]];
            } elseif (preg_match('/\G[\p{L}_][\p{L}\d_]*/u', $expression, $match, 0, $offset) === 1) {
                $tokens[] = ['name', mb_strtolower($match[0])];
            } elseif (preg_match('/\G[-+*\/^(),%]/', $expression, $match, 0, $offset) === 1) {
                $tokens[] = ['operator', $match[0]];
            } else {
                throw new InvalidArgumentException(sprintf('« %s » is not understood here.', mb_substr(substr($expression, $offset), 0, 10)));
            }

            $offset += strlen($match[0]);
        }

        return $tokens;
    }

    private function sum(): BigDecimal
    {
        $value = $this->product();

        while ($this->isOperator('+', '-')) {
            $operator = $this->tokens[$this->position++][1];
            $right = $this->product();
            $value = $operator === '+' ? $value->plus($right) : $value->minus($right);
        }

        return $value;
    }

    private function product(): BigDecimal
    {
        $value = $this->unary();

        while ($this->isOperator('*', '/')) {
            $operator = $this->tokens[$this->position++][1];
            $right = $this->unary();

            if ($operator === '*') {
                $value = $value->multipliedBy($right);

                continue;
            }

            if ($right->isZero()) {
                throw new InvalidArgumentException('division by zero.');
            }

            $value = self::trimmed($value->dividedBy($right, self::SCALE, RoundingMode::HalfUp));
        }

        return $value;
    }

    private function unary(): BigDecimal
    {
        if ($this->isOperator('-')) {
            ++$this->position;

            return $this->unary()->negated();
        }

        if ($this->isOperator('+')) {
            ++$this->position;

            return $this->unary();
        }

        return $this->power();
    }

    private function power(): BigDecimal
    {
        $base = $this->percent();

        if (! $this->isOperator('^')) {
            return $base;
        }

        ++$this->position;
        $exponent = $this->unary();

        if (self::isWhole($exponent) && $exponent->abs()->isLessThanOrEqualTo(100)) {
            $whole = $exponent->toInt();

            if ($whole >= 0) {
                return $base->power($whole);
            }

            if ($base->isZero()) {
                throw new InvalidArgumentException('division by zero.');
            }

            return self::trimmed(BigDecimal::one()->dividedBy($base->power(-$whole), self::SCALE, RoundingMode::HalfUp));
        }

        if ($exponent->isEqualTo('0.5')) {
            return $this->root($base);
        }

        throw new InvalidArgumentException('only a whole power up to 100 (or ^0.5) is worked out.');
    }

    /** « 20 % » for 0.20. */
    private function percent(): BigDecimal
    {
        $value = $this->atom();

        if ($this->isOperator('%')) {
            ++$this->position;

            return self::trimmed($value->dividedBy(100, self::SCALE + 2, RoundingMode::HalfUp));
        }

        return $value;
    }

    private function atom(): BigDecimal
    {
        $token = $this->tokens[$this->position] ?? null;

        if ($token === null) {
            throw new InvalidArgumentException('the expression stops too early.');
        }

        ++$this->position;

        if ($token[0] === 'number') {
            return BigDecimal::of($token[1]);
        }

        if ($token === ['operator', '(']) {
            $value = $this->sum();
            $this->expect(')');

            return $value;
        }

        if ($token[0] !== 'name') {
            throw new InvalidArgumentException(sprintf('unexpected « %s ».', $token[1]));
        }

        $name = $token[1];

        if ($this->isOperator('(')) {
            if (! in_array($name, self::FUNCTIONS, true)) {
                throw new InvalidArgumentException(sprintf('no function « %s »: %s.', $name, implode(', ', self::FUNCTIONS)));
            }

            ++$this->position;
            $arguments = [$this->sum()];

            while ($this->isOperator(',')) {
                ++$this->position;
                $arguments[] = $this->sum();
            }

            $this->expect(')');

            return $this->call($name, $arguments);
        }

        if ($name === 'pi') {
            return BigDecimal::of(self::PI);
        }

        if (array_key_exists($name, $this->variables)) {
            return $this->variables[$name];
        }

        throw new InvalidArgumentException(sprintf('« %s » is not a step before this one.', $name));
    }

    /**
     * @param non-empty-list<BigDecimal> $arguments
     */
    private function call(string $name, array $arguments): BigDecimal
    {
        $count = count($arguments);

        if (in_array($name, ['ceil', 'floor', 'sqrt', 'abs'], true) && $count !== 1) {
            throw new InvalidArgumentException(sprintf('%s takes one number.', $name));
        }

        return match ($name) {
            'ceil' => $arguments[0]->toScale(0, RoundingMode::Ceiling),
            'floor' => $arguments[0]->toScale(0, RoundingMode::Floor),
            'abs' => $arguments[0]->abs(),
            'sqrt' => $this->root($arguments[0]),
            'round' => $this->rounded($arguments),
            'min' => BigDecimal::min(...$arguments),
            default => BigDecimal::max(...$arguments),
        };
    }

    /**
     * @param non-empty-list<BigDecimal> $arguments
     */
    private function rounded(array $arguments): BigDecimal
    {
        $decimals = $arguments[1] ?? BigDecimal::zero();

        if (count($arguments) > 2 || ! self::isWhole($decimals) || $decimals->isNegative() || $decimals->isGreaterThan(self::SCALE)) {
            throw new InvalidArgumentException('round takes a number and a whole number of decimals, round(x, 2).');
        }

        return $arguments[0]->toScale($decimals->toInt(), RoundingMode::HalfUp);
    }

    private function root(BigDecimal $value): BigDecimal
    {
        if ($value->isNegative()) {
            throw new InvalidArgumentException('no square root of a negative number.');
        }

        return self::trimmed($value->sqrt(self::SCALE, RoundingMode::HalfUp));
    }

    private function expect(string $operator): void
    {
        if (! $this->isOperator($operator)) {
            throw new InvalidArgumentException(sprintf('« %s » missing.', $operator));
        }

        ++$this->position;
    }

    private function isOperator(string ...$operators): bool
    {
        $token = $this->tokens[$this->position] ?? null;

        return $token !== null && $token[0] === 'operator' && in_array($token[1], $operators, true);
    }

    private static function isWhole(BigDecimal $value): bool
    {
        return $value->strippedOfTrailingZeros()->getScale() <= 0;
    }

    private static function trimmed(BigDecimal $value): BigDecimal
    {
        return $value->strippedOfTrailingZeros();
    }

    /** At most 4 decimals shown, trailing zeros dropped. */
    private static function written(BigDecimal $value): string
    {
        return (string) $value->toScale(4, RoundingMode::HalfUp)->strippedOfTrailingZeros();
    }
}
