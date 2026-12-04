<?php

namespace App\Models;

use App\Enums\InstitutionCategory;
use Database\Factories\InstitutionFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class Institution extends Model
{
    /** @use HasFactory<InstitutionFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'category',
        'division',
        'district',
        'description',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'category' => InstitutionCategory::class,
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Institution $institution) {
            if (empty($institution->uuid)) {
                $institution->uuid = (string) Str::uuid();
            }
        });
    }

    /**
     * Public URLs and API routes use the UUID, never the numeric id.
     */
    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function caseOutcomes(): HasMany
    {
        return $this->hasMany(VerifiedCaseOutcome::class);
    }

    public function trustScore(): HasOne
    {
        return $this->hasOne(InstitutionTrustScore::class);
    }

    public function trustContributions(): HasMany
    {
        return $this->hasMany(TrustScoreContribution::class);
    }

    public function trustAuditLogs(): HasMany
    {
        return $this->hasMany(TrustScoreAuditLog::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Search and filter, shared by the API and the web pages.
     *
     * @param  array{q?: ?string, category?: ?string, division?: ?string, district?: ?string, status?: ?string}  $filters
     */
    public function scopeFilter(Builder $query, array $filters): Builder
    {
        $term = trim((string) ($filters['q'] ?? ''));

        if ($term !== '') {
            $query->where('name', 'like', '%'.$term.'%');
        }

        foreach (['category', 'division', 'district'] as $field) {
            if (! empty($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        $status = $filters['status'] ?? null;

        if ($status === 'no_data') {
            // Never calculated yet also means "no data".
            $query->where(fn (Builder $q) => $q
                ->whereDoesntHave('trustScore')
                ->orWhereHas('trustScore', fn (Builder $t) => $t->where('status', 'no_data')));
        } elseif (! empty($status)) {
            $query->whereHas('trustScore', fn (Builder $t) => $t->where('status', $status));
        }

        return $query;
    }
}
