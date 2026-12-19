<?php

namespace App\Http\Requests;

use App\Enums\IdentityDisplayMode;
use App\Enums\ReportCategory;
use App\Rules\BribeAmount;
use App\Support\Bangladesh;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

class OfflineWorkspaceRequest extends FormRequest
{
    public const FIELDS = ['title', 'description', 'category', 'incident_date', 'incident_time', 'division', 'district', 'upazila_or_location', 'institution_id', 'institution_name', 'identity_preference', 'bribe_amount'];

    public const FILE_LIMITS = ['image/jpeg' => 10485760, 'image/png' => 10485760, 'image/webp' => 10485760, 'application/pdf' => 20971520, 'video/mp4' => 33554432, 'video/webm' => 33554432, 'video/quicktime' => 33554432];

    public function authorize(): bool
    {
        return $this->user() !== null && ! $this->user()->isAdmin();
    }

    public function rules(): array
    {
        return self::rulesFor($this->route()->defaults['offline_action'], $this->input('payload.category'));
    }

    public static function rulesFor(string $action, mixed $category = null): array
    {
        $rules = [
            'owner' => ['required', 'string', 'regex:/^[1-9][0-9]{0,19}$/'],
            // Optional for the legacy client; the simplified client always binds its intended email.
            'intended_email' => ['sometimes', 'required', 'string', 'email', 'max:254'],
            'account_id' => ['required_with:intended_email', 'nullable', 'uuid'],
        ];
        if ($action === 'show') {
            return $rules;
        }
        $rules['client_version'] = ['required', 'integer', 'min:1', 'max:4294967295'];
        if ($action === 'attachment') {
            $rules['file'] = ['required', 'file', 'max:32768'];

            return $rules;
        }
        if ($action === 'submit') {
            $rules['confirmed'] = ['required', 'accepted'];

            return $rules;
        }

        return $rules + [
            'client_uuid' => ['required', 'uuid'],
            'expected_server_version' => ['present', 'nullable', 'integer', 'min:1', 'max:4294967295'],
            'sync_authorized' => ['required', 'accepted'],
            'payload' => ['required', 'array:'.implode(',', self::FIELDS)],
            'payload.title' => ['nullable', 'string', 'max:200'],
            'payload.description' => ['nullable', 'string', 'max:10000'],
            'payload.category' => ['nullable', 'string', Rule::in(ReportCategory::values())],
            'payload.bribe_amount' => ['nullable', new BribeAmount($category)],
            'payload.incident_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'payload.incident_time' => ['nullable', 'date_format:H:i'],
            'payload.division' => ['nullable', 'string', Rule::in(Bangladesh::divisions())],
            'payload.district' => ['nullable', 'string', 'max:100'],
            'payload.upazila_or_location' => ['nullable', 'string', 'max:255'],
            'payload.institution_id' => ['nullable', 'integer', Rule::exists('institutions', 'id')->where('is_active', true)],
            'payload.institution_name' => ['nullable', 'string', 'max:160'],
            'payload.identity_preference' => ['nullable', 'string', Rule::in(IdentityDisplayMode::values())],
            'attachments' => ['present', 'array', 'max:20'],
            'attachments.*' => ['array:id,name,type,size,sha256'],
            'attachments.*.id' => ['required', 'uuid', 'distinct:ignore_case'],
            'attachments.*.name' => ['required', 'string', 'max:160'],
            'attachments.*.type' => ['required', 'string', Rule::in(array_keys(self::FILE_LIMITS))],
            'attachments.*.size' => ['required', 'integer', 'min:1', 'max:33554432'],
            'attachments.*.sha256' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/'],
        ];
    }

    public function withValidator(\Illuminate\Validation\Validator $validator): void
    {
        self::additionalValidation($validator, $this->all(), $this->route()->defaults['offline_action']);
    }

    public static function additionalValidation(\Illuminate\Validation\Validator $validator, array $data, string $action): void
    {
        if ($action !== 'sync') {
            return;
        }
        $validator->after(function ($validator) use ($data): void {
            $payload = is_array($data['payload'] ?? null) ? $data['payload'] : [];
            $attachments = is_array($data['attachments'] ?? null) ? $data['attachments'] : [];
            $content = Arr::except($payload, ['identity_preference', 'incident_time']);
            if (! collect($content)->contains(fn ($value) => is_scalar($value) && trim((string) $value) !== '') && $attachments === []) {
                $validator->errors()->add('payload', __('offline.errors.EMPTY_DRAFT'));
            }
            $division = $payload['division'] ?? null;
            $district = $payload['district'] ?? null;
            if (is_string($district) && $district !== '' && (! is_string($division) || ! Bangladesh::districtBelongsTo($district, $division))) {
                $validator->errors()->add('payload.district', __('report_making.validation.district_division_mismatch'));
            }
            $total = 0;
            foreach ($attachments as $index => $attachment) {
                if (! is_array($attachment)) {
                    continue;
                }
                $size = $attachment['size'] ?? null;
                $type = $attachment['type'] ?? null;
                if (is_numeric($size)) {
                    $total += (int) $size;
                    if (is_string($type) && isset(self::FILE_LIMITS[$type]) && $size > self::FILE_LIMITS[$type]) {
                        $validator->errors()->add('attachments.'.$index.'.size', __('offline.errors.ATTACHMENT_LIMIT'));
                    }
                }
            }
            if ($total > 33554432) {
                $validator->errors()->add('attachments', __('offline.errors.ATTACHMENT_LIMIT'));
            }
        });
    }

    public function messages(): array
    {
        return self::validationMessages();
    }

    public static function validationMessages(): array
    {
        return ['*' => __('offline.errors.INVALID_DATA'), 'confirmed.*' => __('offline.errors.CONFIRMATION_REQUIRED'), 'sync_authorized.*' => __('offline.errors.SYNC_CONSENT_REQUIRED')];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'code' => 'INVALID_DATA', 'message' => __('offline.errors.INVALID_DATA'), 'errors' => $validator->errors(),
        ], 422)->header('Cache-Control', 'private, no-store'));
    }
}
