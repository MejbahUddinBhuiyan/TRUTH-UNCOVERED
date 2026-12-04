<?php

namespace App\Http\Requests\Trust;

use App\Enums\OutcomeClassification;
use App\Enums\VerificationState;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Create or edit a SYNTHETIC case outcome fixture. Admin only.
 */
class OutcomeFixtureRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isAdmin();
    }

    public function rules(): array
    {
        $required = $this->isMethod('PATCH') ? 'sometimes' : 'required';

        return [
            'institution_uuid' => [$required, 'uuid', Rule::exists('institutions', 'uuid')],
            'case_uuid' => ['nullable', 'uuid'],
            'verification_state' => [$required, Rule::in(VerificationState::values())],
            'outcome' => [$required, Rule::in(OutcomeClassification::values())],
            'effective_date' => [$required, 'date_format:Y-m-d', 'before_or_equal:today'],
            'response_days' => ['nullable', 'integer', 'between:0,3650'],
            'review_note' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                $existing = $this->route('outcome');

                $state = $this->input('verification_state', $existing?->verification_state?->value);
                $outcome = $this->input('outcome', $existing?->outcome?->value);

                // A final outcome only makes sense once a case is verified.
                if ($state !== VerificationState::Verified->value
                    && $outcome !== null
                    && $outcome !== OutcomeClassification::Pending->value) {
                    $validator->errors()->add('outcome', __('trust.validation.outcome_needs_verified'));
                }
            },
        ];
    }
}
