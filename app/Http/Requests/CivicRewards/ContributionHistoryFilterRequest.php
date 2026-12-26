<?php

namespace App\Http\Requests\CivicRewards;

use App\Enums\CivicContributionType;
use App\Enums\CivicTransactionType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ContributionHistoryFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && ! $this->user()->isAdmin();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'contribution_type' => [
                'nullable',
                'string',
                Rule::in(array_map(fn (CivicContributionType $type): string => $type->value, CivicContributionType::cases())),
            ],
            'transaction_type' => [
                'nullable',
                'string',
                Rule::in(array_map(fn (CivicTransactionType $type): string => $type->value, CivicTransactionType::cases())),
            ],
            'status' => ['nullable', 'string', Rule::in(['active', 'reversed'])],
            'from_date' => ['nullable', 'date_format:Y-m-d'],
            'to_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from_date'],
        ];
    }
}
