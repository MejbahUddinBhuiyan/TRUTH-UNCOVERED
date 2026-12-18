<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** Documented outcome of a case, used to support Impact Stories. */
class CaseOutcome extends Model
{
    public const TYPES = [
        'corrective_action_completed', 'service_restored', 'complaint_resolved', 'safety_issue_addressed',
        'administrative_action_taken', 'process_improved', 'other',
    ];

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    protected $guarded = ['id'];

    protected $hidden = ['id', 'report_id', 'internal_explanation', 'supporting_reference', 'recorded_by', 'verified_by', 'verification_note'];

    protected function casts(): array
    {
        return ['outcome_date' => 'date', 'verified_at' => 'datetime', 'version' => 'integer'];
    }

    protected static function booted(): void
    {
        static::creating(fn (CaseOutcome $outcome) => $outcome->uuid ??= (string) Str::uuid());
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(Report::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function isApproved(): bool
    {
        return $this->verification_status === self::APPROVED;
    }

    public function publicSummary(?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        return $locale === 'bn' && filled($this->public_summary_bn) ? $this->public_summary_bn : $this->public_summary_en;
    }
}
