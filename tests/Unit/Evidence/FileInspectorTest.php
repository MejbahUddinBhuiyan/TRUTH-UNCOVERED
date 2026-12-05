<?php

namespace Tests\Unit\Evidence;

use App\Enums\EvidenceKind;
use App\Exceptions\Evidence\EvidenceRejected;
use App\Services\Evidence\FileInspector;
use Illuminate\Http\UploadedFile;
use Tests\Feature\Evidence\Concerns\UsesEvidenceVault;
use Tests\TestCase;

class FileInspectorTest extends TestCase
{
    use UsesEvidenceVault;

    private function inspector(): FileInspector
    {
        return FileInspector::fromConfig();
    }

    public function test_detects_real_types(): void
    {
        $this->assertSame(EvidenceKind::Image, $this->inspector()->inspect($this->fakeImage())->kind);
        $this->assertSame(EvidenceKind::Document, $this->inspector()->inspect($this->fakePdf())->kind);
        $this->assertSame(EvidenceKind::Video, $this->inspector()->inspect($this->fakeVideo())->kind);
    }

    public function test_script_named_as_jpg_is_rejected(): void
    {
        $this->expectException(EvidenceRejected::class);
        $this->inspector()->inspect($this->fakeDisguisedScript());
    }

    public function test_pdf_named_as_jpg_is_rejected(): void
    {
        try {
            $this->inspector()->inspect($this->fakePdf('photo.jpg'));
            $this->fail('Expected rejection.');
        } catch (EvidenceRejected $exception) {
            $this->assertSame('evidence.errors.extension_mismatch', $exception->translationKey);
        }
    }

    public function test_empty_file_is_rejected(): void
    {
        $this->expectException(EvidenceRejected::class);
        $this->inspector()->inspect(UploadedFile::fake()->createWithContent('empty.pdf', ''));
    }

    public function test_size_limit_is_per_kind(): void
    {
        config(['evidence.types.document.max_kb' => 1]);

        try {
            FileInspector::fromConfig()->inspect(
                UploadedFile::fake()->createWithContent('big.pdf', '%PDF-1.4'.str_repeat('x', 4096))
            );
            $this->fail('Expected rejection.');
        } catch (EvidenceRejected $exception) {
            $this->assertSame('evidence.errors.too_large', $exception->translationKey);
        }
    }

    public function test_display_names_are_sanitized(): void
    {
        $this->assertSame('photo.jpg', FileInspector::sanitizeName('C:\\fakepath\\photo.jpg', 'jpg'));
        $this->assertSame('passwd', FileInspector::sanitizeName('../../etc/passwd', 'jpg'));
        $this->assertSame('invoicefdp.exe', FileInspector::sanitizeName("invoice\u{202E}fdp.exe", 'pdf'));
        $this->assertSame('a b.jpg', FileInspector::sanitizeName("a\n\tb.jpg", 'jpg'));
        $this->assertSame('evidence.pdf', FileInspector::sanitizeName("\x00", 'pdf'));
        $this->assertSame(150, mb_strlen(FileInspector::sanitizeName(str_repeat('ক', 400).'.jpg', 'jpg')));
    }
}
