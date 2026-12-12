<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DuplicateReportLink extends Model
{
    protected $fillable = ['report_a_id', 'report_b_id', 'match_id', 'linked_by', 'note', 'linked_at'];

    protected function casts(): array
    {
        return ['linked_at' => 'datetime'];
    }

    public function match(): BelongsTo
    {
        return $this->belongsTo(DuplicateReportMatch::class, 'match_id');
    }

    public function linker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'linked_by');
    }
}
