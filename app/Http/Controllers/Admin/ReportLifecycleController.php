<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ReportStatus;
use App\Http\Controllers\Controller;
use App\Models\Report;
use App\Services\AdminReportLifecycleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ReportLifecycleController extends Controller
{
    public function update(Request $request, Report $report, AdminReportLifecycleService $lifecycle): RedirectResponse
    {
        abort_if($report->isDraft(), 404);

        $validated = $request->validateWithBag('lifecycle', [
            'lifecycle_status' => ['required', 'string', Rule::in([
                ReportStatus::ActionTaken->value,
                ReportStatus::Closed->value,
            ])],
            'lifecycle_note' => ['required', 'string', 'min:10', 'max:2000'],
            'lifecycle_revision' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/'],
        ], [
            'lifecycle_status.*' => __('admin.lifecycle.validation.status'),
            'lifecycle_note.*' => __('admin.lifecycle.validation.note'),
            'lifecycle_revision.*' => __('admin.lifecycle.validation.revision'),
        ]);

        try {
            $lifecycle->transition(
                $report,
                $request->user(),
                ReportStatus::from($validated['lifecycle_status']),
                $validated['lifecycle_note'],
                $validated['lifecycle_revision']
            );
        } catch (ValidationException $exception) {
            $fields = ['status' => 'lifecycle_status', 'note' => 'lifecycle_note'];
            $errors = [];
            foreach ($exception->errors() as $field => $messages) {
                $errors[$fields[$field] ?? $field] = $messages;
            }

            throw ValidationException::withMessages($errors)->errorBag('lifecycle');
        }

        return redirect()->route('admin.reports.show', $report)
            ->with('success', __('admin.lifecycle.saved'));
    }
}
