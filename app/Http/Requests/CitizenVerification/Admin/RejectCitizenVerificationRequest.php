<?php

namespace App\Http\Requests\CitizenVerification\Admin;

use App\Services\CitizenVerification\VerificationReviewService;
use Illuminate\Validation\Rule;

class RejectCitizenVerificationRequest extends DecisionRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->versionRules() + [
            'reason' => ['required', 'string', Rule::in(VerificationReviewService::REJECTION_REASONS)],
            'citizen_feedback' => ['required', 'string', 'min:10', 'max:500'],
            'internal_note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
