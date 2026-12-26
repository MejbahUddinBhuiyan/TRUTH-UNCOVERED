<?php

namespace App\Enums;

enum CivicTransactionType: string
{
    case Award = 'award';
    case Reversal = 'reversal';
    case Adjustment = 'adjustment';

    public function label(): string
    {
        return __('civic_rewards.transaction_types.'.$this->value);
    }
}
