<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Services\MultiAdmin\OrganizationService;
use App\Support\Bangladesh;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class OrganizationController extends Controller
{
    public function __construct(private readonly OrganizationService $organizations) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'state' => ['nullable', Rule::in(['active', 'inactive'])],
            'type' => ['nullable', Rule::in(Organization::TYPES)],
        ]);

        $query = Organization::query()
            ->withCount(['activeAssignments as active_cases_count', 'assignments as total_cases_count']);

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $pattern = '%'.$search.'%';
            $query->where(fn ($q) => $q->where('name', 'like', $pattern)
                ->orWhere('name_bn', 'like', $pattern)
                ->orWhere('district', 'like', $pattern));
        }
        if (($filters['state'] ?? null) !== null) {
            $query->where('is_active', $filters['state'] === 'active');
        }
        if (! empty($filters['type'])) {
            $query->where('type', $filters['type']);
        }

        return view('admin.organizations.index', [
            'organizations' => $query->orderByDesc('is_active')->orderBy('name')->paginate(15)->withQueryString(),
            'filters' => $filters,
            'counts' => [
                'total' => Organization::query()->count(),
                'active' => Organization::query()->where('is_active', true)->count(),
                'inactive' => Organization::query()->where('is_active', false)->count(),
            ],
        ]);
    }

    public function create(): View
    {
        return view('admin.organizations.form', ['organization' => new Organization(['is_active' => true, 'type' => 'government']), 'divisions' => Bangladesh::divisions()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $organization = $this->organizations->create($request->user(), $this->validated($request));

        return redirect()->route('admin.organizations.index')
            ->with('success', __('multi_admin.organizations.created', ['name' => $organization->name]));
    }

    public function edit(Organization $organization): View
    {
        return view('admin.organizations.form', ['organization' => $organization, 'divisions' => Bangladesh::divisions()]);
    }

    public function update(Request $request, Organization $organization): RedirectResponse
    {
        $data = $this->validated($request, $organization);
        $this->organizations->update($request->user(), $organization, $data, (int) $request->validate(['version' => ['required', 'integer', 'min:1']])['version']);

        return redirect()->route('admin.organizations.index')
            ->with('success', __('multi_admin.organizations.updated'));
    }

    public function status(Request $request, Organization $organization): RedirectResponse
    {
        $data = $request->validate([
            'active' => ['required', 'boolean'],
            'version' => ['required', 'integer', 'min:1'],
        ]);
        $this->organizations->setActive($request->user(), $organization, (bool) $data['active'], (int) $data['version']);

        return back()->with('success', __($data['active'] ? 'multi_admin.organizations.activated' : 'multi_admin.organizations.deactivated'));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Organization $organization = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:160', Rule::unique('organizations', 'name')->ignore($organization?->getKey())],
            'name_bn' => ['nullable', 'string', 'max:160'],
            'type' => ['required', Rule::in(Organization::TYPES)],
            'division' => ['nullable', 'string', Rule::in(Bangladesh::divisions())],
            'district' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'],
            'contact_email' => ['nullable', 'email:rfc', 'max:190'],
            'contact_phone' => ['nullable', 'string', 'max:40', 'regex:/^[0-9+\-\s()]{5,40}$/'],
            'is_active' => ['nullable', 'boolean'],
        ]) + ['is_active' => $request->boolean('is_active')];
    }
}
