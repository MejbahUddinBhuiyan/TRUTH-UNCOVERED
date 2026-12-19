<?php

namespace App\Http\Requests\LegalAwareness;

use App\Models\Article;
use App\Rules\SafeExternalUrl;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveArticleRequest extends FormRequest
{
    public function authorize(): bool
    {
        $article = $this->route('article');

        return $article instanceof Article
            ? Gate::forUser($this->user())->allows('update', $article)
            : Gate::forUser($this->user())->allows('create', Article::class);
    }

    public function rules(): array
    {
        $article = $this->route('article');
        $ignoreId = $article instanceof Article ? $article->getKey() : null;
        $submissionKey = $this->input('submission_key');

        if (! $ignoreId && is_string($submissionKey) && Str::isUuid($submissionKey) && $this->user()) {
            $ignoreId = Article::query()
                ->where('author_id', $this->user()->getKey())
                ->where('submission_key', $submissionKey)
                ->value('id');
        }

        return [
            'article_category_id' => ['required', 'integer', Rule::exists('article_categories', 'id')],
            'slug' => ['nullable', 'string', 'max:190', 'regex:/^[\p{L}\p{M}\p{N}]+(?:-[\p{L}\p{M}\p{N}]+)*$/u', Rule::unique('articles', 'slug')->ignore($ignoreId)],
            'title_en' => ['required', 'string', 'min:5', 'max:200'],
            'title_bn' => ['nullable', 'string', 'max:200'],
            'excerpt_en' => ['nullable', 'string', 'max:2000'],
            'excerpt_bn' => ['nullable', 'string', 'max:2000'],
            'body_en' => ['required', 'string', 'max:100000'],
            'body_bn' => ['nullable', 'string', 'max:100000'],
            'topics' => ['nullable', 'array', 'max:30'],
            'topics.*' => ['required', 'integer', 'distinct', Rule::exists('topics', 'id')],
            'sources_en' => ['nullable', 'array', 'max:10'],
            'sources_en.*' => ['array:label,url'],
            'sources_en.*.label' => ['nullable', 'string', 'max:200'],
            'sources_en.*.url' => ['nullable', 'string', 'max:2048', new SafeExternalUrl],
            'sources_bn' => ['nullable', 'array', 'max:10'],
            'sources_bn.*' => ['array:label,url'],
            'sources_bn.*.label' => ['nullable', 'string', 'max:200'],
            'sources_bn.*.url' => ['nullable', 'string', 'max:2048', new SafeExternalUrl],
            'intent' => ['required', Rule::in($this->isMethod('POST')
                ? ['draft', 'preview', 'publish']
                : ['draft', 'preview', 'publish', 'update'])],
            'submission_key' => $this->isMethod('POST') ? ['required', 'uuid'] : ['prohibited'],
            'version' => $this->isMethod('POST') ? ['prohibited'] : ['required', 'integer', 'min:1'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                foreach (['sources_en', 'sources_bn'] as $locale) {
                    $sources = $this->input($locale);
                    if (! is_array($sources)) {
                        continue;
                    }
                    foreach ($sources as $index => $source) {
                        if (! is_array($source)) {
                            continue;
                        }
                        $hasLabel = filled($source['label'] ?? null);
                        $hasUrl = filled($source['url'] ?? null);
                        if ($hasLabel !== $hasUrl) {
                            $validator->errors()->add($locale.'.'.$index, __('legal.validation.source_pair'));
                        }
                    }
                }
            },
        ];
    }
}
