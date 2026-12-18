@extends('layouts.admin')

@section('title', __($story->exists ? 'impact.form.edit_title' : 'impact.form.create_title').' — Truth Uncovered')

@section('content')
@php
    $input = 'w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm focus:border-[#07655d] focus:outline-none focus:ring-2 focus:ring-[#07655d]/30';
    $value = fn (string $field) => old($field, $story->{$field} instanceof \DateTimeInterface ? $story->{$field}->format('Y-m-d') : $story->{$field});
    $checklist = old('privacy_checklist', $story->privacy_checklist ?? []);
    $case = $selected;
    $outcome = $case?->caseOutcome;
@endphp
<div class="max-w-6xl space-y-6">
    <a href="{{ $story->exists ? route('admin.impact-stories.show', $story) : route('admin.impact-stories.index') }}" class="inline-block text-sm font-bold text-[#07655d] hover:underline">&larr; {{ __('impact.form.back') }}</a>
    <header>
        <h1 class="text-3xl font-extrabold">{{ __($story->exists ? 'impact.form.edit_title' : 'impact.form.create_title') }}</h1>
        <p class="mt-2 max-w-3xl text-sm leading-6 text-slate-600">{{ __('impact.form.intro') }}</p>
    </header>

    @if (session('success'))<p role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 px-5 py-4 text-sm font-semibold text-emerald-800">{{ session('success') }}</p>@endif
    @if ($errors->any())
        <div role="alert" class="rounded-xl border border-red-200 bg-red-50 px-5 py-4 text-sm text-red-800"><ul class="list-disc pl-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    {{-- Section 1: case selection --}}
    <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm" aria-labelledby="case-heading">
        <h2 id="case-heading" class="text-xl font-extrabold">{{ __('impact.form.section_case') }}</h2>
        @if (! $story->exists)
            <form method="GET" action="{{ route('admin.impact-stories.create') }}" class="mt-4 flex flex-col gap-3 md:flex-row md:items-end">
                <div class="min-w-0 flex-1">
                    <label for="report-select" class="mb-2 block text-sm font-semibold">{{ __('impact.form.eligible_case') }}</label>
                    <select id="report-select" name="report" required class="{{ $input }}">
                        <option value="">{{ __('impact.form.choose_case') }}</option>
                        @foreach ($eligible as $candidate)
                            <option value="{{ $candidate->uuid }}" @selected($case?->uuid === $candidate->uuid)>{{ $candidate->reference }} — {{ \Illuminate\Support\Str::limit($candidate->title, 70) }}</option>
                        @endforeach
                    </select>
                </div>
                <button type="submit" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-300 px-5 py-3 text-sm font-bold hover:bg-slate-50">{{ __('impact.form.load_case') }}</button>
            </form>
            @if ($eligible->isEmpty())
                <p class="mt-4 rounded-xl bg-amber-50 p-4 text-sm text-amber-950">{{ __('impact.form.no_eligible') }}</p>
            @endif
        @endif

        @if ($case)
            <dl class="mt-5 grid gap-4 rounded-xl border border-teal-200 bg-[#f4f9f6] p-4 text-sm md:grid-cols-2" data-selected-case>
                <div><dt class="font-semibold text-slate-600">{{ __('impact.form.case_reference') }}</dt><dd class="font-bold">{{ $case->reference }}</dd></div>
                <div><dt class="font-semibold text-slate-600">{{ __('impact.form.case_status') }}</dt><dd>{{ $case->status->label() }}</dd></div>
                <div class="md:col-span-2"><dt class="font-semibold text-slate-600">{{ __('impact.form.case_title') }}</dt><dd class="break-words">{{ $case->title }}</dd></div>
                @if ($outcome)
                    <div><dt class="font-semibold text-slate-600">{{ __('impact.outcomes.type') }}</dt><dd>{{ __('impact.outcome_types.'.$outcome->outcome_type) }} · {{ __('impact.outcomes.statuses.'.$outcome->verification_status) }}</dd></div>
                    <div><dt class="font-semibold text-slate-600">{{ __('impact.outcomes.date') }}</dt><dd>{{ $outcome->outcome_date?->format('d M Y') }}</dd></div>
                    <div class="md:col-span-2"><dt class="font-semibold text-slate-600">{{ __('impact.outcomes.public_summary') }}</dt><dd class="whitespace-pre-line break-words">{{ $outcome->public_summary_en }}</dd></div>
                @endif
                <div class="md:col-span-2"><dt class="font-semibold text-slate-600">{{ __('impact.form.eligibility') }}</dt><dd class="font-semibold text-emerald-800">{{ __('impact.form.eligible_yes') }}</dd></div>
            </dl>
            <p class="mt-3 text-xs text-slate-500">{{ __('impact.form.private_case_notice') }}</p>
        @endif
    </section>

    @if ($case)
    <form method="POST" action="{{ $story->exists ? route('admin.impact-stories.update', $story) : route('admin.impact-stories.store') }}" class="space-y-6" data-impact-story-form>
        @csrf
        @if ($story->exists)
            @method('PUT')
            <input type="hidden" name="version" value="{{ $story->version }}">
        @else
            <input type="hidden" name="report" value="{{ $case->uuid }}">
        @endif

        {{-- Section 2: story information --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm" aria-labelledby="info-heading">
            <h2 id="info-heading" class="text-xl font-extrabold">{{ __('impact.form.section_info') }}</h2>
            <div class="mt-4 grid gap-4 md:grid-cols-3">
                <div>
                    <label for="category" class="mb-2 block text-sm font-semibold">{{ __('impact.form.category') }}</label>
                    <select id="category" name="category" required class="{{ $input }}">
                        @foreach (\App\Enums\ReportCategory::cases() as $category)
                            <option value="{{ $category->value }}" @selected(($value('category') ?? $case->category?->value) === $category->value)>{{ $category->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="outcome_date_story" class="mb-2 block text-sm font-semibold">{{ __('impact.form.outcome_date') }}</label>
                    <input id="outcome_date_story" type="date" name="outcome_date" max="{{ now()->toDateString() }}" value="{{ $value('outcome_date') ?? $outcome?->outcome_date?->format('Y-m-d') }}" class="{{ $input }}">
                </div>
                <div></div>
                <div>
                    <label for="location_en" class="mb-2 block text-sm font-semibold">{{ __('impact.form.location_en') }}</label>
                    <input id="location_en" name="location_en" maxlength="120" value="{{ $value('location_en') }}" aria-describedby="location-help" class="{{ $input }}">
                </div>
                <div>
                    <label for="location_bn" class="mb-2 block text-sm font-semibold">{{ __('impact.form.location_bn') }}</label>
                    <input id="location_bn" name="location_bn" lang="bn" maxlength="120" value="{{ $value('location_bn') }}" class="{{ $input }}">
                </div>
                <p id="location-help" class="self-end text-xs text-slate-500">{{ __('impact.form.location_help') }}</p>
            </div>
        </section>

        {{-- Sections 3 and 4: bilingual content --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm" aria-labelledby="content-heading">
            <h2 id="content-heading" class="text-xl font-extrabold">{{ __('impact.form.section_content') }}</h2>
            <p class="mt-2 text-sm text-slate-600">{{ __('impact.form.content_help') }}</p>
            <div class="mt-5 grid gap-6 lg:grid-cols-2">
                @foreach (['en' => __('impact.form.english'), 'bn' => __('impact.form.bangla')] as $locale => $language)
                    <fieldset class="space-y-4 rounded-xl border border-slate-200 p-4" @if ($locale === 'bn') lang="bn" @endif>
                        <legend class="px-2 text-sm font-extrabold text-[#07655d]">{{ $language }}</legend>
                        <div>
                            <label for="title_{{ $locale }}" class="mb-2 block text-sm font-semibold">{{ __('impact.form.title') }}</label>
                            <input id="title_{{ $locale }}" name="title_{{ $locale }}" maxlength="160" @if ($locale === 'en') required minlength="5" @endif value="{{ $value('title_'.$locale) }}" class="{{ $input }}">
                            @error('title_'.$locale)<p class="mt-2 text-sm text-red-700">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="summary_{{ $locale }}" class="mb-2 block text-sm font-semibold">{{ __('impact.form.summary') }}</label>
                            <textarea id="summary_{{ $locale }}" name="summary_{{ $locale }}" rows="2" maxlength="400" class="{{ $input }}">{{ $value('summary_'.$locale) }}</textarea>
                            @error('summary_'.$locale)<p class="mt-2 text-sm text-red-700">{{ $message }}</p>@enderror
                        </div>
                        @foreach (\App\Models\ImpactStory::SECTIONS as $section)
                            <div>
                                <label for="{{ $section }}_{{ $locale }}" class="mb-2 block text-sm font-semibold">{{ __('impact.form.sections.'.$section) }}@if ($section === 'impact') <span class="font-normal text-slate-500">({{ __('impact.form.optional') }})</span>@endif</label>
                                <textarea id="{{ $section }}_{{ $locale }}" name="{{ $section }}_{{ $locale }}" rows="4" maxlength="5000" class="{{ $input }} leading-7">{{ $value($section.'_'.$locale) }}</textarea>
                                @error($section.'_'.$locale)<p class="mt-2 text-sm text-red-700">{{ $message }}</p>@enderror
                            </div>
                        @endforeach
                    </fieldset>
                @endforeach
            </div>
        </section>

        {{-- Section 5: privacy review --}}
        <section class="rounded-2xl border border-amber-200 bg-[#fffbeb] p-6" aria-labelledby="privacy-heading">
            <h2 id="privacy-heading" class="text-xl font-extrabold text-[#92400e]">{{ __('impact.form.section_privacy') }}</h2>
            <p class="mt-2 text-sm leading-6 text-[#92400e]">{{ __('impact.form.privacy_help') }}</p>
            <div class="mt-4 grid gap-2 md:grid-cols-2">
                @foreach (\App\Models\ImpactStory::CHECKLIST as $item)
                    <label class="flex min-h-11 items-start gap-3 rounded-lg bg-white p-3 text-sm">
                        <input type="hidden" name="privacy_checklist[{{ $item }}]" value="0">
                        <input type="checkbox" name="privacy_checklist[{{ $item }}]" value="1" class="mt-0.5 h-5 w-5 shrink-0" @checked((bool) ($checklist[$item] ?? false))>
                        <span>{{ __('impact.checklist.'.$item) }}</span>
                    </label>
                @endforeach
            </div>
            @error('privacy_checklist')<p class="mt-3 text-sm font-semibold text-red-700">{{ $message }}</p>@enderror
            @error('privacy')<p class="mt-3 text-sm font-semibold text-red-700">{{ $message }}</p>@enderror
        </section>

        {{-- Section 6: actions --}}
        <div class="flex flex-wrap gap-3 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <button type="submit" name="intent" value="draft" class="inline-flex min-h-11 items-center rounded-xl border border-[#07655d] px-5 py-3 text-sm font-bold text-[#07655d] hover:bg-[#eff7f2]">{{ __('impact.form.save_draft') }}</button>
            <button type="submit" name="intent" value="preview" class="inline-flex min-h-11 items-center rounded-xl border border-slate-300 px-5 py-3 text-sm font-bold hover:bg-slate-50">{{ __('impact.form.preview') }}</button>
            <button type="submit" name="intent" value="submit" class="inline-flex min-h-11 items-center rounded-xl bg-[#07655d] px-5 py-3 text-sm font-bold text-white hover:bg-[#054e48]">{{ __('impact.form.submit_review') }}</button>
            <a href="{{ $story->exists ? route('admin.impact-stories.show', $story) : route('admin.impact-stories.index') }}" class="inline-flex min-h-11 items-center rounded-xl px-5 py-3 text-sm font-bold text-slate-600 hover:bg-slate-100">{{ __('multi_admin.common.cancel') }}</a>
        </div>
    </form>
    @endif
</div>
@endsection
