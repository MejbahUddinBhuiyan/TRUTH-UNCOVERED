<?php

namespace App\Http\Requests\LegalAwareness;

use App\Models\Article;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LegalArticleFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', Rule::in(Article::STATUSES)],
            'category' => ['nullable', 'integer', Rule::exists('article_categories', 'id')],
            'topic' => ['nullable', 'integer', Rule::exists('topics', 'id')],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /** @return array<string, mixed> */
    public function filters(): array
    {
        return $this->safe()->only(['search', 'status', 'category', 'topic']);
    }
}
