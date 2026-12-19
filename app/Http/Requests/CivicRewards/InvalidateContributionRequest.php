<?php

namespace App\Http\Requests\CivicRewards;

use Illuminate\Foundation\Http\FormRequest;

class InvalidateContributionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() === true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('reason'))) {
            $this->merge([
                'reason' => trim(preg_replace('/\s+/u', ' ', strip_tags($this->input('reason'))) ?? ''),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
            'block_reapproval' => ['nullable', 'boolean'],
        ];
    }
}
