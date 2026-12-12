<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class RevokeModerationActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $minLen = (int) config('moderation.min_decision_reason_length', 10);
        $maxLen = (int) config('moderation.max_decision_reason_length', 2000);

        return [
            'reason' => ['required', 'string', "min:{$minLen}", "max:{$maxLen}"],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required' => __('moderation.validation.decision_reason_required'),
            'reason.min' => __('moderation.validation.decision_reason_length'),
            'reason.max' => __('moderation.validation.decision_reason_length'),
        ];
    }
}
