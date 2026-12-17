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

namespace Augias\McpBundle\Documentation;

use Transliterator;
use function array_column;
use function array_filter;
use function array_keys;
use function array_map;
use function array_merge;
use function array_slice;
use function array_sum;
use function array_unique;
use function count;
use function in_array;
use function log;
use function max;
use function preg_split;
use function str_ends_with;
use function strlen;
use function substr;
use function usort;

/**
 * Finds the sections of the documentation that answer a question, by its
 * words (BM25): with some seven hundred short sections and a model that puts
 * the question in the documentation's own words, no embeddings to compute, no
 * service to run and nothing sent out (17/12/2026).
 *
 * @see \Augias\McpBundle\Tests\Documentation\DocumentationSearchTest
 */
final class DocumentationSearch
{
    public const int LIMIT = 4;

    /**
     * How much of the question, rare words counting more, a section must
     * hold. Below it the question is about something else: better nothing
     * than a page that happens to share a word.
     */
    private const float MIN_COVERAGE = 0.6;

    /** A word of the heading says more than one of the text. */
    private const int HEADING = 4;

    private const int PAGE = 2;

    private const float K1 = 1.2;

    private const float B = 0.5;

    private const array STOPWORDS = [
        'au', 'aux', 'avec', 'ce', 'ces', 'cet', 'cette', 'comment', 'dans', 'de', 'des', 'du', 'elle', 'en', 'est', 'et', 'etre', 'faire', 'fait', 'faut', 'il', 'ils', 'je', 'la', 'le', 'les', 'leur', 'ma', 'mes', 'mon', 'me', 'ne', 'nos', 'notre', 'nous', 'on', 'ou', 'par', 'pas', 'peut', 'peux', 'pour', 'pourquoi', 'puis', 'qu', 'quand', 'que', 'quel', 'quelle', 'quelles', 'quels', 'qui', 'quoi', 'sa', 'sans', 'se', 'ses', 'si', 'son', 'sont', 'sur', 'ta', 'te', 'tes', 'ton', 'tu', 'un', 'une', 'veux', 'vos', 'votre', 'vous', 'augias',
        'an', 'and', 'are', 'can', 'do', 'does', 'for', 'how', 'in', 'is', 'it', 'my', 'of', 'the', 'to', 'what', 'where', 'why', 'with', 'you', 'your',
    ];

    /** People's words, and the documentation's for the same thing. */
    private const array SYNONYMS = [
        'abonnement' => ['offre'],
        'annuler' => ['avoir'],
        'collaborateur' => ['membre', 'equipe'],
        'comptable' => ['role'],
        'effacer' => ['supprimer'],
        'forfait' => ['offre'],
        'mail' => ['courriel'],
        'email' => ['mail'],
        'partiel' => ['partie'],
        'payer' => ['paiement'],
        'payee' => ['paiement'],
        'rembourser' => ['remboursement', 'avoir'],
        'salarie' => ['membre', 'equipe'],
        'telephone' => ['mobile'],
    ];

    /** @var array<string, list<array{section: DocumentationSection, words: array<string, int>, length: int}>> */
    private array $index = [];

    public function __construct(
        private readonly DocumentationPages $pages,
    ) {
    }

    /**
     * @return list<DocumentationSection> the best first, none when the documentation does not speak of it
     */
    public function search(string $question, string $language = 'fr', int $limit = self::LIMIT): array
    {
        $index = $this->index[$language] ??= $this->build($language);
        $terms = $this->terms($question);

        if ($index === [] || $terms === []) {
            return [];
        }

        $weights = [];
        $count = count($index);
        $average = max(1, array_sum(array_column($index, 'length')) / $count);

        foreach (array_unique([...array_keys($terms), ...array_merge(...array_values($terms))]) as $word) {
            $holding = count(array_filter($index, static fn (array $entry): bool => isset($entry['words'][$word])));
            $weights[$word] = log(1 + ($count - $holding + 0.5) / ($holding + 0.5));
        }

        // A word the documentation never uses weighs the most: « la recette de la tarte » is not about the receipts book.
        $asked = array_sum(array_map(static fn (string $term): float => $weights[$term], array_keys($terms)));
        $hits = [];

        foreach ($index as $position => $entry) {
            $score = 0.0;
            $covered = 0.0;

            foreach ($terms as $term => $synonyms) {
                $best = $this->score($entry, $term, $weights[$term], $average);

                foreach ($synonyms as $synonym) {
                    $best = max($best, 0.7 * $this->score($entry, $synonym, $weights[$synonym], $average));
                }

                $score += $best;
                $covered += $best > 0 ? $weights[$term] : 0;
            }

            if ($covered >= self::MIN_COVERAGE * $asked) {
                // A section that holds the whole question beats one that repeats half of it.
                $hits[] = ['section' => $entry['section'], 'score' => $score * $covered / $asked, 'position' => $position];
            }
        }

        usort($hits, static fn (array $a, array $b): int => [$b['score'], $a['position']] <=> [$a['score'], $b['position']]);

        return array_column(array_slice($hits, 0, max(1, $limit)), 'section');
    }

    /**
     * @param array{section: DocumentationSection, words: array<string, int>, length: int} $entry
     */
    private function score(array $entry, string $word, float $weight, float $average): float
    {
        $frequency = $entry['words'][$word] ?? 0;

        return $weight * $frequency * (self::K1 + 1) / ($frequency + self::K1 * (1 - self::B + self::B * $entry['length'] / $average));
    }

    /**
     * The words of the question, each with the others that say the same.
     *
     * @return array<string, list<string>>
     */
    private function terms(string $question): array
    {
        $synonyms = [];

        foreach (self::SYNONYMS as $word => $others) {
            $synonyms[self::stem($word)] = array_map(self::stem(...), $others);
        }

        $terms = [];

        foreach (self::words($question) as $word) {
            $terms[$word] = $synonyms[$word] ?? [];
        }

        return $terms;
    }

    /**
     * @return list<array{section: DocumentationSection, words: array<string, int>, length: int}>
     */
    private function build(string $language): array
    {
        $index = [];

        foreach ($this->pages->sections($language) as $section) {
            $words = [];
            $text = self::words($section->text . ' ' . $section->description);

            foreach ([[self::HEADING, self::words($section->heading)], [self::PAGE, self::words($section->page)], [1, $text]] as [$weight, $found]) {
                foreach ($found as $word) {
                    $words[$word] = ($words[$word] ?? 0) + $weight;
                }
            }

            $index[] = ['section' => $section, 'words' => $words, 'length' => count($text)];
        }

        return $index;
    }

    /**
     * @return list<string>
     */
    private static function words(string $text): array
    {
        // Made once: it is most of the time the index takes.
        static $transliterator = null;
        $transliterator ??= Transliterator::create('Any-Latin; Latin-ASCII; Lower()');
        $text = (string) $transliterator?->transliterate($text);
        // « e-facture », « e-mail »: one word, written with or without the dash.
        $text = (string) preg_replace('/\be-(?=[a-z])/', 'e', $text);
        $words = [];

        foreach (preg_split('/[^a-z0-9]+/', $text, -1, \PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            if (strlen($word) >= 2 && ! in_array($word, self::STOPWORDS, true)) {
                $words[] = self::stem($word);
            }
        }

        return $words;
    }

    /**
     * Roughly the root of a French (or English) word, so that « facturer »,
     * « factures » and « facturation » are the same one.
     */
    private static function stem(string $word): string
    {
        if (strlen($word) >= 5 && (str_ends_with($word, 's') || str_ends_with($word, 'x'))) {
            $word = substr($word, 0, -1);
        }

        foreach (['issement', 'ation', 'ement', 'ing', 'ant', 'ent', 'ee', 'er', 'ez', 'ed', 'e'] as $suffix) {
            if (str_ends_with($word, $suffix) && strlen($word) - strlen($suffix) >= 4) {
                return substr($word, 0, -strlen($suffix));
            }
        }

        return $word;
    }
}
