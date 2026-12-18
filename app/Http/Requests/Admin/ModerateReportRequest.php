<?php

namespace App\Http\Requests\Admin;

use App\Enums\ModerationAction;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ModerateReportRequest extends FormRequest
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
            'action' => ['required', 'string', Rule::in(ModerationAction::decisionValues())],
            'reason' => ['required', 'string', "min:{$minLen}", "max:{$maxLen}"],
            'version' => ['required', 'integer', 'min:1'],
            'confirm_violation' => ['sometimes', 'boolean'],
            'violation_scope' => ['nullable', 'string', Rule::in(['report_author', 'flag_misuse'])],
            'target_user_id' => ['nullable', 'integer', 'exists:users,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'action.required' => __('moderation.validation.action_required'),
            'action.in' => __('moderation.validation.action_invalid'),
            'reason.required' => __('moderation.validation.decision_reason_required'),
            'reason.min' => __('moderation.validation.decision_reason_length'),
            'reason.max' => __('moderation.validation.decision_reason_length'),
            'version.required' => __('moderation.validation.version_required'),
        ];
    }
}
