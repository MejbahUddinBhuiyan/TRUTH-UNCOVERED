<?php

namespace App\Models;

use Database\Factories\DuplicateDetectionRunFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DuplicateDetectionRun extends Model
{
    /** @use HasFactory<DuplicateDetectionRunFactory> */
    use HasFactory;

    public const PENDING = 'pending';

    public const PROCESSING = 'processing';

    public const COMPLETED = 'completed';

    public const FAILED = 'failed';

    public const SKIPPED = 'skipped';

    public const STATUSES = [self::PENDING, self::PROCESSING, self::COMPLETED, self::FAILED, self::SKIPPED];

    protected $fillable = [
        'report_id', 'input_fingerprint', 'processing_status', 'candidate_count',
        'match_count', 'attempt_count', 'model_name', 'model_version',
        'scoring_version', 'processed_at', 'safe_error_code',
    ];

    protected function casts(): array
    {
        return [
            'candidate_count' => 'integer',
            'match_count' => 'integer',
            'attempt_count' => 'integer',
            'processed_at' => 'datetime',
        ];
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(Report::class)->withTrashed();
    }

    public function isFailed(): bool
    {
        return $this->processing_status === self::FAILED;
    }
}
