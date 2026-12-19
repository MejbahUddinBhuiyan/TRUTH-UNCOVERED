<?php

namespace App\Services\Evidence;

use GdImage;

/**
 * Builds the watermarked "view copy" of an image with PHP's GD extension.
 *
 * - The original file is never modified; this produces a separate JPEG.
 * - Re-encoding drops all EXIF metadata, including GPS coordinates, so the
 *   view copy cannot leak where or on which phone a photo was taken.
 * - Only GD's built-in fonts are used, so no font file or FreeType is needed
 *   (works on a default XAMPP install).
 *
 * Returns null when the image cannot be watermarked safely (too many pixels,
 * unsupported encoding). The caller then stores the original without a copy.
 */
class ImageWatermarker
{
    public function __construct(
        private readonly int $maxPixels = 40_000_000,
        private readonly int $maxWidth = 1600,
        private readonly int $quality = 82,
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            (int) config('evidence.watermark.max_pixels', 40_000_000),
            (int) config('evidence.watermark.max_width', 1600),
            (int) config('evidence.watermark.jpeg_quality', 82),
        );
    }

    public static function available(): bool
    {
        return extension_loaded('gd') && function_exists('imagecreatefromstring');
    }

    /**
     * @return string|null JPEG bytes
     */
    public function watermark(string $path, string $label): ?string
    {
        if (! self::available()) {
            return null;
        }

        $info = @getimagesize($path);

        if ($info === false || $this->maxPixels < $info[0] * $info[1]) {
            return null;
        }

        $source = @imagecreatefromstring((string) file_get_contents($path));

        if (! $source instanceof GdImage) {
            return null;
        }

        $canvas = $this->resizeOntoWhite($source);
        imagedestroy($source);

        $this->drawDiagonalPattern($canvas, $label);
        $this->drawFooterBand($canvas, $label);

        ob_start();
        imagejpeg($canvas, null, $this->quality);
        $bytes = (string) ob_get_clean();
        imagedestroy($canvas);

        return $bytes === '' ? null : $bytes;
    }

    private function resizeOntoWhite(GdImage $source): GdImage
    {
        $width = imagesx($source);
        $height = imagesy($source);

        if ($width > $this->maxWidth) {
            $height = max(1, (int) round($height * $this->maxWidth / $width));
            $width = $this->maxWidth;
        }

        $canvas = imagecreatetruecolor($width, $height);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $width, $height, imagesx($source), imagesy($source));

        return $canvas;
    }

    /**
     * Repeats a translucent, rotated label across the whole image so it cannot
     * simply be cropped away. A dark copy offset by a few pixels keeps the
     * light text readable on bright and dark photos alike.
     */
    private function drawDiagonalPattern(GdImage $canvas, string $label): void
    {
        $text = 'TRUTH UNCOVERED  '.$label;
        $scale = max(1, intdiv(imagesx($canvas), 700) + 1);

        $light = $this->rotatedTextTile($text, $scale, 255, 255, 255, 70);
        $dark = $this->rotatedTextTile($text, $scale, 0, 0, 0, 95);

        if ($light === null || $dark === null) {
            return;
        }

        imagealphablending($canvas, true);

        $stepX = imagesx($light);
        $stepY = (int) max(40, imagesy($light) * 0.75);
        $offset = $scale + 1;

        for ($y = -imagesy($light); $y < imagesy($canvas); $y += $stepY) {
            for ($x = -$stepX; $x < imagesx($canvas); $x += $stepX) {
                imagecopy($canvas, $dark, $x + $offset, $y + $offset, 0, 0, imagesx($dark), imagesy($dark));
                imagecopy($canvas, $light, $x, $y, 0, 0, imagesx($light), imagesy($light));
            }
        }

        imagedestroy($light);
        imagedestroy($dark);
    }

    private function rotatedTextTile(string $text, int $scale, int $red, int $green, int $blue, int $alpha): ?GdImage
    {
        $font = 5;
        $tile = $this->transparentImage(imagefontwidth($font) * strlen($text) + 8, imagefontheight($font) + 4);
        imagestring($tile, $font, 4, 2, $text, imagecolorallocatealpha($tile, $red, $green, $blue, $alpha));

        $scaled = $this->transparentImage(imagesx($tile) * $scale, imagesy($tile) * $scale);
        imagecopyresampled($scaled, $tile, 0, 0, 0, 0, imagesx($scaled), imagesy($scaled), imagesx($tile), imagesy($tile));
        imagedestroy($tile);

        $rotated = imagerotate($scaled, 30, imagecolorallocatealpha($scaled, 0, 0, 0, 127));
        imagedestroy($scaled);

        if (! $rotated instanceof GdImage) {
            return null;
        }

        imagealphablending($rotated, false);
        imagesavealpha($rotated, true);

        return $rotated;
    }

    private function transparentImage(int $width, int $height): GdImage
    {
        $image = imagecreatetruecolor(max(1, $width), max(1, $height));
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));

        return $image;
    }

    /**
     * Solid band at the bottom with the evidence reference, readable in print.
     */
    private function drawFooterBand(GdImage $canvas, string $label): void
    {
        $font = imagesx($canvas) >= 500 ? 3 : 2;
        $bandHeight = imagefontheight($font) + 12;
        $top = imagesy($canvas) - $bandHeight;

        imagealphablending($canvas, true);
        imagefilledrectangle(
            $canvas, 0, $top, imagesx($canvas), imagesy($canvas),
            imagecolorallocatealpha($canvas, 7, 94, 86, 25)
        );

        $text = 'TRUTH UNCOVERED - VIEW COPY, NOT ORIGINAL EVIDENCE - '.$label;
        $maxChars = (int) floor((imagesx($canvas) - 12) / imagefontwidth($font));

        imagestring(
            $canvas, $font, 6, $top + 6,
            substr($text, 0, max(0, $maxChars)),
            imagecolorallocate($canvas, 255, 255, 255)
        );
    }
}
