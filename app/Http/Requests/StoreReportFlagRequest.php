<?php

namespace App\Http\Requests;

use App\Enums\FlagReason;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreReportFlagRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $maxDetails = (int) config('moderation.max_explanation_length', 1000);

        return [
            'reason' => ['required', 'string', Rule::in(FlagReason::values())],
            'additional_details' => ['nullable', 'string', "max:{$maxDetails}"],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required' => __('moderation.validation.reason_required'),
            'reason.in' => __('moderation.validation.reason_invalid'),
            'additional_details.max' => __('moderation.validation.details_max', [
                'max' => (int) config('moderation.max_explanation_length', 1000),
            ]),
        ];
    }
}
