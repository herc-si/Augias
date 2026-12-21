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

namespace Augias\CoreBundle\Tests\Pdf;

use Augias\CoreBundle\Pdf\Generator;
use Augias\CoreBundle\Pdf\Mpdf;
use Composer\Autoload\ClassLoader;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery as M;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use ReflectionClass;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

final class GeneratorTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    public function testGenerate(): void
    {
        $logger = M::mock(LoggerInterface::class);

        $logger->expects('debug')
            ->times(5)
            ->withAnyArgs();

        $generator = new Generator(sys_get_temp_dir(), $logger);
        $output = $generator->generate('<body>Hello World</body>');
        self::assertStringStartsWith('%PDF-', $output);
    }

    /**
     * Several processes print their first document on an empty cache, as
     * after a deployment: none may fail because another created the
     * temporary directory first.
     */
    public function testProcessesPrintingAtOnceOnAnEmptyCache(): void
    {
        $cacheDir = sys_get_temp_dir() . '/augias_pdf_race_' . bin2hex(random_bytes(6));
        $script = <<<'PHP'
            require $argv[1];
            class_exists(Mpdf\Mpdf::class);
            class_exists(Mpdf\Cache::class);
            $generator = new Augias\CoreBundle\Pdf\Generator($argv[2], new Psr\Log\NullLogger());
            while (microtime(true) < (float) $argv[3]) {
                usleep(50);
            }
            echo substr($generator->generate('<body>Hello World</body>'), 0, 5);
            PHP;

        $autoload = dirname(new ReflectionClass(ClassLoader::class)->getFileName(), 2) . '/autoload.php';
        $start = (string) (microtime(true) + 1.5);
        $processes = [];

        try {
            for ($i = 0; $i < 8; ++$i) {
                $process = new Process([PHP_BINARY, '-d', 'display_errors=stderr', '-r', $script, '--', $autoload, $cacheDir, $start]);
                $process->start();
                $processes[] = $process;
            }

            foreach ($processes as $process) {
                $process->wait();
                self::assertSame('%PDF-', $process->getOutput(), $process->getErrorOutput());
            }
        } finally {
            new Filesystem()->remove($cacheDir);
        }
    }

    /**
     * The default font's files are written one after the other: a document
     * printed in between waits for the last one, instead of taking the
     * metrics without the character widths.
     */
    public function testWaitsForAFontAnotherProcessIsMeasuring(): void
    {
        $cacheDir = sys_get_temp_dir() . '/augias_pdf_font_' . bin2hex(random_bytes(6));

        try {
            new Generator($cacheDir, new NullLogger())->generate('<body>Hello World</body>');

            $widths = glob($cacheDir . '/pdf/mpdf/ttfontdata/*.cw.dat');
            self::assertIsArray($widths);
            self::assertNotEmpty($widths);

            // As another process leaves them, halfway through.
            foreach ($widths as $file) {
                rename($file, $file . '.later');
            }

            $lock = fopen(Mpdf::fontLock($cacheDir . '/pdf'), 'ce');
            self::assertIsResource($lock);
            flock($lock, LOCK_EX);

            $script = <<<'PHP'
                require $argv[1];
                echo 'ready';
                echo substr(new Augias\CoreBundle\Pdf\Generator($argv[2], new Psr\Log\NullLogger())->generate('<body>Hello World</body>'), 0, 5);
                PHP;
            $autoload = dirname(new ReflectionClass(ClassLoader::class)->getFileName(), 2) . '/autoload.php';
            $process = new Process([PHP_BINARY, '-d', 'display_errors=stderr', '-r', $script, '--', $autoload, $cacheDir]);
            $process->start();
            $process->waitUntil(static fn (string $type, string $output): bool => str_contains($output, 'ready'));
            usleep(700_000);

            self::assertTrue($process->isRunning(), $process->getErrorOutput());

            foreach ($widths as $file) {
                rename($file . '.later', $file);
            }

            // The process started above may have inherited it: closing is not enough.
            flock($lock, LOCK_UN);
            fclose($lock);
            $process->wait();

            self::assertSame('ready%PDF-', $process->getOutput(), $process->getErrorOutput());
        } finally {
            new Filesystem()->remove($cacheDir);
        }
    }

    /**
     * A page longer than pcre.backtrack_limit: a large logo in base64 was
     * enough, and every document of the company failed (21/12/2026).
     */
    public function testAPageLongerThanThePcreLimitIsPrinted(): void
    {
        $limit = ini_get('pcre.backtrack_limit');

        // Noise does not compress: 700 x 700 pixels make a PNG of over 1 MB.
        $image = imagecreatetruecolor(700, 700);
        self::assertNotFalse($image);
        mt_srand(21);
        for ($x = 0; $x < 700; ++$x) {
            for ($y = 0; $y < 700; ++$y) {
                imagesetpixel($image, $x, $y, mt_rand(0, 0xFFFFFF));
            }
        }
        ob_start();
        imagepng($image);
        $logo = base64_encode((string) ob_get_clean());
        self::assertGreaterThan(1_000_000, strlen($logo));

        $html = '<body><img src="data:image/png;base64,' . $logo . '" width="120"><p>Facture</p></body>';

        $pdf = new Generator(sys_get_temp_dir(), new NullLogger())->generate($html);

        self::assertStringStartsWith('%PDF', $pdf);
        self::assertSame($limit, ini_get('pcre.backtrack_limit'));
    }

    public function testCanPrintPdf(): void
    {
        $generator = new Generator(sys_get_temp_dir(), new NullLogger());

        if (\extension_loaded('mbstring') && \extension_loaded('gd')) {
            self::assertTrue($generator->canPrintPdf());
        } else {
            self::assertFalse($generator->canPrintPdf());
        }
    }
}
