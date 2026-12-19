<?php

namespace App\Http\Requests\Admin;

use App\Services\DuplicateDetection\DuplicateReviewService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DuplicateDecisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('review-duplicates') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $final = in_array($this->input('decision'), [DuplicateReviewService::CONFIRM, DuplicateReviewService::DISMISS], true);

        return [
            'decision' => ['required', 'string', Rule::in([
                DuplicateReviewService::CONFIRM,
                DuplicateReviewService::DISMISS,
                DuplicateReviewService::KEEP_PENDING,
            ])],
            'note' => [$final ? 'required' : 'nullable', 'string', 'min:10', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'decision.required' => __('duplicates.validation.decision_required'),
            'decision.in' => __('duplicates.validation.decision_required'),
            'note.required' => __('duplicates.validation.note_required'),
            'note.min' => __('duplicates.validation.note_min'),
            'note.max' => __('duplicates.validation.note_max'),
        ];
    }
}
