<?php

namespace App\Http\Requests\CitizenVerification\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Shared base: every admin decision carries the version of the request the
 * form was opened with (optimistic concurrency check).
 */
abstract class DecisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Admin middleware + CitizenVerificationRequestPolicy::review in the controller.
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    protected function versionRules(): array
    {
        return ['version' => ['required', 'integer', 'min:0']];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'version.required' => __('verification.errors.stale_decision'),
            'review_confirmed.accepted' => __('verification.errors.review_confirmation_required'),
            'checklist.required' => __('verification.errors.checklist_required'),
            'checklist.size' => __('verification.errors.checklist_required'),
            'reason.required' => __('verification.errors.reason_required'),
            'reason.in' => __('verification.errors.reason_required'),
            'reason.min' => __('verification.errors.reason_length'),
            'citizen_feedback.required' => __('verification.errors.feedback_required'),
            'citizen_feedback.min' => __('verification.errors.feedback_required'),
            'confirm.accepted' => __('verification.errors.revoke_confirmation_required'),
        ];
    }
}
