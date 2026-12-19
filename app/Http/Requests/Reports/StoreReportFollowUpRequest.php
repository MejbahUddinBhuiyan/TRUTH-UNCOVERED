<?php

namespace App\Http\Requests\Reports;

use App\Models\Report;
use App\Services\Reports\ReportFollowUpService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class StoreReportFollowUpRequest extends FormRequest
{
    public function authorize(): bool
    {
        $report = $this->route('report');

        return $report instanceof Report && Gate::allows('submitFollowUp', $report);
    }

    protected function prepareForValidation(): void
    {
        // Check actual bytes as well as the header, which clients can omit or lie about.
        $bodyBytes = strlen($this->getContent());
        $structuredBytes = strlen(json_encode($this->all(), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) ?: '');
        // PHP may not retain raw multipart bytes. Count uploaded bytes too, even
        // though attachments are subsequently rejected as unsupported input.
        $fileBytes = array_sum(array_map(
            fn ($file): int => $file instanceof UploadedFile && $file->isValid() ? (int) $file->getSize() : 0,
            Arr::flatten($this->allFiles())
        ));
        $declaredBytes = $this->header('Content-Length');
        abort_if(max($bodyBytes, $structuredBytes + $fileBytes, is_numeric($declaredBytes) ? (int) $declaredBytes : 0)
            > ReportFollowUpService::MAX_REQUEST_BYTES, 413, __('cases.errors.request_too_large'));

        if (is_string($this->input('content'))) {
            $this->merge(['content' => ReportFollowUpService::normalizeContent($this->input('content'))]);
        }

        $header = $this->header('Idempotency-Key');
        if ($header !== null && ! $this->filled('idempotency_key')) {
            $this->merge(['idempotency_key' => $header]);
        }
        if (is_string($this->input('idempotency_key'))) {
            $this->merge(['idempotency_key' => strtolower($this->input('idempotency_key'))]);
        }
    }

    public function rules(): array
    {
        return [
            'content' => ['required', 'string', 'min:'.ReportFollowUpService::MIN_CONTENT_LENGTH, 'max:'.ReportFollowUpService::MAX_CONTENT_LENGTH],
            'idempotency_key' => ['required', 'uuid'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            // _token is framework CSRF metadata, not a follow-up attribute.
            foreach (array_diff(array_keys($this->all()), ['content', 'idempotency_key', '_token']) as $field) {
                $validator->errors()->add($field, __('cases.validation.unsupported_field'));
            }

            $header = $this->header('Idempotency-Key');
            if ($header !== null && strtolower($header) !== $this->input('idempotency_key')) {
                $validator->errors()->add('idempotency_key', __('cases.validation.idempotency_mismatch'));
            }
        });
    }

    public function messages(): array
    {
        return [
            'content.*' => __('cases.validation.follow_up_content'),
            'idempotency_key.*' => __('cases.validation.follow_up_key'),
        ];
    }
}
