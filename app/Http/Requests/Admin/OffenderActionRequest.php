<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserModerationActionType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OffenderActionRequest extends FormRequest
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
        $maxDays = (int) config('moderation.max_restriction_days', 365);

        $type = $this->input('action');
        $needsDuration = in_array($type, [
            UserModerationActionType::TemporaryReportingRestriction->value,
            UserModerationActionType::TemporaryFlaggingRestriction->value,
        ], true);

        return [
            'action' => ['required', 'string', Rule::in(UserModerationActionType::values())],
            'duration_days' => [$needsDuration ? 'required' : 'nullable', 'integer', 'min:1', "max:{$maxDays}"],
            'reason' => ['required', 'string', "min:{$minLen}", "max:{$maxLen}"],
            'related_case_uuid' => ['nullable', 'uuid', 'exists:moderation_cases,uuid'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'action.required' => __('moderation.validation.user_action_required'),
            'action.in' => __('moderation.validation.user_action_invalid'),
            'duration_days.required' => __('moderation.validation.duration_required'),
            'duration_days.min' => __('moderation.validation.duration_invalid'),
            'duration_days.max' => __('moderation.validation.duration_invalid'),
            'reason.required' => __('moderation.validation.decision_reason_required'),
            'reason.min' => __('moderation.validation.decision_reason_length'),
            'reason.max' => __('moderation.validation.decision_reason_length'),
        ];
    }
}
