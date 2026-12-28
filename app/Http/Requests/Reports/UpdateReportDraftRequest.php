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

class UpdateReportDraftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function isSubmittingAfterSave(): bool
    {
        return $this->input('action') === 'submit';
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
        return [
            'action' => ['sometimes', 'string', Rule::in(['draft', 'submit'])],

            // Prevent ordinary citizens from setting verification or approval states.
            'status' => ['prohibited'],
            'case_stage' => ['prohibited'],
            'case_stage_version' => ['prohibited'],
            'reference' => ['prohibited'],
            'submitted_at' => ['prohibited'],
            'user_id' => ['prohibited'],

            'title' => ['sometimes', 'nullable', 'string', 'max:200'],
            'category' => ['sometimes', 'nullable', 'string', Rule::in(ReportCategory::values())],
            'bribe_amount' => ['sometimes', 'nullable', new BribeAmount(
                $this->input('category', $this->route('report')?->category?->value)
            )],
            'description' => ['sometimes', 'nullable', 'string', 'max:10000'],

            'incident_date' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'incident_time' => ['sometimes', 'nullable', 'date_format:H:i'],

            'division' => ['sometimes', 'nullable', 'string', Rule::in(Bangladesh::divisions())],
            'district' => ['sometimes', 'nullable', 'string', 'max:100'],
            'upazila_or_location' => ['sometimes', 'nullable', 'string', 'max:255'],

            'latitude' => ['sometimes', 'nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['sometimes', 'nullable', 'numeric', 'between:-180,180'],

            'institution_uuid' => ['sometimes', 'nullable', 'uuid', Rule::exists('institutions', 'uuid')->where('is_active', true)],
            'institution_id' => ['sometimes', 'nullable', 'integer', Rule::exists('institutions', 'id')->where('is_active', true)],
            'institution_name' => ['sometimes', 'nullable', 'string', 'max:160'],

            'identity_preference' => ['sometimes', 'nullable', 'string', Rule::in(IdentityDisplayMode::values())],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $report = $this->route('report');

            $division = $this->has('division')
                ? $this->input('division')
                : $report?->division;
            $district = $this->has('district')
                ? $this->input('district')
                : $report?->district;

            if (
                is_string($district) && $district !== ''
                && (! is_string($division) || $division === '')
            ) {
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

            $lat = $this->has('latitude') ? $this->input('latitude') : $report?->latitude;
            $lng = $this->has('longitude') ? $this->input('longitude') : $report?->longitude;
            $hasLat = $lat !== null && $lat !== '';
            $hasLng = $lng !== null && $lng !== '';
            if ($hasLat !== $hasLng) {
                $missingField = $hasLat ? 'longitude' : 'latitude';
                $validator->errors()->add(
                    $missingField,
                    __('report_making.validation.coordinates_pair_required')
                );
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
            'category.in' => __('report_making.validation.category_invalid'),
            'incident_date.before_or_equal' => __('report_making.validation.incident_date_future'),
            'division.in' => __('report_making.validation.division_invalid'),
        ];
    }
}
