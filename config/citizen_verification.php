<?php

/*
|--------------------------------------------------------------------------
| Anonymous Reporting and Verified Citizen Badge (Member-3)
|--------------------------------------------------------------------------
|
| NID images are encrypted with libsodium (XChaCha20-Poly1305) using a key
| that is SEPARATE from APP_KEY and from the Evidence Vault key.
| Generate it once with:  php artisan verification:key
|
| All limits and retention periods below are PROPOSED project values, not
| SRS requirements. Retention periods must be approved by the group leader.
|
*/

return [

    'master_key' => env('IDENTITY_VERIFICATION_KEY'),

    'key_id' => env('IDENTITY_VERIFICATION_KEY_ID', 'id-v1'),

    // Private ciphertext root. Never under public/, never storage:link'ed.
    'storage_root' => env('IDENTITY_VERIFICATION_STORAGE_ROOT', storage_path('app/private/identity-verification')),

    // Bump this when the consent text in lang/*/verification.php changes.
    'consent_version' => '2026-12-v1',

    'upload' => [
        'max_kb' => (int) env('IDENTITY_VERIFICATION_MAX_KB', 5 * 1024),
        'mimes' => [
            'image/jpeg' => ['jpg', 'jpeg'],
            'image/png' => ['png'],
        ],
        'min_width' => 400,
        'min_height' => 250,
        'max_width' => 8000,
        'max_height' => 8000,
        // Decompression-bomb guard: refuse before GD allocates memory.
        'max_pixels' => 30_000_000,
        'jpeg_quality' => 92,
    ],

    // Days to keep the encrypted NID image after a final decision.
    'retention_days' => [
        'approved' => (int) env('IDENTITY_RETENTION_APPROVED_DAYS', 30),
        'rejected' => (int) env('IDENTITY_RETENTION_REJECTED_DAYS', 30),
        'revoked' => (int) env('IDENTITY_RETENTION_REVOKED_DAYS', 30),
        'cancelled' => 0,
    ],

    // Admin queue page size.
    'per_page' => 15,

];
