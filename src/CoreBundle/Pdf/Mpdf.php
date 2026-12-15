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

namespace Augias\CoreBundle\Pdf;

use Override;
use function fclose;
use function flock;
use function fopen;

/**
 * mPDF, with one process at a time loading a font.
 *
 * The first document to use a font measures it and writes the result in
 * several files, one after the other. mPDF takes the first for the whole: a
 * document printed between two of them, right after a deployment, found the
 * metrics without the character widths and died of a division by zero.
 *
 * @see \Augias\CoreBundle\Tests\Pdf\GeneratorTest
 */
final class Mpdf extends \Mpdf\Mpdf
{
    private readonly string $fontLock;

    /**
     * @param array{tempDir: string, ...} $config
     */
    public function __construct(array $config)
    {
        // Before the parent, which loads the default font.
        $this->fontLock = self::fontLock($config['tempDir']);

        parent::__construct($config);
    }

    public static function fontLock(string $tempDir): string
    {
        return $tempDir . '/fonts.lock';
    }

    /**
     * @param string $family
     * @param string $style
     */
    #[Override]
    public function AddFont($family, $style = ''): void
    {
        $lock = fopen($this->fontLock, 'ce');

        if (false === $lock) {
            parent::AddFont($family, $style);

            return;
        }

        try {
            flock($lock, LOCK_EX);

            parent::AddFont($family, $style);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
