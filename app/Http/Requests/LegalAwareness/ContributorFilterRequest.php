<?php

namespace App\Http\Requests\LegalAwareness;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ContributorFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:150'],
            'state' => ['nullable', Rule::in(['approved', 'not_approved'])],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /** @return array<string, mixed> */
    public function filters(): array
    {
        return $this->safe()->only(['search', 'state']);
    }
}
