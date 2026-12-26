<?php

namespace App\Models;

use App\Enums\CivicContributionType;
use App\Enums\CivicTransactionType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class CivicPointTransaction extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'uuid',
        'user_id',
        'contribution_type',
        'contribution_reference',
        'active_award_lock_key',
        'points',
        'transaction_type',
        'status',
        'reversed_transaction_id',
        'award_reason',
        'administrator_note',
        'administrator_id',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'contribution_type' => CivicContributionType::class,
            'transaction_type' => CivicTransactionType::class,
            'points' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $tx): void {
            if (empty($tx->uuid)) {
                $tx->uuid = (string) Str::uuid();
            }
            if ($tx->created_at === null) {
                $tx->created_at = now();
            }
        });
    }

    public static function awardLockKeyFor(CivicContributionType $type, string $reference): string
    {
        return $type->value.':'.$reference;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function administrator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'administrator_id');
    }

    public function reversedTransaction(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversed_transaction_id');
    }

    public function reversalEntry(): HasOne
    {
        return $this->hasOne(self::class, 'reversed_transaction_id');
    }

    public function scopeActiveAwards(Builder $query): Builder
    {
        return $query
            ->where('transaction_type', CivicTransactionType::Award->value)
            ->where('status', 'active');
    }
}
