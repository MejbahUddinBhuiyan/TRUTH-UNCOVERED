@extends('layouts.admin')

@section('title', __('legal.admin.contributors.title').' — Truth Uncovered')

@section('content')
@php $input = 'w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm focus:border-[#07655d] focus:outline-none focus:ring-2 focus:ring-[#07655d]/30'; @endphp
<div class="space-y-6">
    <header>
        <h1 class="text-3xl font-extrabold">{{ __('legal.admin.contributors.title') }}</h1>
        <p class="mt-2 max-w-3xl text-sm leading-6 text-slate-600">{{ __('legal.admin.contributors.subtitle') }}</p>
    </header>

    @if (session('success'))<p role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 px-5 py-4 text-sm font-semibold text-emerald-800">{{ session('success') }}</p>@endif
    @if ($errors->any())<div role="alert" class="rounded-xl border border-red-200 bg-red-50 px-5 py-4 text-sm text-red-800"><ul class="list-disc pl-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

    <div class="grid gap-4 sm:grid-cols-2">
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm"><p class="text-sm font-semibold text-slate-600">{{ __('legal.admin.contributors.approved_count') }}</p><p class="mt-2 text-3xl font-extrabold text-[#07655d]">{{ $counts['approved'] }}</p></div>
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm"><p class="text-sm font-semibold text-slate-600">{{ __('legal.admin.contributors.not_approved_count') }}</p><p class="mt-2 text-3xl font-extrabold text-[#07655d]">{{ $counts['not_approved'] }}</p></div>
    </div>

    <form method="GET" class="grid gap-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm md:grid-cols-3">
        <div class="md:col-span-2">
            <label for="contributor-search" class="mb-2 block text-sm font-semibold">{{ __('legal.admin.contributors.search') }}</label>
            <input id="contributor-search" name="search" value="{{ $filters['search'] ?? '' }}" maxlength="150" class="{{ $input }}">
        </div>
        <div>
            <label for="contributor-state" class="mb-2 block text-sm font-semibold">{{ __('legal.admin.contributors.state') }}</label>
            <select id="contributor-state" name="state" class="{{ $input }}">
                <option value="">{{ __('legal.admin.common.all') }}</option>
                <option value="approved" @selected(($filters['state'] ?? '') === 'approved')>{{ __('legal.admin.contributors.approved') }}</option>
                <option value="not_approved" @selected(($filters['state'] ?? '') === 'not_approved')>{{ __('legal.admin.contributors.not_approved') }}</option>
            </select>
        </div>
        <div class="flex flex-wrap gap-3 md:col-span-3">
            <button type="submit" class="inline-flex min-h-11 items-center rounded-xl bg-[#07655d] px-5 py-3 text-sm font-bold text-white hover:bg-[#054e48]">{{ __('legal.admin.common.apply') }}</button>
            <a href="{{ route('admin.legal-awareness.contributors.index') }}" class="inline-flex min-h-11 items-center rounded-xl border border-slate-300 px-5 py-3 text-sm font-bold hover:bg-slate-50">{{ __('legal.admin.common.clear') }}</a>
        </div>
    </form>

    <section class="rounded-2xl border border-slate-200 bg-white shadow-sm">
        <ul class="divide-y divide-slate-100">
            @forelse ($contributors as $contributor)
                <li class="flex flex-col gap-4 p-5 xl:flex-row xl:items-center xl:justify-between">
                    <div class="min-w-0">
                        <p class="break-words text-lg font-extrabold">{{ $contributor->name }}</p>
                        <p class="break-words text-sm text-slate-600">{{ $contributor->email }}</p>
                        @if ($contributor->activeContributorApproval)
                            <p class="mt-1 text-xs text-slate-500">{{ __('legal.admin.contributors.approved_on', ['date' => $contributor->activeContributorApproval->approved_at?->timezone('Asia/Dhaka')->format('d M Y') ?? '—']) }}</p>
                            @if ($contributor->activeContributorApproval->approval_reason)<p class="mt-1 text-xs text-slate-500">{{ __('legal.admin.contributors.reason') }}: {{ $contributor->activeContributorApproval->approval_reason }}</p>@endif
                        @endif
                    </div>
                    @if ($contributor->activeContributorApproval)
                        <form method="POST" action="{{ route('admin.legal-awareness.contributors.revoke', $contributor) }}" class="flex w-full flex-col gap-2 sm:flex-row xl:max-w-xl">
                            @csrf
                            <label class="sr-only" for="revoke-reason-{{ $contributor->id }}">{{ __('legal.admin.contributors.revocation_reason') }}</label>
                            <input id="revoke-reason-{{ $contributor->id }}" name="reason" required minlength="5" maxlength="1000" placeholder="{{ __('legal.admin.contributors.revocation_reason') }}" class="{{ $input }}">
                            <button type="submit" class="inline-flex min-h-11 shrink-0 items-center justify-center rounded-xl border border-red-300 px-4 py-2 text-sm font-bold text-red-800 hover:bg-red-50">{{ __('legal.admin.contributors.revoke') }}</button>
                        </form>
                    @else
                        <form method="POST" action="{{ route('admin.legal-awareness.contributors.approve', $contributor) }}" class="flex w-full flex-col gap-2 sm:flex-row xl:max-w-xl">
                            @csrf
                            <label class="sr-only" for="approval-reason-{{ $contributor->id }}">{{ __('legal.admin.contributors.approval_reason') }}</label>
                            <input id="approval-reason-{{ $contributor->id }}" name="reason" maxlength="1000" placeholder="{{ __('legal.admin.contributors.approval_reason') }}" class="{{ $input }}">
                            <button type="submit" class="inline-flex min-h-11 shrink-0 items-center justify-center rounded-xl bg-[#07655d] px-4 py-2 text-sm font-bold text-white hover:bg-[#054e48]">{{ __('legal.admin.contributors.approve') }}</button>
                        </form>
                    @endif
                </li>
            @empty
                <li class="p-8 text-center"><p class="font-bold">{{ __('legal.admin.contributors.empty') }}</p></li>
            @endforelse
        </ul>
    </section>
    {{ $contributors->links() }}
</div>
@endsection
