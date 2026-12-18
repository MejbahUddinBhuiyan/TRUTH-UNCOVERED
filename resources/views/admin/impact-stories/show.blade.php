@extends('layouts.admin')

@section('title', $story->title_en.' — '.__('impact.admin.title'))

@section('content')
@php
    $input = 'w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm focus:border-[#07655d] focus:outline-none focus:ring-2 focus:ring-[#07655d]/30';
    $when = fn ($date) => $date?->copy()->timezone('Asia/Dhaka')->format('d M Y, h:i A') ?? '—';
    $outcome = $story->caseOutcome;
@endphp
<div class="space-y-6">
    <a href="{{ route('admin.impact-stories.index') }}" class="inline-block text-sm font-bold text-[#07655d] hover:underline">&larr; {{ __('impact.form.back') }}</a>

    <header class="flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0">
            <p class="text-xs font-bold uppercase tracking-wide text-[#07655d]">{{ $story->categoryLabel() }}</p>
            <h1 class="mt-1 break-words text-3xl font-extrabold">{{ $story->title_en }}</h1>
            @if ($story->title_bn)<p class="mt-1 break-words text-xl font-bold text-slate-700" lang="bn">{{ $story->title_bn }}</p>@endif
            <p class="mt-2 text-sm text-slate-600">{{ __('impact.admin.by', ['name' => $story->author?->name ?? __('multi_admin.common.former_admin')]) }} · {{ __('impact.admin.version', ['version' => $story->version]) }}</p>
        </div>
        @include('admin.impact-stories._badge', ['status' => $story->status])
    </header>

    @if (session('success'))<p role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 px-5 py-4 text-sm font-semibold text-emerald-800">{{ session('success') }}</p>@endif
    @if ($errors->any())
        <div role="alert" class="rounded-xl border border-red-200 bg-red-50 px-5 py-4 text-sm text-red-800"><ul class="list-disc pl-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    @if ($privacyIssues !== [])
        <div class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-900" data-privacy-issues>
            <p class="font-bold">{{ __('impact.admin.privacy_issues') }}</p>
            <ul class="mt-2 list-disc pl-5">@foreach ($privacyIssues as $issue)<li>{{ __('impact.privacy_issues.'.$issue) }}</li>@endforeach</ul>
        </div>
    @endif

    <div class="grid items-start gap-6 xl:grid-cols-3">
        <div class="min-w-0 space-y-6 xl:col-span-2">
            {{-- Public preview --}}
            <section id="preview" class="scroll-mt-6 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm" aria-labelledby="preview-heading">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 id="preview-heading" class="text-xl font-extrabold">{{ __('impact.admin.preview') }}</h2>
                    <p class="text-xs text-slate-500">{{ __('impact.admin.preview_help') }}</p>
                </div>
                @foreach (['en', 'bn'] as $locale)
                    <details class="mt-4 rounded-xl border border-slate-200 p-4" @if ($loop->first) open @endif>
                        <summary class="min-h-11 cursor-pointer py-2 font-bold">{{ $locale === 'en' ? __('impact.form.english') : __('impact.form.bangla') }}</summary>
                        <div class="mt-4" @if ($locale === 'bn') lang="bn" @endif>
                            <h3 class="break-words text-2xl font-extrabold text-[#102f3a]">{{ $story->localized('title', $locale) }}</h3>
                            <p class="mt-2 text-lg leading-8 text-slate-600">{{ $story->localized('summary', $locale) }}</p>
                            <p class="mt-2 text-sm text-slate-500">{{ $story->localized('location', $locale) }}@if ($story->outcome_date) · {{ $story->outcome_date->format('d M Y') }}@endif</p>
                            <div class="mt-6">@include('impact-stories._story_body', ['story' => $story, 'locale' => $locale])</div>
                        </div>
                    </details>
                @endforeach
            </section>

            {{-- History --}}
            <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm" aria-labelledby="history-heading">
                <h2 id="history-heading" class="text-xl font-extrabold">{{ __('impact.admin.history') }}</h2>
                <ol class="mt-4 space-y-3 border-l-2 border-slate-200 pl-4 text-sm">
                    @foreach ($history as $entry)
                        <li>
                            <p class="font-semibold">{{ __('impact.history_actions.'.$entry->action) }} → {{ __('impact.statuses.'.$entry->to_status) }}</p>
                            <p class="text-xs text-slate-500">{{ $when($entry->created_at) }} · {{ $entry->actor?->name ?? __('multi_admin.common.former_admin') }} · v{{ $entry->story_version }}</p>
                            @if ($entry->comment)<p class="mt-1 whitespace-pre-line break-words text-slate-700">{{ $entry->comment }}</p>@endif
                        </li>
                    @endforeach
                </ol>
            </section>
        </div>

        <aside class="min-w-0 space-y-6">
            {{-- Internal case information --}}
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="text-lg font-extrabold">{{ __('impact.admin.related_case') }}</h2>
                <p class="mt-1 text-xs text-slate-500">{{ __('impact.form.private_case_notice') }}</p>
                <dl class="mt-3 space-y-2 text-sm">
                    <div><dt class="font-semibold text-slate-600">{{ __('impact.form.case_reference') }}</dt><dd>@if ($story->report && ! $story->report->trashed())<a href="{{ route('admin.reports.show', $story->report) }}" class="font-bold text-[#07655d] underline">{{ $story->report->reference }}</a>@else — @endif</dd></div>
                    <div><dt class="font-semibold text-slate-600">{{ __('impact.form.case_status') }}</dt><dd>{{ $story->report?->status?->label() }}</dd></div>
                    @if ($outcome)
                        <div><dt class="font-semibold text-slate-600">{{ __('impact.outcomes.type') }}</dt><dd>{{ __('impact.outcome_types.'.$outcome->outcome_type) }} · {{ __('impact.outcomes.statuses.'.$outcome->verification_status) }}</dd></div>
                        <div><dt class="font-semibold text-slate-600">{{ __('impact.outcomes.internal_explanation') }}</dt><dd class="whitespace-pre-line break-words">{{ $outcome->internal_explanation }}</dd></div>
                    @endif
                </dl>
            </section>

            {{-- Actions available to this administrator in this state --}}
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm" aria-labelledby="actions-heading" data-story-actions>
                <h2 id="actions-heading" class="text-lg font-extrabold">{{ __('impact.admin.actions') }}</h2>

                @if ($story->isEditable())
                    <a href="{{ route('admin.impact-stories.edit', $story) }}" class="mt-4 flex min-h-11 items-center justify-center rounded-xl border border-slate-300 px-4 py-2 text-sm font-bold hover:bg-slate-50">{{ __('multi_admin.common.edit') }}</a>
                    <form method="POST" action="{{ route('admin.impact-stories.submit', $story) }}" class="mt-3">
                        @csrf <input type="hidden" name="version" value="{{ $story->version }}">
                        <button type="submit" class="flex min-h-11 w-full items-center justify-center rounded-xl bg-[#07655d] px-4 py-2 text-sm font-bold text-white hover:bg-[#054e48]">{{ __('impact.form.submit_review') }}</button>
                    </form>
                @endif

                @if ($story->status === 'pending_review')
                    @if ($isAuthor)
                        <p class="mt-4 rounded-xl bg-amber-50 p-3 text-sm text-amber-950">{{ __('impact.admin.author_cannot_review') }}</p>
                    @else
                        <form method="POST" action="{{ route('admin.impact-stories.review', $story) }}" class="mt-4 space-y-3" data-review-form>
                            @csrf <input type="hidden" name="version" value="{{ $story->version }}">
                            <label for="review-comment" class="block text-sm font-semibold">{{ __('impact.admin.review_comment') }}</label>
                            <textarea id="review-comment" name="comment" rows="3" maxlength="2000" class="{{ $input }}"></textarea>
                            <label class="flex min-h-11 items-start gap-3 text-sm"><input type="checkbox" name="privacy_confirmed" value="1" class="mt-0.5 h-5 w-5 shrink-0"><span>{{ __('impact.admin.reviewer_privacy') }}</span></label>
                            <div class="grid gap-2">
                                <button type="submit" name="decision" value="approved" class="min-h-11 rounded-xl bg-[#07655d] px-4 py-2 text-sm font-bold text-white hover:bg-[#054e48]">{{ __('impact.admin.approve') }}</button>
                                <button type="submit" name="decision" value="changes_requested" class="min-h-11 rounded-xl border border-amber-300 px-4 py-2 text-sm font-bold text-amber-900 hover:bg-amber-50">{{ __('impact.admin.request_changes') }}</button>
                                <button type="submit" name="decision" value="rejected" class="min-h-11 rounded-xl border border-red-300 px-4 py-2 text-sm font-bold text-red-800 hover:bg-red-50">{{ __('impact.admin.reject') }}</button>
                            </div>
                        </form>
                    @endif
                @endif

                @if ($story->status === 'approved')
                    <form method="POST" action="{{ route('admin.impact-stories.publish', $story) }}" class="mt-4">
                        @csrf <input type="hidden" name="version" value="{{ $story->version }}">
                        <p class="mb-3 text-xs text-slate-600">{{ __('impact.admin.publish_help') }}</p>
                        <button type="submit" class="flex min-h-11 w-full items-center justify-center rounded-xl bg-[#07655d] px-4 py-2 text-sm font-bold text-white hover:bg-[#054e48]">{{ __('impact.admin.publish') }}</button>
                    </form>
                @endif

                @if ($story->status === 'published')
                    <a href="{{ route('impact-stories.show', $story->slug) }}" class="mt-4 block text-sm font-bold text-[#07655d] underline">{{ __('impact.admin.open_public') }}</a>
                    <form method="POST" action="{{ route('admin.impact-stories.withdraw', $story) }}" class="mt-4 space-y-2">
                        @csrf <input type="hidden" name="version" value="{{ $story->version }}">
                        <label for="withdraw-reason" class="block text-sm font-semibold">{{ __('impact.admin.withdraw_reason') }}</label>
                        <textarea id="withdraw-reason" name="reason" rows="2" minlength="10" maxlength="1000" required class="{{ $input }}"></textarea>
                        <button type="submit" class="flex min-h-11 w-full items-center justify-center rounded-xl border border-red-300 px-4 py-2 text-sm font-bold text-red-800 hover:bg-red-50">{{ __('impact.admin.withdraw') }}</button>
                    </form>
                @endif

                @if (! in_array($story->status, ['archived', 'pending_review'], true))
                    <details class="mt-4">
                        <summary class="min-h-11 cursor-pointer py-2 text-sm font-bold text-slate-700">{{ __('impact.admin.archive') }}</summary>
                        <form method="POST" action="{{ route('admin.impact-stories.archive', $story) }}" class="mt-2 space-y-2">
                            @csrf <input type="hidden" name="version" value="{{ $story->version }}">
                            <label for="archive-reason" class="block text-sm font-semibold">{{ __('multi_admin.common.reason') }}</label>
                            <textarea id="archive-reason" name="reason" rows="2" minlength="10" maxlength="1000" required class="{{ $input }}"></textarea>
                            <button type="submit" class="flex min-h-11 w-full items-center justify-center rounded-xl border border-slate-300 px-4 py-2 text-sm font-bold hover:bg-slate-50">{{ __('impact.admin.archive_confirm') }}</button>
                        </form>
                    </details>
                @endif
                @if ($story->status === 'archived' || $story->status === 'rejected')
                    <p class="mt-4 text-sm text-slate-600">{{ __('impact.admin.terminal_help') }}</p>
                @endif
            </section>

            <section class="rounded-2xl border border-slate-200 bg-white p-5 text-sm shadow-sm">
                <h2 class="text-lg font-extrabold">{{ __('impact.admin.checklist_state') }}</h2>
                <ul class="mt-3 space-y-1">
                    @foreach (\App\Models\ImpactStory::CHECKLIST as $item)
                        <li>{{ ($story->privacy_checklist[$item] ?? false) ? '✓' : '✗' }} {{ __('impact.checklist.'.$item) }}</li>
                    @endforeach
                </ul>
            </section>
        </aside>
    </div>
</div>
@endsection
