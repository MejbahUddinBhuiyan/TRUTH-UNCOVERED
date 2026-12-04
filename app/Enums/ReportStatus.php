<?php

namespace App\Enums;

/**
 * Lifecycle states of a citizen incident report.
 *
 * Citizens create reports in `draft` and finalize them to `submitted`.
 * Verification states (`verified`, `action_taken`, `closed`, `rejected`)
 * belong strictly to authorized review workflows (Module 2).
 */
enum ReportStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case UnderReview = 'under_review';
    case NeedsInfo = 'needs_info';
    case Verified = 'verified';
    case ActionTaken = 'action_taken';
    case Closed = 'closed';
    case Rejected = 'rejected';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function isDraft(): bool
    {
        return $this === self::Draft;
    }

    public function isEditableByReporter(): bool
    {
        return $this === self::Draft;
    }

    public function isDeletableByReporter(): bool
    {
        return $this === self::Draft;
    }

    public function isSubmitted(): bool
    {
        return $this !== self::Draft;
    }

    public function label(): string
    {
        return __('report_making.statuses.'.$this->value);
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Draft => 'bg-slate-100 text-slate-700 border-slate-200',
            self::Submitted => 'bg-[#e6f4ef] text-[#07655d] border-[#bfe2d6]',
            self::UnderReview => 'bg-amber-50 text-amber-800 border-amber-200',
            self::NeedsInfo => 'bg-orange-50 text-orange-800 border-orange-200',
            self::Verified => 'bg-emerald-50 text-emerald-800 border-emerald-200',
            self::ActionTaken => 'bg-teal-50 text-teal-800 border-teal-200',
            self::Closed => 'bg-slate-100 text-slate-800 border-slate-300',
            self::Rejected => 'bg-rose-50 text-rose-800 border-rose-200',
        };
    }
}
