<?php

return [
    // Private material is encrypted with the existing APP_KEY. Back up this file
    // and APP_KEY together; never expose it through public/ or source archives.
    'recovery_key_path' => storage_path('app/private/offline-recovery.key'),
    // Public-key freshness is bounded; expiration never permits private-key rotation.
    'public_key_ttl_seconds' => 86400,
    // Only permission to prepare encrypted local work survives logout, for 90 days.
    'enrollment_ttl_seconds' => 7776000,
];
