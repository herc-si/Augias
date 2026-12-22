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

namespace Augias\CoreBundle\Tests\Functional;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Finder\Finder;
use Twig\Environment;
use function array_filter;
use function array_values;
use function str_contains;

/**
 * The browser tab of a form had no title, and an apostrophe showed its code in
 * the others' (recette, 22/12/2026).
 */
#[CoversNothing]
#[Group('functional')]
final class PageTitleTest extends KernelTestCase
{
    public function testAnApostropheIsNotEscapedTwice(): void
    {
        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        $title = $twig->createTemplate(<<<'TWIG'
            {% extends '@AugiasCore/Layout/base.html.twig' %}
            {% block title %}<svg></svg>&nbsp;{{ heading }}{% endblock %}
            TWIG)->renderBlock('page_title', ['heading' => "Reprendre l'historique <b>"]);

        self::assertSame('Reprendre l&#039;historique &lt;b&gt;', $title);
    }

    public function testEveryPageGivesItsTabATitle(): void
    {
        $untitled = [];

        foreach (new Finder()->files()->in(__DIR__ . '/../../..')->path('Resources/views')->name('*.html.twig')->contains('@AugiasCore/Layout/default') as $file) {
            $source = $file->getContents();

            // A layout leaves it to the pages that extend it.
            if (! str_contains($source, '{% block title %}') && ! str_contains($source, '{% block page_title') && ! str_contains($file->getRelativePathname(), 'Layout/')) {
                $untitled[] = $file->getRelativePathname();
            }
        }

        self::assertSame([], array_values(array_filter($untitled)), 'Give these pages a "page_title" block.');
    }
}
