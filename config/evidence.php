<?php

/*
|--------------------------------------------------------------------------
| Encrypted Evidence Vault (Member-2, 22301350)
|--------------------------------------------------------------------------
|
| All evidence files are encrypted at rest with a fresh random data key per
| file (libsodium secretstream, XChaCha20-Poly1305). Each data key is wrapped
| by the master key below. The master key lives ONLY in .env, never in code,
| Git or MySQL. Generate it once with:  php artisan evidence:key
|
*/

return [

    /*
     | Base64-encoded 32-byte master key. Accepts "base64:..." or raw base64.
     | Losing this key makes every stored evidence file permanently unreadable.
     */
    'master_key' => env('EVIDENCE_MASTER_KEY'),

    /*
     | Short identifier stored next to every wrapped key so the master key can
     | be rotated later without guessing which key protected which file.
     */
    'key_id' => env('EVIDENCE_KEY_ID', 'v1'),

    /*
     | Ciphertext root. Private, never under public/, never storage:link'ed.
     */
    'storage_root' => env('EVIDENCE_STORAGE_ROOT', storage_path('app/private/vault')),

    /*
     | Plaintext bytes per encrypted chunk. 64 KiB keeps memory flat even for
     | large videos, because files are processed as a stream.
     */
    'chunk_size' => 64 * 1024,

    /*
     | Maximum number of evidence files per report.
     */
    'max_items_per_report' => (int) env('EVIDENCE_MAX_ITEMS_PER_REPORT', 20),

    /*
     | Allowed types, detected from the file's real bytes (finfo), never from
     | the client-supplied name or Content-Type header.
     |
     | kind => [max size in KB, [mime => [allowed extensions]]]
     */
    'types' => [
        'image' => [
            'max_kb' => (int) env('EVIDENCE_MAX_IMAGE_KB', 10 * 1024),
            'mimes' => [
                'image/jpeg' => ['jpg', 'jpeg'],
                'image/png' => ['png'],
                'image/webp' => ['webp'],
            ],
        ],
        'document' => [
            'max_kb' => (int) env('EVIDENCE_MAX_DOCUMENT_KB', 20 * 1024),
            'mimes' => [
                'application/pdf' => ['pdf'],
            ],
        ],
        'video' => [
            'max_kb' => (int) env('EVIDENCE_MAX_VIDEO_KB', 100 * 1024),
            'mimes' => [
                'video/mp4' => ['mp4', 'm4v'],
                'video/webm' => ['webm'],
                'video/quicktime' => ['mov'],
            ],
        ],
    ],

    /*
     | Image watermarking for the "view copy". The original is never altered.
     | Images larger than this many pixels are refused for watermarking (the
     | original is still stored) to protect the server's memory.
     */
    'watermark' => [
        'enabled' => true,
        'max_pixels' => 40_000_000,
        'max_width' => 1600,
        'jpeg_quality' => 82,
    ],

];
