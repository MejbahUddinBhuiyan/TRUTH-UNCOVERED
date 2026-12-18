@extends('layouts.admin')

@section('title', __('multi_admin.organizations.title').' — Truth Uncovered')

@section('content')
@php
    $input = 'w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm focus:border-[#07655d] focus:outline-none focus:ring-2 focus:ring-[#07655d]/30';
@endphp
<div class="space-y-6">
    <header class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-3xl font-extrabold">{{ __('multi_admin.organizations.title') }}</h1>
            <p class="mt-2 max-w-3xl text-sm leading-6 text-slate-600">{{ __('multi_admin.organizations.subtitle') }}</p>
        </div>
        <a href="{{ route('admin.organizations.create') }}" class="inline-flex min-h-11 items-center rounded-xl bg-[#07655d] px-5 py-3 text-sm font-bold text-white hover:bg-[#054e48]">{{ __('multi_admin.organizations.add') }}</a>
    </header>

    @if (session('success'))
        <p role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 px-5 py-4 text-sm font-semibold text-emerald-800">{{ session('success') }}</p>
    @endif
    @if ($errors->any())
        <div role="alert" class="rounded-xl border border-red-200 bg-red-50 px-5 py-4 text-sm text-red-800"><ul class="list-disc pl-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    <div class="grid gap-4 sm:grid-cols-3">
        @foreach (['total' => null, 'active' => 'active', 'inactive' => 'inactive'] as $key => $state)
            <a href="{{ route('admin.organizations.index', array_filter(['state' => $state])) }}" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm hover:border-[#07655d]">
                <p class="text-sm font-semibold text-slate-600">{{ __('multi_admin.organizations.counts.'.$key) }}</p>
                <p class="mt-2 text-3xl font-extrabold" data-org-count="{{ $key }}">{{ $counts[$key] }}</p>
            </a>
        @endforeach
    </div>

    <form method="GET" class="grid gap-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm md:grid-cols-4">
        <div class="md:col-span-2">
            <label for="org-search" class="mb-2 block text-sm font-semibold">{{ __('multi_admin.organizations.search') }}</label>
            <input id="org-search" name="search" value="{{ $filters['search'] ?? '' }}" maxlength="150" class="{{ $input }}">
        </div>
        <div>
            <label for="org-state" class="mb-2 block text-sm font-semibold">{{ __('multi_admin.organizations.state') }}</label>
            <select id="org-state" name="state" class="{{ $input }}">
                <option value="">{{ __('multi_admin.common.all') }}</option>
                <option value="active" @selected(($filters['state'] ?? '') === 'active')>{{ __('multi_admin.organizations.active') }}</option>
                <option value="inactive" @selected(($filters['state'] ?? '') === 'inactive')>{{ __('multi_admin.organizations.inactive') }}</option>
            </select>
        </div>
        <div>
            <label for="org-type" class="mb-2 block text-sm font-semibold">{{ __('multi_admin.organizations.type') }}</label>
            <select id="org-type" name="type" class="{{ $input }}">
                <option value="">{{ __('multi_admin.common.all') }}</option>
                @foreach (\App\Models\Organization::TYPES as $type)
                    <option value="{{ $type }}" @selected(($filters['type'] ?? '') === $type)>{{ __('multi_admin.organizations.types.'.$type) }}</option>
                @endforeach
            </select>
        </div>
        <div class="flex flex-wrap gap-3 md:col-span-4">
            <button type="submit" class="inline-flex min-h-11 items-center rounded-xl bg-[#07655d] px-5 py-3 text-sm font-bold text-white hover:bg-[#054e48]">{{ __('multi_admin.common.apply') }}</button>
            <a href="{{ route('admin.organizations.index') }}" class="inline-flex min-h-11 items-center rounded-xl border border-slate-300 px-5 py-3 text-sm font-bold text-slate-700 hover:bg-slate-50">{{ __('multi_admin.common.clear') }}</a>
        </div>
    </form>

    <section class="rounded-2xl border border-slate-200 bg-white shadow-sm">
        <ul class="divide-y divide-slate-100">
            @forelse ($organizations as $organization)
                <li class="flex flex-col gap-4 p-5 lg:flex-row lg:items-center lg:justify-between" data-organization-row>
                    <div class="min-w-0">
                        <p class="break-words text-lg font-extrabold">{{ $organization->name }}</p>
                        @if ($organization->name_bn)<p class="break-words text-sm leading-6 text-slate-600" lang="bn">{{ $organization->name_bn }}</p>@endif
                        <p class="mt-1 text-sm text-slate-600">
                            {{ __('multi_admin.organizations.types.'.$organization->type) }}
                            @if ($organization->district) &middot; {{ $organization->district }}@endif
                            @if ($organization->division) ({{ $organization->division }})@endif
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-3">
                        <span class="rounded-full border px-3 py-1 text-xs font-bold {{ $organization->is_active ? 'border-emerald-200 bg-emerald-50 text-emerald-900' : 'border-slate-200 bg-slate-100 text-slate-700' }}">{{ $organization->is_active ? __('multi_admin.organizations.active') : __('multi_admin.organizations.inactive') }}</span>
                        <a href="{{ route('admin.reports.index', ['organization' => $organization->uuid]) }}" class="text-sm font-semibold text-[#07655d] underline">{{ __('multi_admin.organizations.case_counts', ['active' => $organization->active_cases_count, 'total' => $organization->total_cases_count]) }}</a>
                        <a href="{{ route('admin.organizations.edit', $organization) }}" class="inline-flex min-h-11 items-center rounded-xl border border-slate-300 px-4 py-2 text-sm font-bold hover:bg-slate-50">{{ __('multi_admin.common.edit') }}</a>
                        <form method="POST" action="{{ route('admin.organizations.status', $organization) }}">
                            @csrf
                            <input type="hidden" name="version" value="{{ $organization->version }}">
                            <input type="hidden" name="active" value="{{ $organization->is_active ? 0 : 1 }}">
                            <button type="submit" class="inline-flex min-h-11 items-center rounded-xl border px-4 py-2 text-sm font-bold {{ $organization->is_active ? 'border-red-300 text-red-800 hover:bg-red-50' : 'border-emerald-300 text-emerald-800 hover:bg-emerald-50' }}">{{ $organization->is_active ? __('multi_admin.organizations.deactivate') : __('multi_admin.organizations.activate') }}</button>
                        </form>
                    </div>
                </li>
            @empty
                <li class="p-8 text-center"><p class="font-bold">{{ __('multi_admin.organizations.empty') }}</p><p class="mt-1 text-sm text-slate-600">{{ __('multi_admin.organizations.empty_help') }}</p></li>
            @endforelse
        </ul>
    </section>
    {{ $organizations->links() }}
    <p class="text-xs leading-5 text-slate-500">{{ __('multi_admin.organizations.privacy') }}</p>
</div>
@endsection
