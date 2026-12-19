@extends('layouts.admin')
@use('App\Rules\BribeAmount')
@use('Illuminate\Support\Facades\Validator')

@section('title', __('admin.publication.detail_title').' — Truth Uncovered')

@section('content')
@php
    $bn = app()->getLocale() === 'bn';
    $ui = $bn ? [
        'step1' => 'ধাপ ১ — নিরাপদ প্রকাশনার খসড়া',
        'step2' => 'ধাপ ২ — অনুমতি ও গোপনীয়তা',
        'step3' => 'ধাপ ৩ — অনুমোদন ও প্রকাশ',
        'source' => 'নাগরিকের দেওয়া তথ্য (শুধু অ্যাডমিনের জন্য)',
        'suggest' => 'রিপোর্ট থেকে নিরাপদ খসড়া সাজেস্ট করুন',
        'suggest_help' => 'শুধু ধরন, বিভাগ ও তারিখ ব্যবহার করা হবে। অভিযোগের বিস্তারিত, নাম, প্রতিষ্ঠান ও প্রমাণ কপি হবে না। এই বোতাম কিছু সংরক্ষণ বা প্রকাশ করে না।',
        'confirm_replace' => 'এখানে লেখা তথ্য বদলে সাজেস্ট করা খসড়া বসাতে চান? আগে সংরক্ষিত তথ্য বদলানো হবে না, যতক্ষণ না Save চাপছেন।',
        'saved' => 'সংরক্ষিত খসড়া নিচের ফর্মে দেখা যাচ্ছে। একই তথ্য আবার সংরক্ষণ করলে অনুমোদন মুছে যাবে না।',
        'not_published' => 'খসড়া সংরক্ষণ করলে তা স্বয়ংক্রিয়ভাবে প্রকাশিত হয় না।',
        'keep_notes' => 'সিদ্ধান্তের কারণ ব্যক্তিগত অডিট ইতিহাসে রাখা হয়। সফল সংরক্ষণের পরে কারণের বক্স খালি থাকা স্বাভাবিক।',
        'permission_recorded' => 'পূর্বে সংরক্ষিত অনুমতির তথ্য',
        'change_permission' => 'অনুমতি পরিবর্তন করুন (আগের অনুমোদন বাতিল হবে)',
        'needs_draft' => 'প্রথমে নিরাপদ খসড়া সংরক্ষণ করুন।',
        'needs_auth' => 'এরপর বৈধ প্রকাশনার অনুমতির ভিত্তি নথিভুক্ত করুন।',
        'needs_privacy' => 'এখন খসড়ার গোপনীয়তা যাচাই করুন।',
        'needs_approval' => 'এখন প্রকাশনার অনুমোদন দিন।',
        'ready' => 'সব শর্ত পূরণ হয়েছে। প্রকাশের আগে প্রিভিউ আবার দেখুন।',
        'saved_version' => 'সংরক্ষিত সংস্করণ',
        'not_saved' => 'সাজেস্ট করা লেখা শুধু ফর্মে আছে; এখনও সংরক্ষণ করা হয়নি।',
    ] : [
        'step1' => 'Step 1 — Prepare a safe public draft',
        'step2' => 'Step 2 — Authorization and privacy',
        'step3' => 'Step 3 — Approve and publish',
        'source' => 'Reporter-provided information (admin only)',
        'suggest' => 'Suggest safe draft from report',
        'suggest_help' => 'Uses category, broad division and incident date only. Names, original narrative, institution and evidence are not copied. This button does not save or publish anything.',
        'confirm_replace' => 'Replace the text currently in the form with safe suggestions? Saved data will not change until you press Save.',
        'saved' => 'The saved public fields are shown below. Saving identical fields will not erase completed approvals.',
        'not_published' => 'Saving a draft never publishes a report.',
        'keep_notes' => 'Decision reasons are recorded in private audit history. It is normal for reason boxes to be blank after a successful save.',
        'permission_recorded' => 'Previously recorded authorization',
        'change_permission' => 'Replace authorization (resets approvals)',
        'needs_draft' => 'Save a safe public draft first.',
        'needs_auth' => 'Record legitimate publication authorization next.',
        'needs_privacy' => 'Review the saved preview and record privacy clearance next.',
        'needs_approval' => 'Record separate publication approval next.',
        'ready' => 'Every gate is complete. Review the preview before publishing.',
        'saved_version' => 'Saved revision',
        'not_saved' => 'The suggested text is only in this form, not saved yet.',
    ];

    // After validation, only use scalar old values to prevent malformed input errors.
    $safeOld = static function (string $key, mixed $fallback = ''): mixed {
        $value = old($key, $fallback);
        return is_scalar($value) ? $value : $fallback;
    };
    $draftValue = static function (string $field, mixed $fallback = '') use ($safeOld): mixed {
        return $safeOld('action') === 'save_draft' ? $safeOld($field, $fallback) : $fallback;
    };

    $hasDraft = filled($review->title) && filled($review->summary)
        && filled($review->category) && filled($review->division);
    $hasAuthorization = (bool) $review->publication_requested
        && $review->authorized_at !== null
        && mb_strlen(trim((string) $review->authorization_basis)) >= 10;
    $hasPrivacy = (bool) $review->privacy_cleared && $review->privacy_cleared_at !== null;
    $hasApproval = $review->approval_status === 'approved'
        && $review->reviewed_at !== null && $review->revoked_at === null;
    $rawAmount = $report->getRawOriginal('bribe_amount');
    $amountValid = Validator::make(['bribe_amount' => is_float($rawAmount) ? (string) $rawAmount : $rawAmount], [
        'bribe_amount' => ['required', new BribeAmount($report->category?->value)],
    ])->passes();
    $hasMonetaryGrant = $review->monetary_authorized_at !== null;
    $canAuthorizeMonetary = $eligible && $state === 'published' && $hasDraft && $hasAuthorization
        && $hasPrivacy && $hasApproval && $amountValid
        && $review->category === $report->category?->value
        && $report->publicSummary?->category === $report->category?->value;
    foreach (['authorized', 'privacy_cleared', 'reviewed'] as $provenance) {
        $recordedAt = $review->getAttribute($provenance.'_at');
        if ($review->getAttribute($provenance.'_by') === null || $recordedAt === null || $recordedAt->isFuture()) {
            $canAuthorizeMonetary = false;
        }
    }

    $availableActions = [];
    if ($eligible) {
        if ($hasDraft && $hasAuthorization && ! $hasPrivacy) {
            $availableActions[] = 'clear_privacy';
        }
        if ($hasDraft && $hasAuthorization && $hasPrivacy && ! $hasApproval) {
            $availableActions[] = 'approve';
        }
        if ($hasDraft && $hasAuthorization && $hasPrivacy && $hasApproval) {
            $availableActions[] = 'publish';
        }
        $availableActions[] = 'reject';
    }
    if ($state === 'published') {
        $availableActions[] = 'revoke';
    }
    if ($review->publication_requested) {
        $availableActions[] = 'withdraw_authorization';
    }

    $nextMessage = ! $hasDraft ? $ui['needs_draft']
        : (! $hasAuthorization ? $ui['needs_auth']
        : (! $hasPrivacy ? $ui['needs_privacy']
        : (! $hasApproval ? $ui['needs_approval'] : $ui['ready'])));
    $categoryNames = trans('reports.category_names');
    $divisionNames = trans('reports.division_names');
@endphp

<div class="space-y-6">
    <a href="{{ route('admin.publication.index') }}" class="inline-block text-sm font-bold text-[#07655d] hover:underline">
        &larr; {{ __('admin.publication.back') }}
    </a>

    <header class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        <p class="break-all text-sm font-bold text-[#07655d]">{{ $report->reference }}</p>
        <h1 class="mt-2 text-2xl font-extrabold">{{ __('admin.publication.detail_title') }}</h1>
        <p class="mt-3 break-words font-semibold">{{ $report->title }}</p>
        <div class="mt-4 flex flex-wrap gap-3 text-xs font-semibold">
            <span class="rounded-lg border px-3 py-2 {{ $report->status?->badgeClasses() }}">{{ $report->status?->label() }}</span>
            <span class="rounded-lg bg-slate-100 px-3 py-2">{{ __('admin.publication.states.'.$state) }}</span>
        </div>
        <p class="mt-4 max-w-3xl text-sm leading-6 text-slate-600">{{ __('admin.publication.notice') }}</p>
        <a href="{{ route('admin.reports.show', $report) }}" class="mt-4 inline-block text-sm font-bold text-[#07655d] hover:underline">
            {{ __('admin.publication.internal_report') }}
        </a>
    </header>

    @if (session('success'))
        <div role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-semibold text-emerald-800">
            {{ session('success') }} {{ $ui['keep_notes'] }}
        </div>
    @endif
    @if ($errors->any())
        <div role="alert" class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800">
            <ul class="list-inside list-disc">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif
    @unless ($eligible)
        <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">{{ __('admin.publication.validation.ineligible') }}</div>
    @endunless

    {{-- At-a-glance status. Every condition is still enforced by the service. --}}
    <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        <h2 class="text-lg font-extrabold">{{ __('admin.publication.gates') }}</h2>
        <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-2 xl:grid-cols-4">
            <div class="rounded-xl bg-slate-50 p-4">
                <dt class="text-slate-600">{{ __('admin.publication.draft_heading') }}</dt>
                <dd class="mt-2 font-bold">{{ $hasDraft ? ($bn ? 'সংরক্ষিত' : 'Saved') : ($bn ? 'বাকি' : 'Missing') }}</dd>
            </div>
            <div class="rounded-xl bg-slate-50 p-4">
                <dt class="text-slate-600">{{ __('admin.publication.authorization') }}</dt>
                <dd class="mt-2 font-bold">{{ __('admin.publication.'.($hasAuthorization ? 'recorded' : 'not_recorded')) }}</dd>
            </div>
            <div class="rounded-xl bg-slate-50 p-4">
                <dt class="text-slate-600">{{ __('admin.publication.privacy') }}</dt>
                <dd class="mt-2 font-bold">{{ __('admin.publication.'.($hasPrivacy ? 'cleared' : 'not_cleared')) }}</dd>
            </div>
            <div class="rounded-xl bg-slate-50 p-4">
                <dt class="text-slate-600">{{ __('admin.publication.approval') }}</dt>
                <dd class="mt-2 font-bold">{{ __('admin.publication.approval_states.'.($review->approval_status ?: 'pending')) }}</dd>
            </div>
        </dl>
        <p class="mt-4 rounded-lg bg-slate-50 px-4 py-3 text-sm font-semibold text-[#07655d]">{{ $nextMessage }}</p>
    </section>

    <div class="grid items-start gap-6 xl:grid-cols-2">
        <section id="public-draft" class="min-w-0 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="text-xl font-extrabold">{{ $ui['step1'] }}</h2>
            <p class="mt-2 text-sm leading-6 text-slate-600">{{ $ui['suggest_help'] }}</p>

            <div class="mt-4 rounded-xl border border-slate-200 bg-slate-50 p-4 text-sm">
                <p class="font-bold">{{ $ui['source'] }}</p>
                <p class="mt-2">{{ $report->category?->label() }} · {{ $report->division }} · {{ $report->incident_date?->format('d M Y') }}</p>
                <a href="{{ route('admin.reports.show', $report) }}" class="mt-2 inline-block font-semibold text-[#07655d] hover:underline">{{ __('admin.publication.internal_report') }}</a>
            </div>

            <form id="public-draft-form" data-admin-action method="POST" action="{{ route('admin.publication.update', $report) }}" class="mt-5 space-y-4">
                @csrf
                <input type="hidden" name="action" value="save_draft">
                <input type="hidden" name="version" value="{{ (int) $review->version }}">
                <fieldset @disabled(! $eligible) class="space-y-4 disabled:opacity-60">
                    <button type="button" id="suggest-safe-public-draft"
                        data-title="{{ $suggestedDraft['title'] }}"
                        data-summary="{{ $suggestedDraft['summary'] }}"
                        data-category="{{ $suggestedDraft['category'] }}"
                        data-division="{{ $suggestedDraft['division'] }}"
                        data-date="{{ $suggestedDraft['incident_date'] }}"
                        data-confirm="{{ $ui['confirm_replace'] }}"
                        class="rounded-xl border border-[#07655d] px-4 py-3 text-sm font-bold text-[#07655d] hover:bg-slate-50">
                        {{ $ui['suggest'] }}
                    </button>
                    <div>
                        <label for="public-title" class="mb-2 block text-sm font-semibold">{{ __('admin.publication.fields.title') }}</label>
                        <input id="public-title" name="title" maxlength="200" required value="{{ $draftValue('title', $review->title ?? '') }}" class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm">
                    </div>
                    <div>
                        <label for="public-summary" class="mb-2 block text-sm font-semibold">{{ __('admin.publication.fields.summary') }}</label>
                        <textarea id="public-summary" name="summary" rows="5" maxlength="5000" required class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm">{{ $draftValue('summary', $review->summary ?? '') }}</textarea>
                    </div>
                    <div>
                        <label for="public-category" class="mb-2 block text-sm font-semibold">{{ __('admin.publication.fields.category') }}</label>
                        <select id="public-category" name="category" required class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm">
                            <option value="">{{ __('admin.publication.choose') }}</option>
                            @foreach ($categories as $category)
                                <option value="{{ $category->value }}" @selected($draftValue('category', $review->category ?? '') === $category->value)>{{ $category->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                    @foreach (['division' => 80, 'district' => 100, 'institution_name' => 160] as $field => $limit)
                        <div>
                            <label for="public-{{ $field }}" class="mb-2 block text-sm font-semibold">{{ __('admin.publication.fields.'.$field) }}</label>
                            <input id="public-{{ $field }}" name="{{ $field }}" maxlength="{{ $limit }}" @required($field === 'division') value="{{ $draftValue($field, $review->$field ?? '') }}" class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm">
                        </div>
                    @endforeach
                    <div>
                        <label for="public-date" class="mb-2 block text-sm font-semibold">{{ __('admin.publication.fields.incident_date') }}</label>
                        <input id="public-date" name="incident_date" type="date" value="{{ $draftValue('incident_date', $review->incident_date?->format('Y-m-d') ?? '') }}" class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm">
                    </div>
                    <div>
                        <label for="draft-reason" class="mb-2 block text-sm font-semibold">{{ __('admin.publication.reason') }}</label>
                        <textarea id="draft-reason" name="reason" rows="2" minlength="10" maxlength="2000" required class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm">{{ $safeOld('action') === 'save_draft' ? $safeOld('reason') : '' }}</textarea>
                        <p class="mt-2 text-xs text-slate-500">{{ __('admin.publication.reason_help') }}</p>
                    </div>
                    <button type="submit" class="rounded-xl bg-[#07655d] px-5 py-3 text-sm font-bold text-white hover:bg-[#054f49]">{{ __('admin.publication.actions.save_draft') }}</button>
                    <p class="text-xs text-slate-500">{{ $ui['not_published'] }} {{ $ui['saved'] }}</p>
                </fieldset>
            </form>
        </section>

        <section id="public-preview" class="min-w-0 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="text-xl font-extrabold">{{ __('admin.publication.preview') }}</h2>
            <p class="mt-2 text-sm leading-6 text-slate-600">{{ __('admin.publication.preview_help') }}</p>
            @if ($review->title && $review->summary)
                <p class="mt-5 break-all text-xs font-bold text-[#07655d]">{{ $report->reference }}</p>
                <h3 class="mt-3 break-words text-2xl font-extrabold">{{ $review->title }}</h3>
                <p class="mt-5 whitespace-pre-line break-words text-sm leading-7 text-slate-700">{{ $review->summary }}</p>
                <dl class="mt-6 space-y-4 text-sm">
                    @foreach (['category', 'division', 'district', 'institution_name'] as $field)
                        @if ($review->$field)
                            <div>
                                <dt class="text-slate-500">{{ __('admin.publication.fields.'.$field) }}</dt>
                                <dd class="mt-1 break-words font-semibold">{{ $field === 'category' ? ($categoryNames[$review->$field] ?? $review->$field) : (in_array($field, ['division', 'district']) ? ($divisionNames[$review->$field] ?? $review->$field) : $review->$field) }}</dd>
                            </div>
                        @endif
                    @endforeach
                    @if ($review->incident_date)
                        <div><dt class="text-slate-500">{{ __('admin.publication.fields.incident_date') }}</dt><dd class="mt-1 font-semibold">{{ $review->incident_date->locale(app()->getLocale())->translatedFormat('d F Y') }}</dd></div>
                    @endif
                </dl>
                <p class="mt-5 rounded-xl bg-amber-50 p-4 text-sm leading-6 text-amber-900">{{ __('report_detail.privacy_notice') }}</p>
                <p class="mt-3 text-xs text-slate-500">{{ $ui['saved_version'] }}: {{ (int) $review->version }}</p>
            @else
                <p class="mt-5 rounded-xl bg-slate-50 p-4 text-sm text-slate-600">{{ __('admin.publication.no_preview') }}</p>
            @endif
            @if ($state === 'published')
                <a href="{{ route('public-reports.show', $report->reference) }}" class="mt-5 inline-block font-bold text-[#07655d] hover:underline">{{ __('admin.publication.open_public') }}</a>
            @endif
        </section>
    </div>

    <section id="publication-authorization" class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        <h2 class="text-xl font-extrabold">{{ $ui['step2'] }}</h2>
        <p class="mt-2 text-sm leading-6 text-slate-600">{{ __('admin.publication.authorization_help') }}</p>
        @if ($hasAuthorization)
            <div class="mt-4 rounded-xl bg-slate-50 p-4 text-sm">
                <p class="font-bold">{{ $ui['permission_recorded'] }} · {{ $review->authorized_at?->format('d M Y, H:i') }}</p>
                <p class="mt-2 whitespace-pre-line break-words text-slate-700">{{ $review->authorization_basis }}</p>
            </div>
        @endif

        <details class="mt-5" @if (! $hasAuthorization || $safeOld('action') === 'authorize') open @endif>
            <summary class="cursor-pointer text-sm font-bold text-[#07655d]">{{ $hasAuthorization ? $ui['change_permission'] : __('admin.publication.actions.authorize') }}</summary>
            <form data-admin-action method="POST" action="{{ route('admin.publication.update', $report) }}" class="mt-4 space-y-4">
                @csrf
                <input type="hidden" name="action" value="authorize">
                <input type="hidden" name="version" value="{{ (int) $review->version }}">
                <fieldset @disabled(! $eligible) class="space-y-4 disabled:opacity-60">
                    <div>
                        <label for="authorization-basis" class="mb-2 block text-sm font-semibold">{{ __('admin.publication.authorization_basis') }}</label>
                        <textarea id="authorization-basis" name="authorization_basis" rows="3" minlength="10" maxlength="2000" required class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm">{{ $safeOld('action') === 'authorize' ? $safeOld('authorization_basis', $review->authorization_basis ?? '') : ($review->authorization_basis ?? '') }}</textarea>
                    </div>
                    <div>
                        <label for="authorization-reason" class="mb-2 block text-sm font-semibold">{{ __('admin.publication.reason') }}</label>
                        <textarea id="authorization-reason" name="reason" rows="2" minlength="10" maxlength="2000" required class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm">{{ $safeOld('action') === 'authorize' ? $safeOld('reason') : '' }}</textarea>
                    </div>
                    <button type="submit" class="rounded-xl bg-[#07655d] px-5 py-3 text-sm font-bold text-white hover:bg-[#054f49]">{{ __('admin.publication.actions.authorize') }}</button>
                </fieldset>
            </form>
        </details>
    </section>

    <section id="publication-decisions" class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        <h2 class="text-xl font-extrabold">{{ $ui['step3'] }}</h2>
        <p class="mt-2 text-sm leading-6 text-slate-600">{{ __('admin.publication.decision_help') }}</p>
        <p class="mt-2 text-sm font-semibold text-[#07655d]">{{ $nextMessage }}</p>
        <form data-admin-action method="POST" action="{{ route('admin.publication.update', $report) }}" class="mt-5 space-y-4">
            @csrf
            <input type="hidden" name="version" value="{{ (int) $review->version }}">
            <div>
                <label for="publication-action" class="mb-2 block text-sm font-semibold">{{ __('admin.publication.action') }}</label>
                <select id="publication-action" name="action" required class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm">
                    <option value="">{{ __('admin.publication.choose') }}</option>
                    @foreach ($availableActions as $action)
                        <option value="{{ $action }}" @selected($safeOld('action') === $action)>{{ __('admin.publication.actions.'.$action) }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="decision-reason" class="mb-2 block text-sm font-semibold">{{ __('admin.publication.reason') }}</label>
                <textarea id="decision-reason" name="reason" rows="3" minlength="10" maxlength="2000" required class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm">{{ in_array($safeOld('action'), ['clear_privacy', 'approve', 'reject', 'publish', 'revoke', 'withdraw_authorization'], true) ? $safeOld('reason') : '' }}</textarea>
                <p class="mt-2 text-xs text-slate-500">{{ __('admin.publication.reason_help') }}</p>
            </div>
            <label class="flex items-start gap-3 text-sm leading-6">
                <input type="checkbox" name="confirmation" value="1" class="mt-1 h-4 w-4 shrink-0 rounded border-slate-300 accent-[#07655d]" @checked($safeOld('confirmation') === '1')>
                {{ __('admin.publication.confirmation') }}
            </label>
            <button type="submit" @disabled(count($availableActions) === 0) class="rounded-xl bg-[#07655d] px-5 py-3 text-sm font-bold text-white hover:bg-[#054f49] disabled:opacity-50">{{ __('admin.publication.submit') }}</button>
        </form>
    </section>

    <section id="monetary-publication" class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm" aria-labelledby="monetary-publication-heading">
        <h2 id="monetary-publication-heading" class="text-xl font-extrabold">{{ __('admin.publication.monetary.heading') }}</h2>
        <p class="mt-2 text-sm leading-7 text-slate-600">{{ __('admin.publication.monetary.help') }}</p>
        <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-2">
            <div><dt class="font-semibold text-slate-600">{{ __('admin.publication.monetary.amount') }}</dt><dd class="mt-1 font-bold">{{ $amountValid ? $report->bribe_amount.' BDT' : __('admin.publication.monetary.no_amount') }}</dd></div>
            <div><dt class="font-semibold text-slate-600">{{ __('admin.publication.monetary.status') }}</dt><dd class="mt-1 font-bold">{{ __($hasMonetaryGrant ? 'admin.publication.monetary.recorded' : 'admin.publication.monetary.not_recorded') }}</dd></div>
        </dl>
        @if ($canAuthorizeMonetary)
            <form id="authorize-monetary-form" data-admin-action method="POST" action="{{ route('admin.publication.update', $report) }}" class="mt-5 space-y-4">
                @csrf
                <input type="hidden" name="action" value="authorize_monetary">
                <input type="hidden" name="version" value="{{ (int) $review->version }}">
                <div>
                    <label for="monetary-authorization-basis" class="mb-2 block text-sm font-semibold">{{ __('admin.publication.monetary.basis') }}</label>
                    <textarea id="monetary-authorization-basis" name="monetary_authorization_basis" rows="3" minlength="10" maxlength="2000" required class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm">{{ $safeOld('action') === 'authorize_monetary' ? $safeOld('monetary_authorization_basis') : '' }}</textarea>
                </div>
                <div>
                    <label for="monetary-authorization-reason" class="mb-2 block text-sm font-semibold">{{ __('admin.publication.reason') }}</label>
                    <textarea id="monetary-authorization-reason" name="reason" rows="2" minlength="10" maxlength="2000" required class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm">{{ $safeOld('action') === 'authorize_monetary' ? $safeOld('reason') : '' }}</textarea>
                </div>
                <label class="flex items-start gap-3 text-sm leading-7"><input type="checkbox" name="confirmation" value="1" required class="mt-1 h-4 w-4 shrink-0 accent-[#07655d]">{{ __('admin.publication.monetary.confirm') }}</label>
                <button type="submit" class="rounded-xl bg-[#07655d] px-5 py-3 text-sm font-bold text-white hover:bg-[#054f49]">{{ __('admin.publication.monetary.authorize') }}</button>
            </form>
        @else
            <p class="mt-4 text-sm leading-7 text-slate-600">{{ __('admin.publication.monetary.requirements') }}</p>
        @endif
        @if ($hasMonetaryGrant)
            <form id="revoke-monetary-form" data-admin-action method="POST" action="{{ route('admin.publication.update', $report) }}" class="mt-5 space-y-4 border-t border-slate-200 pt-5">
                @csrf
                <input type="hidden" name="action" value="revoke_monetary">
                <input type="hidden" name="version" value="{{ (int) $review->version }}">
                <div>
                    <label for="monetary-revocation-reason" class="mb-2 block text-sm font-semibold">{{ __('admin.publication.reason') }}</label>
                    <textarea id="monetary-revocation-reason" name="reason" rows="2" minlength="10" maxlength="2000" required class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm">{{ $safeOld('action') === 'revoke_monetary' ? $safeOld('reason') : '' }}</textarea>
                </div>
                <label class="flex items-start gap-3 text-sm leading-7"><input type="checkbox" name="confirmation" value="1" required class="mt-1 h-4 w-4 shrink-0 accent-[#07655d]">{{ __('admin.publication.monetary.confirm_revoke') }}</label>
                <button type="submit" class="rounded-xl border border-rose-300 px-5 py-3 text-sm font-bold text-rose-800 hover:bg-rose-50">{{ __('admin.publication.monetary.revoke') }}</button>
            </form>
        @endif
    </section>

    <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        <h2 class="text-xl font-extrabold">{{ __('admin.publication.history') }}</h2>
        <div class="mt-5 space-y-4">
            @forelse ($events as $event)
                <article class="rounded-xl border border-slate-200 p-4">
                    <h3 class="text-sm font-bold">{{ __('admin.publication.events.'.$event->action) }}</h3>
                    <p class="mt-2 text-xs text-slate-500">{{ $event->created_at->format('d M Y, H:i') }} · {{ $event->actor?->name ?? __('admin.publication.unknown_actor') }}</p>
                    <p class="mt-3 whitespace-pre-line break-words text-sm text-slate-700">{{ $event->reason }}</p>
                </article>
            @empty
                <p class="text-sm text-slate-500">{{ __('admin.publication.history_empty') }}</p>
            @endforelse
        </div>
        <div class="mt-5">{{ $events->links() }}</div>
    </section>
</div>

<script>
    (() => {
        const button = document.getElementById('suggest-safe-public-draft');
        const form = document.getElementById('public-draft-form');
        if (!button || !form) return;
        button.addEventListener('click', () => {
            const names = ['title', 'summary', 'category', 'division', 'incident_date'];
            const filled = names.some(name => {
                const input = form.elements.namedItem(name);
                return input && String(input.value || '').trim().length > 0;
            });
            if (filled && !window.confirm(button.dataset.confirm)) return;
            const values = {
                title: button.dataset.title || '',
                summary: button.dataset.summary || '',
                category: button.dataset.category || '',
                division: button.dataset.division || '',
                incident_date: button.dataset.date || ''
            };
            names.forEach(name => {
                const input = form.elements.namedItem(name);
                if (input) input.value = values[name];
            });
            const title = form.elements.namedItem('title');
            if (title) title.focus();
        });
    })();
</script>
@endsection
