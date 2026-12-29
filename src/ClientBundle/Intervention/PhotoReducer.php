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

namespace Augias\ClientBundle\Intervention;

use const IMAGETYPE_JPEG;
use const IMAGETYPE_PNG;
use const IMAGETYPE_WEBP;
use const IMG_FLIP_HORIZONTAL;
use const IMG_FLIP_VERTICAL;
use GdImage;
use function file_get_contents;
use function getimagesize;
use function imagecolorallocate;
use function imagecopyresampled;
use function imagecreatefromstring;
use function imagecreatetruecolor;
use function imagefill;
use function imageflip;
use function imagejpeg;
use function imagerotate;
use function imagesx;
use function imagesy;
use function in_array;
use function ini_get;
use function ini_parse_quantity;
use function ini_set;
use function max;
use function min;
use function ob_get_clean;
use function ob_start;
use function round;
use function strlen;
use function substr;
use function unpack;

/**
 * Draws a photograph again, smaller: a phone sends 4 to 12 MB where 300 KB
 * show the work, and writes in the file where and when it was taken. Nothing
 * of the original file is kept but the picture, turned the right way up.
 *
 * @see \Augias\ClientBundle\Tests\Intervention\PhotoReducerTest
 */
final class PhotoReducer
{
    public const int FULL_SIDE = 1600;

    public const int THUMBNAIL_SIDE = 400;

    /** Four bytes each once opened: a small file can claim far more. */
    public const int MAX_PIXELS = 50_000_000;

    private const int QUALITY = 82;

    /** What the picture needs, its reduced copies and the application. */
    private const int MEMORY = 384 * 1024 * 1024;

    /**
     * @return array{full: string, thumbnail: string} two JPEG files
     *
     * @throws UnreadablePhoto
     */
    public function reduce(string $path): array
    {
        $info = @getimagesize($path);

        if ($info === false || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            throw new UnreadablePhoto('Not a JPEG, PNG or WebP picture.');
        }

        if ($info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > self::MAX_PIXELS) {
            throw new UnreadablePhoto('The picture has too many pixels to be opened.');
        }

        $limit = (string) ini_get('memory_limit');
        $bytes = ini_parse_quantity($limit);

        if ($bytes > 0 && $bytes < self::MEMORY) {
            ini_set('memory_limit', (string) self::MEMORY);
        }

        try {
            $content = (string) file_get_contents($path);
            $source = @imagecreatefromstring($content);

            if (! $source instanceof GdImage) {
                throw new UnreadablePhoto('The picture could not be opened.');
            }

            $orientation = $info[2] === IMAGETYPE_JPEG ? self::orientation($content) : 1;
            unset($content);

            // Turned once reduced: turning takes as much memory again.
            $full = self::upright(self::fit($source, self::FULL_SIDE), $orientation);
            unset($source);

            return [
                'full' => self::jpeg($full),
                'thumbnail' => self::jpeg(self::fit($full, self::THUMBNAIL_SIDE)),
            ];
        } finally {
            ini_set('memory_limit', $limit);
        }
    }

    private static function fit(GdImage $source, int $side): GdImage
    {
        $width = imagesx($source);
        $height = imagesy($source);
        $ratio = min(1.0, $side / max($width, $height));
        $toWidth = max(1, (int) round($width * $ratio));
        $toHeight = max(1, (int) round($height * $ratio));

        $target = imagecreatetruecolor($toWidth, $toHeight);
        // JPEG has no transparency: black would show through without this.
        imagefill($target, 0, 0, (int) imagecolorallocate($target, 255, 255, 255));
        imagecopyresampled($target, $source, 0, 0, 0, 0, $toWidth, $toHeight, $width, $height);

        return $target;
    }

    private static function upright(GdImage $image, int $orientation): GdImage
    {
        if (in_array($orientation, [2, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        } elseif ($orientation === 4) {
            imageflip($image, IMG_FLIP_VERTICAL);
        }

        // Counter-clockwise, as imagerotate() counts.
        $angle = match ($orientation) {
            3 => 180,
            5, 8 => 90,
            6, 7 => 270,
            default => 0,
        };

        if ($angle === 0) {
            return $image;
        }

        $turned = imagerotate($image, $angle, 0);

        return $turned instanceof GdImage ? $turned : throw new UnreadablePhoto('The picture could not be turned.');
    }

    private static function jpeg(GdImage $image): string
    {
        ob_start();
        $written = imagejpeg($image, null, self::QUALITY);
        $content = (string) ob_get_clean();

        return $written && $content !== '' ? $content : throw new UnreadablePhoto('The picture could not be written.');
    }

    /**
     * Which way up the phone was held (EXIF tag 0x0112), 1 when not said.
     * Read here rather than with the exif extension, which the published
     * binary and images do not carry.
     */
    private static function orientation(string $jpeg): int
    {
        $length = strlen($jpeg);
        $at = 2;

        while ($at + 4 <= $length && $jpeg[$at] === "\xFF") {
            $marker = $jpeg[$at + 1];
            $size = self::number($jpeg, $at + 2, 2, false);

            // The picture itself starts: nothing is said past this point.
            if ($marker === "\xDA" || $size < 2) {
                break;
            }

            if ($marker === "\xE1" && substr($jpeg, $at + 4, 6) === "Exif\0\0") {
                return self::orientationIn(substr($jpeg, $at + 10, $size - 8));
            }

            $at += 2 + $size;
        }

        return 1;
    }

    private static function orientationIn(string $tiff): int
    {
        $little = substr($tiff, 0, 2) === 'II';
        $directory = self::number($tiff, 4, 4, $little);
        $entries = self::number($tiff, $directory, 2, $little);

        for ($i = 0; $i < $entries; ++$i) {
            $entry = $directory + 2 + $i * 12;

            if ($entry + 12 > strlen($tiff)) {
                break;
            }

            if (self::number($tiff, $entry, 2, $little) === 0x0112) {
                $value = self::number($tiff, $entry + 8, 2, $little);

                return $value >= 1 && $value <= 8 ? $value : 1;
            }
        }

        return 1;
    }

    /**
     * Zero when it lies outside: the file says where to look, and may lie.
     */
    private static function number(string $bytes, int $offset, int $size, bool $little): int
    {
        $part = substr($bytes, $offset, $size);

        if (strlen($part) !== $size) {
            return 0;
        }

        $format = $size === 2 ? ($little ? 'v' : 'n') : ($little ? 'V' : 'N');
        $read = unpack($format, $part);

        return $read === false ? 0 : (int) $read[1];
    }
}
