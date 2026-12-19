<?php

namespace App\Enums;

/**
 * Broad category of an evidence file, derived from its detected MIME type.
 */
enum EvidenceKind: string
{
    case Image = 'image';
    case Document = 'document';
    case Video = 'video';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function label(): string
    {
        return __('evidence.kinds.'.$this->value);
    }

    /**
     * Only images get a server-side watermarked view copy. PDFs and videos are
     * shown with an on-screen watermark overlay instead (see docs/evidence/SECURITY.md).
     */
    public function supportsWatermarkCopy(): bool
    {
        return $this === self::Image;
    }
}
