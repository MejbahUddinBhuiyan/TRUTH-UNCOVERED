<?php

namespace Tests\Feature\Evidence\Concerns;

use App\Models\EvidenceItem;
use App\Services\Evidence\EvidenceVaultService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;

/**
 * Gives each test its own throw-away master key and vault directory, so
 * tests never touch the real .env key or storage/app/private/vault.
 * All files are synthetic.
 */
trait UsesEvidenceVault
{
    protected string $vaultRoot;

    protected function setUpEvidenceVault(): void
    {
        $this->vaultRoot = sys_get_temp_dir().DIRECTORY_SEPARATOR.'tu-vault-test-'.bin2hex(random_bytes(6));

        config([
            'evidence.master_key' => 'base64:'.base64_encode(random_bytes(32)),
            'evidence.key_id' => 'v1',
            'evidence.storage_root' => $this->vaultRoot,
        ]);

        $this->beforeApplicationDestroyed(function (): void {
            File::deleteDirectory($this->vaultRoot);
        });
    }

    protected function vault(): EvidenceVaultService
    {
        return app(EvidenceVaultService::class);
    }

    protected function cipherPath(EvidenceItem $item, bool $watermark = false): string
    {
        return $this->vault()->pathFor($watermark ? $item->watermark_storage_key : $item->storage_key);
    }

    protected function fakeImage(string $name = 'road.jpg'): UploadedFile
    {
        return UploadedFile::fake()->image($name, 640, 480);
    }

    protected function fakePdf(string $name = 'notice.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            $name,
            "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer << /Root 1 0 R >>\n%%EOF\n".str_repeat('fictional ', 50)
        );
    }

    protected function fakeVideo(string $name = 'clip.mp4'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            $name,
            "\x00\x00\x00\x20ftypisom\x00\x00\x02\x00isomiso2avc1mp41".str_repeat("\x00\x01\x02\x03", 40000)
        );
    }

    protected function fakeDisguisedScript(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('photo.jpg', "<?php echo 'not an image'; ?>\n");
    }

    protected function vaultFiles(): array
    {
        return is_dir($this->vaultRoot) ? File::allFiles($this->vaultRoot) : [];
    }
}
