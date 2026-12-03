<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class PublicCaseSummary extends Model
{
    protected $fillable = [
        'reference',
        'title',
        'summary',
        'category',
        'division',
        'district',
        'institution_name',
        'incident_date',
        'approval_status',
        'visibility',
        'published_at',
    ];

    protected function casts(): array
    {
        return [
            'incident_date' => 'date',
            'published_at' => 'datetime',
        ];
    }

    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query
            ->where('approval_status', 'approved')
            ->where('visibility', 'published')
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }
}
