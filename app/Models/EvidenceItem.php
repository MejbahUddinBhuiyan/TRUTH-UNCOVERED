<?php

namespace App\Models;

use App\Enums\EvidenceKind;
use Database\Factories\EvidenceItemFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

/**
 * One encrypted evidence file attached to a citizen report (Member-2).
 *
 * Holds metadata only. Bytes are read and written exclusively through
 * App\Services\Evidence\EvidenceVaultService.
 *
 * @property EvidenceKind $kind
 */
class EvidenceItem extends Model
{
    /** @use HasFactory<EvidenceItemFactory> */
    use HasFactory, SoftDeletes;

    /**
     * Every column is set by EvidenceVaultService, never from request input.
     */
    protected $guarded = ['*'];

    /**
     * Internal ids and all key / storage material never leave the server.
     */
    protected $hidden = [
        'id',
        'report_id',
        'uploaded_by',
        'deleted_by',
        'storage_key',
        'wrapped_key',
        'key_id',
        'watermark_storage_key',
        'watermark_wrapped_key',
        'idempotency_key',
    ];

    protected function casts(): array
    {
        return [
            'kind' => EvidenceKind::class,
            'size_bytes' => 'integer',
            'watermark_size_bytes' => 'integer',
            'encryption_version' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (EvidenceItem $item): void {
            if (empty($item->uuid)) {
                $item->uuid = (string) Str::uuid();
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(Report::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function accessLogs(): HasMany
    {
        return $this->hasMany(EvidenceAccessLog::class)->latest('created_at')->latest('id');
    }

    public function scopeForReport(Builder $query, Report $report): Builder
    {
        return $query->where('report_id', $report->id);
    }

    public function hasWatermarkCopy(): bool
    {
        return $this->watermark_storage_key !== null;
    }

    public function humanSize(): string
    {
        return Number::fileSize($this->size_bytes, precision: 1);
    }

    /**
     * Safe download name: never derived from user input, so no header injection.
     */
    public function downloadName(): string
    {
        return 'evidence-'.substr($this->uuid, 0, 8).'.'.$this->extension;
    }
}
