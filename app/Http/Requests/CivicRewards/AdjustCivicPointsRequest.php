<?php

namespace App\Http\Requests\CivicRewards;

use Illuminate\Foundation\Http\FormRequest;

class AdjustCivicPointsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() === true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('reason'))) {
            $this->merge([
                'reason' => trim(preg_replace('/\s+/u', ' ', strip_tags($this->input('reason'))) ?? ''),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $max = (int) config('civic_rewards.max_adjustment_points', 250);

        return [
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'points_delta' => ['required', 'integer', 'not_in:0', "min:-{$max}", "max:{$max}"],
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
        ];
    }
}
