<?php

namespace App\Http\Requests\Reports;

use App\Enums\ReportCategory;
use App\Enums\ReportStatus;
use App\Support\Bangladesh;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReportFilterRequest extends FormRequest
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
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'string', Rule::in(ReportStatus::values())],
            'category' => ['nullable', 'string', Rule::in(ReportCategory::values())],
            'division' => ['nullable', 'string', Rule::in(Bangladesh::divisions())],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
