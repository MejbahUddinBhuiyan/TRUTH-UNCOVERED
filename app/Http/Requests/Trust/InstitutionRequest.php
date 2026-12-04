<?php

namespace App\Http\Requests\Trust;

use App\Enums\InstitutionCategory;
use App\Support\Bangladesh;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Create (POST) or update (PATCH/PUT) an institution. Admin only.
 */
class InstitutionRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Route middleware already checks the policy; this is a second guard.
        return (bool) $this->user()?->isAdmin();
    }

    public function rules(): array
    {
        $required = $this->isMethod('PATCH') ? 'sometimes' : 'required';

        return [
            'name' => [$required, 'string', 'min:3', 'max:160'],
            'category' => [$required, Rule::in(InstitutionCategory::values())],
            'division' => [$required, Rule::in(Bangladesh::divisions())],
            'district' => [$required, Rule::in(Bangladesh::districts())],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                $institution = $this->route('institution');

                $division = $this->input('division', $institution?->division);
                $district = $this->input('district', $institution?->district);

                if ($division && $district && ! Bangladesh::districtBelongsTo($district, $division)) {
                    $validator->errors()->add('district', __('trust.validation.district_mismatch'));
                }
            },
        ];
    }
}
