<?php

namespace App\Models;

use App\Enums\FlagReason;
use App\Enums\FlagReviewStatus;
use Database\Factories\ReportFlagFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReportFlag extends Model
{
    /** @use HasFactory<ReportFlagFactory> */
    use HasFactory;

    protected $fillable = [
        'report_id',
        'flagged_by_user_id',
        'moderation_case_id',
        'reason',
        'additional_details',
        'review_status',
        'active_lock_token',
        'reviewed_by',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'reason' => FlagReason::class,
            'review_status' => FlagReviewStatus::class,
            'reviewed_at' => 'datetime',
        ];
    }

    public static function lockTokenFor(int $reportId, int $userId): string
    {
        return "{$reportId}:{$userId}";
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(Report::class);
    }

    public function flagger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'flagged_by_user_id');
    }

    public function moderationCase(): BelongsTo
    {
        return $this->belongsTo(ModerationCase::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('review_status', FlagReviewStatus::Pending->value);
    }
}
