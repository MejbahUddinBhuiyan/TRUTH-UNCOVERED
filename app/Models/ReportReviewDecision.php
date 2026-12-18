<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReportReviewDecision extends Model
{
    public const UPDATED_AT = null;

    public const REJECTION_CATEGORIES = [
        'insufficient_evidence', 'duplicate_report', 'outside_scope', 'unverifiable_information',
        'incomplete_details', 'privacy_or_safety_risk', 'inappropriate_content', 'other',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(Report::class);
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }
}
