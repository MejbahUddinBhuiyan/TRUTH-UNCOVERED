<?php

namespace App\Models;

use App\Enums\ModerationAction;
use App\Enums\ModerationVisibility;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ModerationDecision extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'moderation_case_id',
        'report_id',
        'administrator_id',
        'action',
        'previous_visibility',
        'new_visibility',
        'decision_reason',
        'confirms_violation',
        'target_user_id',
        'violation_scope',
        'overturned_at',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'action' => ModerationAction::class,
            'previous_visibility' => ModerationVisibility::class,
            'new_visibility' => ModerationVisibility::class,
            'confirms_violation' => 'boolean',
            'overturned_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function moderationCase(): BelongsTo
    {
        return $this->belongsTo(ModerationCase::class);
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(Report::class);
    }

    public function administrator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'administrator_id');
    }

    public function targetUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'target_user_id');
    }
}
