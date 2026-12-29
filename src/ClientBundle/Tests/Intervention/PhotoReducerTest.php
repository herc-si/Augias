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

namespace Augias\ClientBundle\Tests\Intervention;

use Augias\ClientBundle\Intervention\PhotoReducer;
use Augias\ClientBundle\Intervention\UnreadablePhoto;
use GdImage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use function file_put_contents;
use function imagecolorallocate;
use function imagecolorallocatealpha;
use function imagecolorat;
use function imagecreatefromstring;
use function imagecreatetruecolor;
use function imagefill;
use function imagefilledrectangle;
use function imagejpeg;
use function imagepng;
use function imagesavealpha;
use function imagesx;
use function imagesy;
use function ini_get;
use function ob_get_clean;
use function ob_start;
use function pack;
use function strlen;
use function substr;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;

#[CoversClass(PhotoReducer::class)]
final class PhotoReducerTest extends TestCase
{
    /** @var list<string> */
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }
    }

    public function testALargePhotographIsReducedAndASmallOneIsNotEnlarged(): void
    {
        $large = new PhotoReducer()->reduce($this->file($this->jpeg(3200, 1600)));
        self::assertSame([1600, 800], $this->dimensions($large['full']));
        self::assertSame([400, 200], $this->dimensions($large['thumbnail']));

        $small = new PhotoReducer()->reduce($this->file($this->jpeg(300, 200)));
        self::assertSame([300, 200], $this->dimensions($small['full']));
        self::assertSame([300, 200], $this->dimensions($small['thumbnail']));
    }

    /**
     * The picture has a red top left corner once upright. Each case says where
     * the phone wrote that corner.
     */
    #[DataProvider('orientations')]
    public function testItIsTurnedTheRightWayUp(int $orientation, bool $right, bool $bottom, bool $little): void
    {
        $sideways = $orientation >= 5;
        $raw = $this->jpeg($sideways ? 200 : 400, $sideways ? 400 : 200, $right, $bottom);

        $photo = new PhotoReducer()->reduce($this->file($this->withExif($raw, $orientation, $little)))['full'];

        self::assertSame([400, 200], $this->dimensions($photo));
        self::assertTrue($this->isRed($photo, 20, 20), 'The marked corner is back at the top left.');
        self::assertFalse($this->isRed($photo, 380, 180));
    }

    /**
     * @return iterable<string, array{int, bool, bool, bool}>
     */
    public static function orientations(): iterable
    {
        yield 'upright' => [1, false, false, true];
        yield 'mirrored' => [2, true, false, true];
        yield 'upside down' => [3, true, true, false];
        yield 'mirrored upside down' => [4, false, true, true];
        yield 'transposed' => [5, false, false, true];
        yield 'to turn right' => [6, false, true, true];
        yield 'transversed' => [7, true, true, false];
        yield 'to turn left' => [8, true, false, false];
    }

    public function testNothingOfTheOriginalFileIsKept(): void
    {
        $photo = $this->withExif($this->jpeg(400, 200), 1, true, 'GPS 48.8566 2.3522');
        self::assertStringContainsString('48.8566', $photo);

        $reduced = new PhotoReducer()->reduce($this->file($photo));

        foreach ($reduced as $file) {
            self::assertStringNotContainsString('Exif', $file);
            self::assertStringNotContainsString('48.8566', $file);
        }
    }

    public function testATransparentPictureGetsAWhiteBackground(): void
    {
        $image = imagecreatetruecolor(50, 50);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, (int) imagecolorallocatealpha($image, 0, 0, 0, 127));
        ob_start();
        imagepng($image);

        $photo = imagecreatefromstring(new PhotoReducer()->reduce($this->file((string) ob_get_clean()))['full']);

        self::assertInstanceOf(GdImage::class, $photo);
        self::assertGreaterThan(0xF0F0F0, imagecolorat($photo, 25, 25));
    }

    #[DataProvider('unreadable')]
    public function testWhatIsNotAPhotographIsRefused(string $content): void
    {
        $limit = ini_get('memory_limit');

        try {
            new PhotoReducer()->reduce($this->file($content));
            self::fail('It should have been refused.');
        } catch (UnreadablePhoto) {
            self::assertSame($limit, ini_get('memory_limit'));
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unreadable(): iterable
    {
        yield 'nothing' => [''];
        yield 'text' => ['<?php echo 1;'];
        yield 'an SVG, which may carry a script' => ['<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"/>'];
        yield 'a PNG cut short' => ["\x89PNG\r\n\x1a\n" . pack('N', 13) . 'IHDR' . pack('NN', 10, 10) . "\x08\x02\0\0\0"];
        yield 'a small file that claims 10 billion pixels' => ["\x89PNG\r\n\x1a\n" . pack('N', 13) . 'IHDR' . pack('NN', 100_000, 100_000) . "\x08\x02\0\0\0"];
    }

    public function testAnExifBlockThatLiesIsIgnored(): void
    {
        $jpeg = $this->jpeg(400, 200);
        $broken = "Exif\0\0II*\0" . pack('V', 0xFFFFFF);
        $photo = substr($jpeg, 0, 2) . "\xFF\xE1" . pack('n', strlen($broken) + 2) . $broken . substr($jpeg, 2);

        self::assertSame([400, 200], $this->dimensions(new PhotoReducer()->reduce($this->file($photo))['full']));
    }

    /**
     * White, with one red corner.
     */
    private function jpeg(int $width, int $height, bool $right = false, bool $bottom = false): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 255, 255, 255));
        $x = $right ? $width - 60 : 0;
        $y = $bottom ? $height - 60 : 0;
        imagefilledrectangle($image, $x, $y, $x + 59, $y + 59, (int) imagecolorallocate($image, 220, 0, 0));
        ob_start();
        imagejpeg($image, null, 95);

        return (string) ob_get_clean();
    }

    private function withExif(string $jpeg, int $orientation, bool $little, string $more = ''): string
    {
        $short = $little ? 'v' : 'n';
        $long = $little ? 'V' : 'N';
        $exif = "Exif\0\0" . ($little ? "II*\0" : "MM\0*") . pack($long, 8)
            . pack($short, 1) . pack($short, 0x0112) . pack($short, 3) . pack($long, 1) . pack($short, $orientation) . pack($short, 0)
            . pack($long, 0) . $more;

        return substr($jpeg, 0, 2) . "\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif . substr($jpeg, 2);
    }

    private function isRed(string $jpeg, int $x, int $y): bool
    {
        $image = imagecreatefromstring($jpeg);
        self::assertInstanceOf(GdImage::class, $image);
        $colour = (int) imagecolorat($image, $x, $y);

        return (($colour >> 16) & 0xFF) > 150 && ($colour & 0xFF) < 100;
    }

    /**
     * @return array{int, int}
     */
    private function dimensions(string $jpeg): array
    {
        $image = imagecreatefromstring($jpeg);
        self::assertInstanceOf(GdImage::class, $image);

        return [imagesx($image), imagesy($image)];
    }

    private function file(string $content): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'photo');
        file_put_contents($path, $content);
        $this->files[] = $path;

        return $path;
    }
}
