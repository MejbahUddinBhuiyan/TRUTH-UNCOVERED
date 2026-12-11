<?php

namespace Tests\Unit\CitizenVerification;

use App\Exceptions\CitizenVerification\VerificationException;
use App\Services\CitizenVerification\FictionalTestCard;
use App\Services\CitizenVerification\NidImageInspector;
use Illuminate\Http\UploadedFile;
use Tests\Feature\CitizenVerification\Concerns\UsesIdentityVault;
use Tests\TestCase;

class NidImageInspectorTest extends TestCase
{
    use UsesIdentityVault;

    private function inspect(UploadedFile $file): void
    {
        NidImageInspector::fromConfig()->inspect($file);
    }

    private function assertRejected(UploadedFile $file, string $key): void
    {
        try {
            $this->inspect($file);
            $this->fail('Expected '.$key);
        } catch (VerificationException $exception) {
            $this->assertSame('verification.errors.'.$key, $exception->translationKey);
            $this->assertSame('nid_image', $exception->field);
        }
    }

    public function test_accepts_png_and_jpeg_and_returns_a_decodable_copy(): void
    {
        $png = NidImageInspector::fromConfig()->inspect($this->card());
        $jpeg = NidImageInspector::fromConfig()->inspect($this->jpegCard());

        $this->assertSame('image/png', $png->mimeType);
        $this->assertSame('image/jpeg', $jpeg->mimeType);
        $this->assertSame(856, $png->width);
        $this->assertNotFalse(imagecreatefromstring($png->bytes));
        $this->assertNotFalse(imagecreatefromstring($jpeg->bytes));
    }

    public function test_rejects_non_image_content_named_as_image(): void
    {
        $this->assertRejected(UploadedFile::fake()->createWithContent('id.jpg', "<?php echo 'x';"), 'image_type');
        $this->assertRejected(UploadedFile::fake()->createWithContent('id.png', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'), 'image_type');
        $this->assertRejected(UploadedFile::fake()->createWithContent('id.png', '<html><body>hi</body></html>'), 'image_type');
        $this->assertRejected(UploadedFile::fake()->createWithContent('id.pdf', "%PDF-1.4\n%%EOF"), 'image_type');
        $this->assertRejected(UploadedFile::fake()->createWithContent('id.exe', "MZ\x90\x00".str_repeat("\x00", 200)), 'image_type');
    }

    public function test_rejects_unsupported_image_formats(): void
    {
        $gif = imagecreatetruecolor(500, 300);
        ob_start();
        imagegif($gif);
        $this->assertRejected(UploadedFile::fake()->createWithContent('id.gif', (string) ob_get_clean()), 'image_type');
    }

    public function test_rejects_extension_that_does_not_match_the_real_type(): void
    {
        $this->assertRejected($this->card('card.jpg'), 'image_extension');
    }

    public function test_rejects_empty_small_oversized_and_corrupt_images(): void
    {
        $this->assertRejected(UploadedFile::fake()->createWithContent('id.png', ''), 'image_empty');

        $small = imagecreatetruecolor(100, 60);
        ob_start();
        imagepng($small);
        $this->assertRejected(UploadedFile::fake()->createWithContent('small.png', (string) ob_get_clean()), 'image_too_small');

        $png = FictionalTestCard::png();
        $this->assertRejected(UploadedFile::fake()->createWithContent('broken.png', substr($png, 0, 120)), 'image_corrupt');

        config(['citizen_verification.upload.max_kb' => 1]);
        $this->assertRejected($this->card(), 'image_too_large');
    }

    public function test_decompression_bomb_header_is_refused_before_decoding(): void
    {
        // A tiny PNG whose header claims 20000 x 20000 pixels.
        $ihdr = pack('NNCCCCC', 20000, 20000, 8, 2, 0, 0, 0);
        $chunk = fn (string $type, string $data) => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
        $bytes = "\x89PNG\r\n\x1a\n".$chunk('IHDR', $ihdr).$chunk('IDAT', gzcompress("\x00")).$chunk('IEND', '');

        $this->assertRejected(UploadedFile::fake()->createWithContent('bomb.png', $bytes), 'image_dimensions');
    }

    public function test_reencoding_removes_hidden_metadata_and_trailing_data(): void
    {
        $source = $this->jpegCard();
        $jpeg = file_get_contents($source->getRealPath());
        // Insert a fake EXIF APP1 segment with a GPS marker after the SOI marker,
        // and append hidden bytes after the end of the image.
        $exif = "Exif\x00\x00GPSLatitude 23.8103 FICTIONAL-SECRET";
        $withExif = substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2).'HIDDEN-PAYLOAD';

        $clean = NidImageInspector::fromConfig()->inspect(UploadedFile::fake()->createWithContent('exif.jpg', $withExif));

        $this->assertStringNotContainsString('GPSLatitude', $clean->bytes);
        $this->assertStringNotContainsString('FICTIONAL-SECRET', $clean->bytes);
        $this->assertStringNotContainsString('HIDDEN-PAYLOAD', $clean->bytes);
    }
}
