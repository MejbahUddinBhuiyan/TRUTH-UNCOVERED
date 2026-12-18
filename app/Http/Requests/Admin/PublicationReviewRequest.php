<?php

namespace App\Http\Requests\Admin;

use App\Models\Report;
use App\Services\AdminPublicationService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PublicationReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        if (! ($this->user()?->isAdmin() ?? false)) {
            return false;
        }

        $report = $this->route('report');
        abort_if($report instanceof Report && $report->isDraft(), 404);

        return true;
    }

    public function rules(): array
    {
        $rules = [
            'action' => ['required', 'string', Rule::in(AdminPublicationService::ACTIONS)],
            'version' => ['required', 'integer', 'min:0'],
            'reason' => ['required', 'string', 'min:10', 'max:2000'],
        ];

        if ($this->input('action') === 'save_draft') {
            $rules += AdminPublicationService::publicFieldRules();
        }
        if ($this->input('action') === 'authorize') {
            $rules['authorization_basis'] = ['required', 'string', 'min:10', 'max:2000'];
        }
        if ($this->input('action') === 'authorize_monetary') {
            $rules['monetary_authorization_basis'] = ['required', 'string', 'min:10', 'max:2000'];
        }
        if (in_array($this->input('action'), ['publish', 'revoke', 'authorize_monetary', 'revoke_monetary'], true)) {
            $rules['confirmation'] = ['required', 'accepted'];
        }

        return $rules;
    }

    public function messages(): array
    {
        $messages = [
            'action.*' => __('admin.publication.validation.invalid_action'),
            'version.*' => __('admin.publication.validation.stale'),
            'reason.*' => __('admin.publication.validation.reason'),
            'authorization_basis.*' => __('admin.publication.validation.authorization'),
            'monetary_authorization_basis.*' => __('admin.publication.validation.monetary_authorization'),
            'confirmation.*' => __('admin.publication.validation.confirmation'),
        ];
        foreach (array_keys(AdminPublicationService::publicFieldRules()) as $field) {
            $messages[$field.'.*'] = __('admin.publication.validation.invalid_field');
            $messages[$field.'.required'] = __('admin.publication.validation.summary_required');
        }

        return $messages;
    }
}
