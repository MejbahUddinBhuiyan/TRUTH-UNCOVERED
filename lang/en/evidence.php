<?php

return [
    'page_title_index' => 'Evidence Vault | :title | Truth Uncovered',
    'page_title_show' => ':name | Evidence | Truth Uncovered',

    'eyebrow' => 'ENCRYPTED EVIDENCE VAULT',
    'index_heading' => 'Evidence for this report',
    'index_intro' => 'Upload photos, videos and PDF documents. Every file is encrypted before it is saved, and only you and authorized reviewers can open it.',

    'kinds' => [
        'image' => 'Photo',
        'document' => 'Document',
        'video' => 'Video',
    ],

    'panel' => [
        'heading' => 'Evidence Vault',
        'count' => '{0} No evidence uploaded yet.|{1} 1 encrypted file in the vault.|[2,*] :count encrypted files in the vault.',
        'open' => 'Open Evidence Vault',
    ],

    'list' => [
        'heading' => 'Stored evidence',
        'count' => ':count of :max files',
        'watermarked' => 'Watermarked view copy',
        'empty_heading' => 'No evidence yet',
        'empty_text' => 'Files you upload will appear here, encrypted.',
    ],

    'form' => [
        'heading' => 'Upload evidence',
        'file' => 'Evidence file',
        'limits' => 'Photos (JPG, PNG, WEBP) up to :image MB, PDF up to :document MB, videos (MP4, WEBM, MOV) up to :video MB.',
        'description' => 'Short note (optional)',
        'description_placeholder' => 'What does this file show? Avoid personal names.',
        'submit' => 'Encrypt and upload',
        'owner_only' => 'Only the person who created this report can upload evidence.',
    ],

    'security' => [
        'heading' => 'How your evidence is protected',
        'encrypted' => 'Each file is encrypted with its own random key (XChaCha20-Poly1305) before it touches the disk.',
        'watermark' => 'Photos get a separate watermarked copy for viewing. The original is never changed.',
        'metadata' => 'The view copy removes hidden photo data such as GPS location.',
        'custody' => 'Every upload, view, download and deletion is recorded in a chain-of-custody log.',
    ],

    'show' => [
        'preview_alt' => 'Watermarked evidence preview',
        'preview_note_copy' => 'You are seeing the watermarked view copy. Hidden photo data such as GPS location has been removed from it.',
        'preview_note_overlay' => 'This file is shown with an on-screen watermark. Download the original only when you need it.',
        'details_heading' => 'File details',
        'type' => 'Detected file type',
        'size' => 'Size',
        'uploaded_at' => 'Uploaded',
        'encryption' => 'Encryption',
        'download_note' => 'The original file is decrypted only for you. Every download is logged.',
    ],

    'custody' => [
        'heading' => 'Chain of custody',
        'intro' => 'Most recent activity first.',
        'system' => 'System',
    ],

    'actions' => [
        'back_to_report' => 'Back to report',
        'back_to_vault' => 'Back to Evidence Vault',
        'open' => 'Open',
        'download_original' => 'Download original',
        'delete' => 'Delete this evidence',
        'delete_confirm' => 'Delete this evidence file? This can be done only while the report is a draft.',
    ],

    'actions_log' => [
        'uploaded' => 'Uploaded and encrypted',
        'previewed' => 'Viewed',
        'downloaded' => 'Original downloaded',
        'deleted' => 'Deleted',
        'integrity_checked' => 'Integrity checked',
    ],

    'flash' => [
        'uploaded' => 'Evidence encrypted and saved.',
        'duplicate' => 'This upload was already received. No duplicate was created.',
        'deleted' => 'Evidence deleted.',
    ],

    'errors' => [
        'upload_failed' => 'The file did not upload completely. Please try again.',
        'empty' => 'The file is empty.',
        'type_not_allowed' => 'This file type is not allowed. Upload a JPG, PNG, WEBP, PDF, MP4, WEBM or MOV file.',
        'extension_mismatch' => 'The file name does not match its real content. Expected: :expected.',
        'too_large' => 'This file is too large. The limit for this type is :max.',
        'corrupt' => 'The file seems damaged and cannot be accepted.',
        'limit_reached' => 'This report already has the maximum of :max evidence files.',
        'report_closed' => 'Evidence can no longer be added because this report is closed.',
        'not_uploader' => 'Only the person who uploaded this evidence can delete it.',
        'locked_after_submit' => 'Evidence is locked after the report is submitted, to protect the chain of custody.',
        'integrity' => 'This evidence file failed its integrity check and was not opened.',
        'missing' => 'This evidence file is no longer available.',
        'not_configured' => 'The evidence vault is not configured yet.',
        'server' => 'Something went wrong while handling the evidence. Please try again.',
    ],
];
