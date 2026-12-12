<?php

namespace App\Http\Requests\CitizenVerification\Admin;

class ApproveCitizenVerificationRequest extends DecisionRequest
{
    public const CHECKLIST = ['readable', 'document_visible', 'suitable', 'consistent', 'no_issue'];

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->versionRules() + [
            'review_confirmed' => ['accepted'],
            'checklist' => ['required', 'array', 'size:'.count(self::CHECKLIST)],
            'checklist.*' => ['string', 'distinct', 'in:'.implode(',', self::CHECKLIST)],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
