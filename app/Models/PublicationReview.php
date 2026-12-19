<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A private, explicitly prepared public summary and its separate approval gates. */
class PublicationReview extends Model
{
    protected $guarded = ['*'];

    protected $hidden = [
        'aggregate_bribe_amount', 'monetary_authorization_basis',
        'monetary_authorized_by', 'monetary_authorized_at',
    ];

    protected $attributes = [
        'approval_status' => 'pending',
        'publication_requested' => false,
        'privacy_cleared' => false,
        'version' => 0,
    ];

    protected function casts(): array
    {
        return [
            'incident_date' => 'date',
            'aggregate_bribe_amount' => 'decimal:2',
            'monetary_authorized_at' => 'datetime',
            'publication_requested' => 'boolean',
            'privacy_cleared' => 'boolean',
            'authorized_at' => 'datetime',
            'privacy_cleared_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'revoked_at' => 'datetime',
            'version' => 'integer',
        ];
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(Report::class);
    }

    public function authorizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'authorized_by');
    }

    public function privacyReviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'privacy_cleared_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
