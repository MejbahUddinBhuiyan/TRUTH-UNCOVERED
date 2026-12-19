<?php

namespace App\Http\Requests\Evidence;

use App\Services\Evidence\EvidenceVaultService;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Coarse checks only. The precise per-type checks (real MIME type from the
 * file's bytes, extension match, per-kind size limit, structure) happen in
 * App\Services\Evidence\FileInspector, because they depend on the detected type.
 */
class StoreEvidenceRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Authorization is done in the controller with EvidenceItemPolicy::create.
        return true;
    }

    protected function prepareForValidation(): void
    {
        $header = $this->header('Idempotency-Key');

        if ($header !== null && ! $this->filled('idempotency_key')) {
            $this->merge(['idempotency_key' => $header]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $maxKb = app(EvidenceVaultService::class)->inspector()->largestLimitKb();

        return [
            'file' => ['required', 'file', 'max:'.$maxKb],
            'description' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['nullable', 'uuid'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'file' => __('evidence.form.file'),
            'description' => __('evidence.form.description'),
        ];
    }
}
