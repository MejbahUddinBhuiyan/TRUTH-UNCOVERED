<?php

namespace App\Http\Requests\Trust;

use App\Enums\InstitutionCategory;
use App\Support\Bangladesh;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Compare either a hand-picked list (2–5 UUIDs) or every institution
 * matching category / division / district filters (at least one).
 */
class TrustCompareRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'institutions' => ['nullable', 'array', 'min:2', 'max:5'],
            'institutions.*' => ['uuid', 'distinct'],
            'category' => ['nullable', Rule::in(InstitutionCategory::values())],
            'division' => ['nullable', Rule::in(Bangladesh::divisions())],
            'district' => ['nullable', Rule::in(Bangladesh::districts())],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                $hasList = ! empty($this->input('institutions'));
                $hasFilter = $this->filled('category') || $this->filled('division') || $this->filled('district');

                if (! $hasList && ! $hasFilter) {
                    $validator->errors()->add(
                        'institutions',
                        __('trust.validation.compare_needs_input')
                    );
                }
            },
        ];
    }
}
