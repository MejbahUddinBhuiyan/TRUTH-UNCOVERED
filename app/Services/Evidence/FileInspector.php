<?php

namespace App\Services\Evidence;

use App\Enums\EvidenceKind;
use App\Exceptions\Evidence\EvidenceRejected;
use finfo;
use Illuminate\Http\UploadedFile;

/**
 * Decides whether an uploaded file is acceptable evidence.
 *
 * - The type comes from the file's magic bytes (finfo), never from the
 *   browser's Content-Type or the file name.
 * - The extension must agree with the detected type, so "photo.jpg" that is
 *   really a PDF or a script is refused.
 * - Images must be decodable dimensions-wise; PDFs must start with %PDF-.
 * - Each kind has its own size limit (config/evidence.php).
 */
class FileInspector
{
    /**
     * @param  array<string, array{max_kb: int, mimes: array<string, list<string>>}>  $types
     */
    public function __construct(
        private readonly array $types,
    ) {}

    public static function fromConfig(): self
    {
        return new self((array) config('evidence.types', []));
    }

    public function inspect(UploadedFile $file): InspectedFile
    {
        if (! $file->isValid()) {
            throw new EvidenceRejected('evidence.errors.upload_failed');
        }

        $path = (string) $file->getRealPath();
        $size = (int) filesize($path);

        if ($size === 0) {
            throw new EvidenceRejected('evidence.errors.empty');
        }

        $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file($path);
        [$kind, $allowedExtensions, $maxKb] = $this->lookup($mime);

        $extension = strtolower((string) pathinfo($file->getClientOriginalName(), PATHINFO_EXTENSION));

        if (! in_array($extension, $allowedExtensions, true)) {
            throw new EvidenceRejected('evidence.errors.extension_mismatch', [
                'expected' => implode(', ', $allowedExtensions),
            ]);
        }

        if ($size > $maxKb * 1024) {
            throw new EvidenceRejected('evidence.errors.too_large', [
                'max' => (int) round($maxKb / 1024).' MB',
            ]);
        }

        $this->checkStructure($kind, $path);

        return new InspectedFile(
            path: $path,
            kind: $kind,
            mimeType: $mime,
            extension: $extension,
            sizeBytes: $size,
            displayName: self::sanitizeName($file->getClientOriginalName(), $extension),
        );
    }

    /**
     * Comma-separated extension list for the file input's "accept" attribute.
     */
    public function acceptAttribute(): string
    {
        $list = [];

        foreach ($this->types as $type) {
            foreach ($type['mimes'] as $extensions) {
                foreach ($extensions as $extension) {
                    $list[] = '.'.$extension;
                }
            }
        }

        return implode(',', array_unique($list));
    }

    /**
     * Largest per-kind limit, used for the coarse Form Request rule.
     */
    public function largestLimitKb(): int
    {
        return (int) max(array_map(fn (array $type): int => (int) $type['max_kb'], $this->types) ?: [0]);
    }

    /**
     * @return array<string, int> kind => MB
     */
    public function limitsInMb(): array
    {
        $limits = [];

        foreach ($this->types as $kind => $type) {
            $limits[$kind] = (int) round($type['max_kb'] / 1024);
        }

        return $limits;
    }

    /**
     * Keeps a human-readable name for display only. Strips paths, control
     * characters and Unicode direction overrides (which can disguise
     * "invoice‮fdp.exe" as "invoiceexe.pdf"), and limits the length.
     */
    public static function sanitizeName(string $name, string $extension): string
    {
        $name = str_replace('\\', '/', $name);
        $name = basename($name);
        $name = (string) preg_replace('/[\t\r\n]+/', ' ', $name);
        $name = (string) preg_replace('/[\x00-\x1F\x7F]|\x{200E}|\x{200F}|[\x{202A}-\x{202E}]|[\x{2066}-\x{2069}]/u', '', $name);
        $name = trim((string) preg_replace('/\s+/u', ' ', $name));

        if ($name === '' || $name === '.' || $name === '..') {
            return 'evidence.'.$extension;
        }

        return mb_substr($name, 0, 150);
    }

    /**
     * @return array{0: EvidenceKind, 1: list<string>, 2: int}
     */
    private function lookup(string $mime): array
    {
        foreach ($this->types as $kind => $type) {
            if (isset($type['mimes'][$mime])) {
                return [EvidenceKind::from($kind), $type['mimes'][$mime], (int) $type['max_kb']];
            }
        }

        throw new EvidenceRejected('evidence.errors.type_not_allowed');
    }

    private function checkStructure(EvidenceKind $kind, string $path): void
    {
        if ($kind === EvidenceKind::Image) {
            $info = @getimagesize($path);

            if ($info === false || $info[0] < 1 || $info[1] < 1) {
                throw new EvidenceRejected('evidence.errors.corrupt');
            }
        }

        if ($kind === EvidenceKind::Document) {
            $handle = fopen($path, 'rb');
            $head = $handle ? (string) fread($handle, 5) : '';

            if ($handle) {
                fclose($handle);
            }

            if ($head !== '%PDF-') {
                throw new EvidenceRejected('evidence.errors.corrupt');
            }
        }
    }
}
