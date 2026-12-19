<?php

namespace App\Http\Requests\LegalAwareness;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TopicRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    public function rules(): array
    {
        $topic = $this->route('topic');

        return [
            'slug' => ['required', 'string', 'max:120', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('topics', 'slug')->ignore($topic?->getKey())],
            'name_en' => ['required', 'string', 'max:160'],
            'name_bn' => ['required', 'string', 'max:160'],
            'description_en' => ['nullable', 'string', 'max:2000'],
            'description_bn' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
