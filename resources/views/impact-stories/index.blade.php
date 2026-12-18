@extends('layouts.site')

@section('title', __('impact.public.title').' — Truth Uncovered')
@section('meta_description', __('impact.public.description'))

@push('meta')
    <link rel="canonical" href="{{ route('impact-stories.index') }}">
@endpush

@section('content')
@php $input = 'w-full rounded-xl border border-slate-300 bg-white px-4 py-3 outline-none focus:border-[#07655d] focus:ring-2 focus:ring-[#07655d]/30'; @endphp

<section class="bg-gradient-to-br from-[#f1f8f4] to-[#e3f0e9] py-16">
    <div class="mx-auto max-w-7xl px-5">
        <p class="text-sm font-bold uppercase tracking-widest text-[#07655d]">{{ __('impact.public.eyebrow') }}</p>
        <h1 class="mt-4 text-4xl font-extrabold leading-tight text-[#102f3a] sm:text-5xl">{{ __('impact.public.title') }}</h1>
        <p class="mt-5 max-w-3xl text-lg leading-8 text-slate-600">{{ __('impact.public.description') }}</p>
    </div>
</section>

<section class="mx-auto max-w-7xl px-5 py-12">
    <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm md:p-8">
        <h2 class="text-xl font-extrabold">{{ __('impact.public.filters') }}</h2>
        <form method="GET" action="{{ route('impact-stories.index') }}" class="mt-6 grid gap-5 md:grid-cols-2 xl:grid-cols-3">
            <div class="md:col-span-2 xl:col-span-3">
                <label for="search" class="mb-2 block text-sm font-bold">{{ __('impact.public.search') }}</label>
                <input id="search" type="search" name="search" maxlength="100" value="{{ $filters['search'] ?? '' }}" class="{{ $input }}">
            </div>
            <div>
                <label for="category" class="mb-2 block text-sm font-bold">{{ __('impact.public.category') }}</label>
                <select id="category" name="category" class="{{ $input }}"><option value="">{{ __('impact.public.all') }}</option>
                    @foreach (\App\Enums\ReportCategory::cases() as $category)<option value="{{ $category->value }}" @selected(($filters['category'] ?? '') === $category->value)>{{ $category->label() }}</option>@endforeach
                </select>
            </div>
            <div>
                <label for="location" class="mb-2 block text-sm font-bold">{{ __('impact.public.location') }}</label>
                <select id="location" name="location" class="{{ $input }}"><option value="">{{ __('impact.public.all') }}</option>
                    @foreach ($locations as $location)<option value="{{ $location }}" @selected(($filters['location'] ?? '') === $location)>{{ $location }}</option>@endforeach
                </select>
            </div>
            <div>
                <label for="outcome_type" class="mb-2 block text-sm font-bold">{{ __('impact.public.outcome_type') }}</label>
                <select id="outcome_type" name="outcome_type" class="{{ $input }}"><option value="">{{ __('impact.public.all') }}</option>
                    @foreach (\App\Models\CaseOutcome::TYPES as $type)<option value="{{ $type }}" @selected(($filters['outcome_type'] ?? '') === $type)>{{ __('impact.outcome_types.'.$type) }}</option>@endforeach
                </select>
            </div>
            <div>
                <label for="from" class="mb-2 block text-sm font-bold">{{ __('impact.public.from') }}</label>
                <input id="from" type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="{{ $input }}">
            </div>
            <div>
                <label for="to" class="mb-2 block text-sm font-bold">{{ __('impact.public.to') }}</label>
                <input id="to" type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="{{ $input }}">
                @error('to')<p class="mt-2 text-sm text-red-700">{{ $message }}</p>@enderror
            </div>
            <div class="flex flex-wrap items-end gap-3">
                <button type="submit" class="inline-flex min-h-11 items-center rounded-xl bg-[#07655d] px-6 py-3 font-bold text-white hover:bg-[#054e48]">{{ __('impact.public.apply') }}</button>
                <a href="{{ route('impact-stories.index') }}" class="inline-flex min-h-11 items-center rounded-xl border border-slate-300 px-6 py-3 font-bold text-slate-700 hover:bg-slate-50">{{ __('impact.public.clear') }}</a>
            </div>
        </form>
    </div>

    <div class="mt-10">
        <h2 class="text-2xl font-extrabold text-[#102f3a]">{{ trans_choice('impact.public.results', $stories->total(), ['count' => $stories->total()]) }}</h2>
        @if ($stories->isEmpty())
            <div class="mt-6 rounded-3xl border border-dashed border-slate-300 bg-white p-10 text-center">
                <p class="text-lg font-bold">{{ __('impact.public.empty') }}</p>
                <p class="mt-2 text-slate-600">{{ __('impact.public.empty_help') }}</p>
            </div>
        @else
            <div class="mt-6 grid gap-6 md:grid-cols-2 lg:grid-cols-3">
                @foreach ($stories as $story)
                    @include('impact-stories._card', ['story' => $story])
                @endforeach
            </div>
            <div class="mt-8">{{ $stories->links() }}</div>
        @endif
    </div>

    <aside class="mt-12 rounded-3xl border border-amber-200 bg-[#fffbeb] p-6 leading-7 text-[#92400e]">
        <h2 class="font-extrabold">{{ __('impact.public.disclaimer_heading') }}</h2>
        <p class="mt-2">{{ __('impact.public.disclaimer') }}</p>
    </aside>
</section>
@endsection
