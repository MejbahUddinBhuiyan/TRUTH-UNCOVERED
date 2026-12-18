<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class ReportOrganizationAssignment extends Model
{
    public const ASSIGNED = 'assigned';

    public const IN_PROGRESS = 'in_progress';

    public const COMPLETED = 'completed';

    public const CANCELLED = 'cancelled';

    public const REASSIGNED = 'reassigned';

    public const STATUSES = [self::ASSIGNED, self::IN_PROGRESS, self::COMPLETED, self::CANCELLED, self::REASSIGNED];

    public const ACTIVE_STATUSES = [self::ASSIGNED, self::IN_PROGRESS];

    protected $guarded = ['id'];

    protected $hidden = ['id', 'report_id', 'organization_id', 'assigned_by', 'ended_by', 'active_lock', 'reason', 'instructions'];

    protected function casts(): array
    {
        return [
            'assigned_at' => 'datetime',
            'ended_at' => 'datetime',
            'version' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (ReportOrganizationAssignment $assignment): void {
            $assignment->uuid ??= (string) Str::uuid();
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

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function assigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function events(): HasMany
    {
        return $this->hasMany(ReportAssignmentEvent::class, 'assignment_id')->orderBy('created_at')->orderBy('id');
    }

    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE_STATUSES, true);
    }
}
