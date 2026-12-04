<?php

namespace App\Http\Requests\Trust;

use App\Enums\InstitutionCategory;
use App\Support\Bangladesh;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Search, filter and pagination parameters for institution lists.
 */
class InstitutionFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', Rule::in(InstitutionCategory::values())],
            'division' => ['nullable', Rule::in(Bangladesh::divisions())],
            'district' => ['nullable', Rule::in(Bangladesh::districts())],
            'status' => ['nullable', Rule::in(['scored', 'insufficient_data', 'no_data'])],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'between:1,50'],
        ];
    }

    public function filters(): array
    {
        return $this->safe()->only(['q', 'category', 'division', 'district', 'status']);
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? 12);
    }
}
