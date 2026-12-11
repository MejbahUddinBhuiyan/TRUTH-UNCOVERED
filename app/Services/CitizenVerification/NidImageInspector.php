<?php

namespace App\Services\CitizenVerification;

use App\Exceptions\CitizenVerification\VerificationException;
use finfo;
use GdImage;
use Illuminate\Http\UploadedFile;

/**
 * Validates an uploaded NID image and produces a sanitized copy (Member-3).
 *
 * Checks, in order: upload completed, size, real MIME type from the bytes
 * (finfo), extension agrees with that type, header dimensions and pixel count
 * (BEFORE decoding, against decompression bombs), then a full GD decode.
 *
 * The image is re-encoded with GD. This drops EXIF/GPS and any data hidden
 * after the image, so only the re-encoded copy is retained. The browser's
 * file name and Content-Type are never trusted.
 */
class NidImageInspector
{
    /**
     * @param  array{max_kb: int, mimes: array<string, list<string>>, min_width: int, min_height: int, max_width: int, max_height: int, max_pixels: int, jpeg_quality: int}  $limits
     */
    public function __construct(private readonly array $limits) {}

    public static function fromConfig(): self
    {
        return new self((array) config('citizen_verification.upload'));
    }

    public function inspect(UploadedFile $file): SanitizedNidImage
    {
        if (! $file->isValid()) {
            throw VerificationException::invalidImage('upload_failed');
        }

        $path = (string) $file->getRealPath();
        $size = (int) @filesize($path);

        if ($size === 0) {
            throw VerificationException::invalidImage('image_empty');
        }

        if ($size > $this->limits['max_kb'] * 1024) {
            throw VerificationException::invalidImage('image_too_large', ['max' => (int) round($this->limits['max_kb'] / 1024)]);
        }

        $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file($path);

        if (! isset($this->limits['mimes'][$mime])) {
            throw VerificationException::invalidImage('image_type');
        }

        $extension = strtolower((string) pathinfo($file->getClientOriginalName(), PATHINFO_EXTENSION));

        if (! in_array($extension, $this->limits['mimes'][$mime], true)) {
            throw VerificationException::invalidImage('image_extension');
        }

        $info = @getimagesize($path);

        if ($info === false || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)) {
            throw VerificationException::invalidImage('image_corrupt');
        }

        [$width, $height] = $info;

        if ($width < $this->limits['min_width'] || $height < $this->limits['min_height']) {
            throw VerificationException::invalidImage('image_too_small', [
                'width' => $this->limits['min_width'], 'height' => $this->limits['min_height'],
            ]);
        }

        if ($width > $this->limits['max_width'] || $height > $this->limits['max_height']
            || $width * $height > $this->limits['max_pixels']) {
            throw VerificationException::invalidImage('image_dimensions');
        }

        if (! extension_loaded('gd')) {
            throw VerificationException::unavailable('image_processing_unavailable');
        }

        $image = @imagecreatefromstring((string) file_get_contents($path));

        if (! $image instanceof GdImage) {
            throw VerificationException::invalidImage('image_corrupt');
        }

        try {
            $bytes = $this->reencode($image, $mime);
        } finally {
            imagedestroy($image);
        }

        if ($bytes === '') {
            throw VerificationException::invalidImage('image_corrupt');
        }

        return new SanitizedNidImage($bytes, $mime, $width, $height);
    }

    /**
     * Comma-separated list for the file input's accept attribute.
     */
    public function acceptAttribute(): string
    {
        return implode(',', array_keys($this->limits['mimes']));
    }

    public function maxMegabytes(): int
    {
        return (int) round($this->limits['max_kb'] / 1024);
    }

    private function reencode(GdImage $image, string $mime): string
    {
        ob_start();

        if ($mime === 'image/png') {
            imagesavealpha($image, true);
            imagepng($image, null, 6);
        } else {
            imagejpeg($image, null, (int) $this->limits['jpeg_quality']);
        }

        return (string) ob_get_clean();
    }
}
