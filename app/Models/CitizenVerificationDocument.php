<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * Metadata of one encrypted NID image. Soft-deleted = ciphertext erased.
 * Bytes are read only through NidDocumentStorageService after authorization.
 */
class CitizenVerificationDocument extends Model
{
    use SoftDeletes;

    protected $guarded = ['*'];

    protected $hidden = ['id', 'verification_request_id', 'storage_key', 'wrapped_key', 'key_id', 'sha256'];

    protected function casts(): array
    {
        return [
            'file_size' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'encryption_version' => 'integer',
            'uploaded_at' => 'datetime',
            'retention_until' => 'datetime',
            'retention_hold' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $document): void {
            if (empty($document->uuid)) {
                $document->uuid = (string) Str::uuid();
            }
        });
    }

    public function verificationRequest(): BelongsTo
    {
        return $this->belongsTo(CitizenVerificationRequest::class, 'verification_request_id');
    }
}
