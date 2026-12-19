<?php

namespace App\Http\Requests\CitizenVerification\Admin;

class StartCitizenVerificationReviewRequest extends DecisionRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->versionRules();
    }
}
