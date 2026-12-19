<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AdminAuditLogQuery;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    public function index(Request $request, AdminAuditLogQuery $audit): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'action' => ['nullable', 'string', Rule::in(AdminAuditLogQuery::ACTIONS)],
            'administrator' => ['nullable', 'integer', 'min:1', Rule::exists('users', 'id')],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'page' => ['nullable', 'integer', 'min:1'],
        ], [
            'search.*' => __('admin.audit.validation.search'),
            'action.*' => __('admin.audit.validation.action'),
            'administrator.*' => __('admin.audit.validation.administrator'),
            'from.*' => __('admin.audit.validation.date'),
            'to.*' => __('admin.audit.validation.date'),
            'page.*' => __('admin.audit.validation.page'),
        ]);

        if (! empty($filters['from']) && ! empty($filters['to']) && $filters['from'] > $filters['to']) {
            throw ValidationException::withMessages(['to' => __('admin.audit.validation.date_order')]);
        }

        $events = $audit->filtered($filters)->paginate(25)->withQueryString()
            ->through(fn ($event) => $audit->normalize($event));

        return view('admin.audit.index', [
            'events' => $events,
            'filters' => $filters,
            'actions' => AdminAuditLogQuery::ACTIONS,
            'administrators' => $audit->administrators(),
        ]);
    }
}
