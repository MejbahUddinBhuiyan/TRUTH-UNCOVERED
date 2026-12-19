<?php

namespace App\Http\Requests\Heatmap;

use App\Enums\ReportCategory;
use App\Support\Bangladesh;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IncidentHeatmapRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $division = $this->input('division');
        $districts = is_string($division) && $division !== ''
            ? Bangladesh::districts($division)
            : Bangladesh::districts();

        return [
            'place' => ['nullable', 'string', 'max:100'],
            'division' => ['nullable', 'string', Rule::in(Bangladesh::divisions())],
            'district' => ['nullable', 'string', Rule::in($districts)],
            'category' => ['nullable', 'string', Rule::in(ReportCategory::values())],
            'start_date' => ['bail', 'nullable', 'string', 'date_format:Y-m-d'],
            'end_date' => [
                'bail',
                'nullable',
                'string',
                'date_format:Y-m-d',
                Rule::when(
                    is_string($this->input('start_date')) && $this->filled('start_date'),
                    'after_or_equal:start_date'
                ),
            ],
        ];
    }
}
