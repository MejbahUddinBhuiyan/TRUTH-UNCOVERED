<?php

namespace App\Http\Requests\LegalAwareness;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PublicArticleFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:150'],
            'category' => ['nullable', 'string', Rule::exists('article_categories', 'slug')],
            'topic' => ['nullable', 'string', Rule::exists('topics', 'slug')],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /** @return array<string, mixed> */
    public function filters(): array
    {
        return $this->safe()->only(['search', 'category', 'topic']);
    }
}
