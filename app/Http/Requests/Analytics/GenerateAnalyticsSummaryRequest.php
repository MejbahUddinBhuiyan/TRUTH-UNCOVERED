<?php

namespace App\Http\Requests\Analytics;

use Illuminate\Validation\Rule;

class GenerateAnalyticsSummaryRequest extends IncidentAnalyticsRequest
{
    public function rules(): array
    {
        return parent::rules() + ['language' => ['required', 'string', Rule::in(['en', 'bn'])]];
    }
}
