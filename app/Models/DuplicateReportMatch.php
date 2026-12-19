<?php

namespace App\Models;

use Database\Factories\DuplicateReportMatchFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use InvalidArgumentException;

class DuplicateReportMatch extends Model
{
    /** @use HasFactory<DuplicateReportMatchFactory> */
    use HasFactory;

    public const PENDING = 'pending_review';

    public const CONFIRMED = 'confirmed_duplicate';

    public const DISMISSED = 'dismissed';

    public const STATUSES = [self::PENDING, self::CONFIRMED, self::DISMISSED];

    /** Reason codes produced by the FastAPI service (never invented by an LLM). */
    public const REASON_CODES = [
        'SIMILAR_DESCRIPTION',
        'SAME_CATEGORY',
        'NEARBY_GPS',
        'SAME_AREA',
        'SAME_DISTRICT',
        'SIMILAR_TIME',
        'MISSING_PRECISE_LOCATION',
        'MISSING_INCIDENT_DATE',
    ];

    protected $fillable = [
        'report_a_id', 'report_b_id', 'detection_run_id', 'text_similarity',
        'location_similarity', 'distance_km', 'time_similarity', 'overall_similarity',
        'match_reason_codes', 'review_status',
    ];

    // reviewed_by / reviewed_at / review_note are set only by DuplicateReviewService.

    protected function casts(): array
    {
        return [
            'text_similarity' => 'float',
            'location_similarity' => 'float',
            'distance_km' => 'float',
            'time_similarity' => 'float',
            'overall_similarity' => 'float',
            'match_reason_codes' => 'array',
            'reviewed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (DuplicateReportMatch $match): void {
            if ((int) $match->report_a_id === (int) $match->report_b_id) {
                throw new InvalidArgumentException('A report cannot match itself.');
            }

            if ((int) $match->report_a_id > (int) $match->report_b_id) {
                throw new InvalidArgumentException('Report pair must be stored in canonical order (a < b).');
            }
        });
    }

    /**
     * @return array{0:int,1:int}
     */
    public static function canonicalPair(int $x, int $y): array
    {
        if ($x === $y) {
            throw new InvalidArgumentException('A report cannot match itself.');
        }

        return $x < $y ? [$x, $y] : [$y, $x];
    }

    public function reportA(): BelongsTo
    {
        return $this->belongsTo(Report::class, 'report_a_id')->withTrashed();
    }

    public function reportB(): BelongsTo
    {
        return $this->belongsTo(Report::class, 'report_b_id')->withTrashed();
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(DuplicateDetectionRun::class, 'detection_run_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function link(): HasOne
    {
        return $this->hasOne(DuplicateReportLink::class, 'match_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(DuplicateReviewEvent::class, 'match_id')->orderBy('created_at')->orderBy('id');
    }

    public function isPending(): bool
    {
        return $this->review_status === self::PENDING;
    }

    public function percent(): float
    {
        return round($this->overall_similarity * 100, 1);
    }

    /** high | possible | low (lower bound inclusive). */
    public function level(): string
    {
        $levels = config('duplicate_detection.levels');

        return match (true) {
            $this->overall_similarity >= $levels['high'] => 'high',
            $this->overall_similarity >= $levels['possible'] => 'possible',
            default => 'low',
        };
    }
}
