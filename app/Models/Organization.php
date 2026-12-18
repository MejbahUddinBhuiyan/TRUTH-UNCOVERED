<?php

namespace App\Models;

use Database\Factories\OrganizationFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * A responsible organization a verified case can be referred to.
 * Not the same thing as the reported Institution.
 */
class Organization extends Model
{
    /** @use HasFactory<OrganizationFactory> */
    use HasFactory;

    public const TYPES = ['government', 'local_government', 'regulator', 'utility', 'ngo', 'other'];

    protected $fillable = [
        'name', 'name_bn', 'type', 'division', 'district', 'description',
        'contact_email', 'contact_phone', 'is_active',
    ];

    protected $hidden = ['id', 'contact_email', 'contact_phone', 'created_by', 'updated_by'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'version' => 'integer'];
    }

    protected static function booted(): void
    {
        static::creating(function (Organization $organization): void {
            $organization->uuid ??= (string) Str::uuid();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(ReportOrganizationAssignment::class);
    }

    public function activeAssignments(): HasMany
    {
        return $this->assignments()->whereNotNull('active_lock');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** Localized display name; falls back to English. */
    public function displayName(?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        return $locale === 'bn' && filled($this->name_bn) ? $this->name_bn : $this->name;
    }
}
