<?php

return [
    'errors' => [
        'AUTH_REQUIRED' => 'Sign in to synchronize or submit your own offline drafts.',
        'CITIZEN_REQUIRED' => 'Offline reporting transfers are available to citizen accounts only.',
        'ACCOUNT_CHANGED' => 'The signed-in account changed. Reconfirm the account before transferring any draft.',
        'INVALID_DATA' => 'Check the report fields, attachment details and draft revision.',
        'EMPTY_DRAFT' => 'Enter report information or attach evidence before synchronizing.',
        'SYNC_CONSENT_REQUIRED' => 'Explicit authorization is required before this draft can synchronize.',
        'CONFIRMATION_REQUIRED' => 'Review the report and explicitly confirm final submission.',
        'VERSION_CONFLICT' => 'The server has a different revision. Both versions have been preserved.',
        'CONTENT_CONFLICT' => 'This revision has different content on the server. Review both versions.',
        'ATTACHMENTS_FROZEN' => 'Evidence has already transferred for this revision. Preserve this transfer or create a separate draft before changing its files.',
        'REPORT_CONFLICT' => 'The linked server report changed or is unavailable. No existing report was overwritten.',
        'ATTACHMENT_CONFLICT' => 'This attachment identifier is already associated with different evidence.',
        'EVIDENCE_MISMATCH' => 'The uploaded file does not match the authorized attachment details.',
        'ATTACHMENT_LIMIT' => 'The attachment count, individual size or combined 32 MiB limit was exceeded.',
        'EVIDENCE_PENDING' => 'Transfer every selected attachment before final submission.',
        'ALREADY_SUBMITTED' => 'This draft has already been submitted. Its confirmed receipt remains available.',
        'MANAGED_DRAFT' => 'Use the offline workspace transfer workflow to modify this linked report draft safely.',
        'SERVER_ERROR' => 'The server could not complete this operation. Keep the local draft and retry safely later.',
    ],
];
