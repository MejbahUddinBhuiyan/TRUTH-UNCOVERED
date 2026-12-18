@php $filterInput = 'w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm'; @endphp
<div>
    <label for="filter-reference" class="mb-2 block text-sm font-semibold">{{ __('multi_admin.filters.reference') }}</label>
    <input id="filter-reference" name="reference" maxlength="40" value="{{ $filters['reference'] ?? '' }}" class="{{ $filterInput }}">
</div>
<div>
    <label for="filter-title" class="mb-2 block text-sm font-semibold">{{ __('multi_admin.filters.title') }}</label>
    <input id="filter-title" name="title" maxlength="150" value="{{ $filters['title'] ?? '' }}" class="{{ $filterInput }}">
</div>
<div>
    <label for="filter-district" class="mb-2 block text-sm font-semibold">{{ __('multi_admin.filters.district') }}</label>
    <select id="filter-district" name="district" class="{{ $filterInput }}">
        <option value="">{{ __('multi_admin.filters.all_districts') }}</option>
        @foreach ($districts ?? [] as $district)
            <option value="{{ $district }}" @selected(($filters['district'] ?? '') === $district)>{{ $district }}</option>
        @endforeach
    </select>
</div>
<div>
    <label for="filter-organization" class="mb-2 block text-sm font-semibold">{{ __('multi_admin.filters.organization') }}</label>
    <select id="filter-organization" name="organization" class="{{ $filterInput }}">
        <option value="">{{ __('multi_admin.filters.all_organizations') }}</option>
        @foreach ($organizations ?? [] as $organization)
            <option value="{{ $organization->uuid }}" @selected(($filters['organization'] ?? '') === $organization->uuid)>{{ $organization->displayName() }}</option>
        @endforeach
    </select>
</div>
<div>
    <label for="filter-assignment" class="mb-2 block text-sm font-semibold">{{ __('multi_admin.filters.assignment') }}</label>
    <select id="filter-assignment" name="assignment" class="{{ $filterInput }}">
        <option value="">{{ __('multi_admin.common.all') }}</option>
        @foreach (['active', 'unassigned'] as $value)
            <option value="{{ $value }}" @selected(($filters['assignment'] ?? '') === $value)>{{ __('multi_admin.filters.assignment_options.'.$value) }}</option>
        @endforeach
    </select>
</div>
<div>
    <label for="filter-evidence-request" class="mb-2 block text-sm font-semibold">{{ __('multi_admin.filters.evidence_request') }}</label>
    <select id="filter-evidence-request" name="evidence_request" class="{{ $filterInput }}">
        <option value="">{{ __('multi_admin.common.all') }}</option>
        @foreach (['pending', 'responded', 'any_open', 'none'] as $value)
            <option value="{{ $value }}" @selected(($filters['evidence_request'] ?? '') === $value)>{{ __('multi_admin.filters.evidence_options.'.$value) }}</option>
        @endforeach
    </select>
</div>
<div>
    <label for="filter-date-from" class="mb-2 block text-sm font-semibold">{{ __('multi_admin.filters.date_from') }}</label>
    <input id="filter-date-from" name="date_from" type="date" value="{{ $filters['date_from'] ?? '' }}" class="{{ $filterInput }}">
</div>
<div>
    <label for="filter-date-to" class="mb-2 block text-sm font-semibold">{{ __('multi_admin.filters.date_to') }}</label>
    <input id="filter-date-to" name="date_to" type="date" value="{{ $filters['date_to'] ?? '' }}" class="{{ $filterInput }}">
</div>
