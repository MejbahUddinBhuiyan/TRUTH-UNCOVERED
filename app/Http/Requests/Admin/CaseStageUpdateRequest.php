<?php

namespace App\Http\Requests\Admin;

use App\Enums\CaseStage;
use App\Models\Report;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CaseStageUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        if (! ($this->user()?->isAdmin() ?? false)) {
            return false;
        }

        $report = $this->route('report');
        abort_if($report instanceof Report && $report->isDraft(), 404);

        return true;
    }

    public function rules(): array
    {
        return [
            ...($this->expectsJson() ? [] : ['confirmed' => ['accepted']]),
            'case_stage' => ['required', 'string', Rule::in(CaseStage::values())],
            'explanation' => ['required', 'string', 'min:10', 'max:2000'],
            'private_notes' => ['nullable', 'string', 'max:2000'],
            'revision' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/'],
        ];
    }

    public function messages(): array
    {
        return [
            'case_stage.*' => __('cases.validation.stage'),
            'explanation.*' => __('cases.validation.explanation'),
            'private_notes.*' => __('cases.validation.private_notes'),
            'revision.*' => __('cases.validation.revision'),
            'confirmed.*' => __('cases.ui.confirm_stage_reviewed'),
        ];
    }
}
