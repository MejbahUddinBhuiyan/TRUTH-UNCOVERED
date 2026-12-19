<?php

namespace App\Http\Requests\LegalAwareness;

use App\Models\Article;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class ArticleActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $article = $this->route('article');
        $ability = $this->route()?->getActionMethod();

        return $article instanceof Article
            && in_array($ability, ['publish', 'unpublish', 'archive'], true)
            && Gate::forUser($this->user())->allows($ability, $article);
    }

    public function rules(): array
    {
        return [
            'version' => ['required', 'integer', 'min:1'],
        ];
    }
}
