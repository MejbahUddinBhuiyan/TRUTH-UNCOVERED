<?php

namespace App\Http\Requests\Reports;

use App\Enums\IdentityDisplayMode;
use App\Enums\ReportCategory;
use App\Models\Institution;
use App\Rules\BribeAmount;
use App\Support\Bangladesh;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function isSubmitting(): bool
    {
        return $this->input('action') === 'submit' || $this->boolean('submit');
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('institution_uuid') && ! $this->filled('institution_id')) {
            $institutionId = Institution::query()
                ->active()
                ->where('uuid', $this->input('institution_uuid'))
                ->value('id');

            if ($institutionId !== null) {
                $this->merge(['institution_id' => $institutionId]);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $submitting = $this->isSubmitting();
        $requiredOrNullable = $submitting ? 'required' : 'nullable';

        return [
            'action' => ['sometimes', 'string', Rule::in(['draft', 'submit'])],
            'submit' => ['sometimes', 'boolean'],
            'client_draft_uuid' => ['nullable', 'uuid'],

            // Prevent ordinary citizens from setting verification or approval states.
            'status' => ['prohibited'],
            'case_stage' => ['prohibited'],
            'case_stage_version' => ['prohibited'],
            'reference' => ['prohibited'],
            'submitted_at' => ['prohibited'],
            'user_id' => ['prohibited'],

            'title' => [$requiredOrNullable, 'string', $submitting ? 'min:5' : 'min:1', 'max:200'],
            'category' => [$requiredOrNullable, 'string', Rule::in(ReportCategory::values())],
            'bribe_amount' => ['nullable', new BribeAmount($this->input('category'))],
            'description' => [$requiredOrNullable, 'string', $submitting ? 'min:20' : 'min:1', 'max:10000'],

            'incident_date' => [$requiredOrNullable, 'date_format:Y-m-d', 'before_or_equal:today'],
            'incident_time' => ['nullable', 'date_format:H:i'],

            'division' => [$requiredOrNullable, 'string', Rule::in(Bangladesh::divisions())],
            'district' => [$requiredOrNullable, 'string', 'max:100'],
            'upazila_or_location' => ['nullable', 'string', 'max:255'],

            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],

            'institution_uuid' => ['nullable', 'uuid', Rule::exists('institutions', 'uuid')->where('is_active', true)],
            'institution_id' => ['nullable', 'integer', Rule::exists('institutions', 'id')->where('is_active', true)],
            'institution_name' => ['nullable', 'string', 'max:160'],

            'identity_preference' => [
                $submitting ? 'required' : 'nullable',
                'string',
                Rule::in(IdentityDisplayMode::values()),
            ],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $division = $this->input('division');
            $district = $this->input('district');

            if ($district !== null && $district !== '' && ($division === null || $division === '')) {
                $validator->errors()->add(
                    'division',
                    __('report_making.validation.division_required_with_district')
                );

                return;
            }

            if (
                is_string($division) && $division !== ''
                && is_string($district) && $district !== ''
                && ! Bangladesh::districtBelongsTo($district, $division)
            ) {
                $validator->errors()->add(
                    'district',
                    __('report_making.validation.district_division_mismatch')
                );
            }

            $hasLat = $this->filled('latitude');
            $hasLng = $this->filled('longitude');
            if ($hasLat !== $hasLng) {
                $missingField = $hasLat ? 'longitude' : 'latitude';
                $validator->errors()->add(
                    $missingField,
                    __('report_making.validation.coordinates_pair_required')
                );
            }

            if (! $this->isSubmitting()) {
                $hasAnyContent = collect([
                    'title',
                    'category',
                    'description',
                    'incident_date',
                    'division',
                    'district',
                    'upazila_or_location',
                    'latitude',
                    'longitude',
                    'institution_id',
                    'institution_name',
                ])->contains(fn (string $field) => $this->filled($field));

                if (! $hasAnyContent) {
                    $validator->errors()->add(
                        'title',
                        __('report_making.validation.draft_empty')
                    );
                }
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.prohibited' => __('report_making.validation.status_prohibited'),
            'reference.prohibited' => __('report_making.validation.reference_prohibited'),
            'title.required' => __('report_making.validation.title_required'),
            'title.min' => __('report_making.validation.title_min'),
            'category.required' => __('report_making.validation.category_required'),
            'category.in' => __('report_making.validation.category_invalid'),
            'description.required' => __('report_making.validation.description_required'),
            'description.min' => __('report_making.validation.description_min'),
            'incident_date.required' => __('report_making.validation.incident_date_required'),
            'incident_date.before_or_equal' => __('report_making.validation.incident_date_future'),
            'division.required' => __('report_making.validation.division_required'),
            'division.in' => __('report_making.validation.division_invalid'),
            'district.required' => __('report_making.validation.district_required'),
            'identity_preference.required' => __('report_making.validation.identity_required'),
        ];
    }
}
