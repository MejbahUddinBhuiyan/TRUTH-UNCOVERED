<?php

namespace App\Http\Requests\CitizenVerification\Admin;

class RevokeCitizenVerificationRequest extends DecisionRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->versionRules() + [
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
            'confirm' => ['accepted'],
        ];
    }
}
