<?php

namespace App\Http\Requests\CitizenVerification;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Coarse checks for a Verified Citizen request. The precise image checks
 * (real type, dimensions, decodability) run in NidImageInspector.
 */
class StoreCitizenVerificationRequest extends FormRequest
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
        return [
            'nid_image' => ['required', 'file', 'max:'.(int) config('citizen_verification.upload.max_kb', 5120)],
            'consent' => ['accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nid_image.required' => __('verification.errors.image_required'),
            'nid_image.file' => __('verification.errors.upload_failed'),
            'nid_image.uploaded' => __('verification.errors.upload_failed'),
            'nid_image.max' => __('verification.errors.image_too_large', ['max' => (int) round(config('citizen_verification.upload.max_kb', 5120) / 1024)]),
            'consent.accepted' => __('verification.errors.consent_required'),
        ];
    }
}
