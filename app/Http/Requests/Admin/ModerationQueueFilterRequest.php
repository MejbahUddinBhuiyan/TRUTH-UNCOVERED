<?php

namespace App\Http\Requests\Admin;

use App\Enums\FlagReason;
use App\Enums\ModerationPriority;
use App\Enums\ModerationStatus;
use App\Enums\ReportCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ModerationQueueFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:150'],
            'category' => ['nullable', 'string', Rule::in(ReportCategory::values())],
            'reason' => ['nullable', 'string', Rule::in(FlagReason::values())],
            'priority' => ['nullable', 'string', Rule::in(ModerationPriority::values())],
            'status' => ['nullable', 'string', Rule::in(ModerationStatus::values())],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'min_flags' => ['nullable', 'integer', 'min:1', 'max:500'],
            'sort' => ['nullable', 'string', Rule::in(['priority', 'newest', 'oldest', 'most_flagged'])],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
