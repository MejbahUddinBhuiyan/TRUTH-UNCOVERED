<?php

namespace App\Http\Requests\CivicRewards;

use Illuminate\Foundation\Http\FormRequest;

class UpdateLeaderboardPreferenceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && ! $this->user()->isAdmin();
    }

    protected function prepareForValidation(): void
    {
        $displayName = $this->input('public_display_name');
        $cleanName = is_string($displayName)
            ? trim(preg_replace('/\s+/u', ' ', strip_tags($displayName)) ?? '')
            : null;

        $this->merge([
            'is_public' => filter_var($this->input('is_public', false), FILTER_VALIDATE_BOOLEAN),
            'public_display_name' => $cleanName === '' ? null : $cleanName,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $minLen = (int) config('civic_rewards.leaderboard.min_display_name_length', 2);
        $maxLen = (int) config('civic_rewards.leaderboard.max_display_name_length', 50);

        return [
            'is_public' => ['required', 'boolean'],
            'public_display_name' => [
                'nullable',
                'required_if:is_public,true',
                'string',
                "min:{$minLen}",
                "max:{$maxLen}",
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (is_string($value) && filter_var($value, FILTER_VALIDATE_EMAIL)) {
                        $fail(__('civic_rewards.errors.display_name_cannot_be_email'));
                    }
                },
            ],
        ];
    }
}
