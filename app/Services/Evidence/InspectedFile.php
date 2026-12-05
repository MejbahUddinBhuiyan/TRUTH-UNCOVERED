<?php

namespace App\Services\Evidence;

use App\Enums\EvidenceKind;

/**
 * Result of FileInspector: facts about an upload that were derived from its
 * real bytes on the server, not from anything the client claimed.
 */
final class InspectedFile
{
    public function __construct(
        public readonly string $path,
        public readonly EvidenceKind $kind,
        public readonly string $mimeType,
        public readonly string $extension,
        public readonly int $sizeBytes,
        public readonly string $displayName,
    ) {}
}
