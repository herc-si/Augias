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

use PhpCsFixer\Fixer\Comment\HeaderCommentFixer;
use Symplify\EasyCodingStandard\Config\ECSConfig;

/*
 * File headers for the inherited files HERC SI has changed: both names, the
 * original author's first. Which files those are, see ecs-shared-files.php.
 *
 * A third config for the same reason as ecs-herc.php: HeaderCommentFixer takes
 * a single header string. Every other rule still runs from ecs.php, which
 * skips only its header check on these files. Run with the other two by
 * `composer cs` and `composer cs-fix`, and by CI.
 */

$header = <<<'EOF'
This file is part of Augias project.

(c) Pierre du Plessis <open-source@solidworx.co>
(c) HERC SI <opensource@herc-si.fr>

This source file is subject to the MIT license that is bundled
with this source code in the file LICENSE.
EOF;

/** @var list<string> $files */
$files = require __DIR__ . '/ecs-shared-files.php';

return ECSConfig::configure()
    // Never an empty list, which would lint the whole tree: with no such
    // file yet, this config checks nothing.
    ->withPaths($files !== [] ? $files : [__DIR__ . '/ecs-shared-files.php'])
    ->withConfiguredRule(HeaderCommentFixer::class, [
        'comment_type' => 'comment',
        'header' => trim($header),
        'location' => 'after_declare_strict',
        'separate' => 'both',
    ])
    ->withSkip($files !== [] ? [] : [HeaderCommentFixer::class]);
