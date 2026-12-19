@extends('layouts.admin')

@section('title', __('admin.audit.title').' — Truth Uncovered')

@section('content')
@php
    $stateValue = static function (string $key, mixed $value): string {
        if (is_bool($value)) {
            return __('admin.audit.'.($value ? 'yes' : 'no'));
        }
        if ($value === null) {
            return '—';
        }
        $translation = match ($key) {
            'status' => 'report_making.statuses.'.$value,
            'approval_status' => 'admin.publication.approval_states.'.$value,
            'visibility' => 'admin.audit.visibility.'.$value,
            default => '',
        };
        if ($key === 'status' && ! \Illuminate\Support\Facades\Lang::has($translation)) {
            $translation = 'trust.status.'.$value;
        }
        return $translation !== '' && \Illuminate\Support\Facades\Lang::has($translation) ? __($translation) : (string) $value;
    };
@endphp
<div class="space-y-6">
    <header>
        <h1 class="text-3xl font-extrabold">{{ __('admin.audit.title') }}</h1>
        <p class="mt-2 max-w-3xl text-sm leading-6 text-slate-600">{{ __('admin.audit.subtitle') }}</p>
    </header>
    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <form method="GET" action="{{ route('admin.audit.index') }}" class="space-y-4">
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                <div><label for="audit-search" class="mb-2 block text-sm font-semibold">{{ __('admin.audit.search') }}</label><input id="audit-search" name="search" type="search" maxlength="150" value="{{ $filters['search'] ?? '' }}" class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm"></div>
                <div>
                    <label for="audit-action" class="mb-2 block text-sm font-semibold">{{ __('admin.audit.action') }}</label>
                    <select id="audit-action" name="action" class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm">
                        <option value="">{{ __('admin.audit.all_actions') }}</option>
                        @foreach ($actions as $action)<option value="{{ $action }}" @selected(($filters['action'] ?? '') === $action)>{{ __('admin.audit.actions.'.$action) }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label for="audit-administrator" class="mb-2 block text-sm font-semibold">{{ __('admin.audit.administrator') }}</label>
                    <select id="audit-administrator" name="administrator" class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm">
                        <option value="">{{ __('admin.audit.all_administrators') }}</option>
                        @foreach ($administrators as $administrator)<option value="{{ $administrator->id }}" @selected((string) ($filters['administrator'] ?? '') === (string) $administrator->id)>{{ $administrator->name }}</option>@endforeach
                    </select>
                </div>
                <div><label for="audit-from" class="mb-2 block text-sm font-semibold">{{ __('admin.audit.from') }}</label><input id="audit-from" name="from" type="date" value="{{ $filters['from'] ?? '' }}" class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm"></div>
                <div><label for="audit-to" class="mb-2 block text-sm font-semibold">{{ __('admin.audit.to') }}</label><input id="audit-to" name="to" type="date" value="{{ $filters['to'] ?? '' }}" class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm"></div>
            </div>
            <div class="flex flex-wrap gap-3">
                <button class="rounded-xl bg-[#07655d] px-5 py-3 text-sm font-bold text-white hover:bg-[#054f49]">{{ __('admin.queue.apply') }}</button>
                <a href="{{ route('admin.audit.index') }}" class="rounded-xl border border-slate-300 px-5 py-3 text-sm font-semibold">{{ __('admin.queue.reset') }}</a>
            </div>
        </form>
        @if ($errors->any())<ul role="alert" class="mt-4 list-inside list-disc text-sm text-rose-700">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>@endif
    </section>
    <div class="flex flex-wrap items-center justify-between gap-2 text-sm text-slate-600">
        <p>{{ __('admin.audit.results', ['count' => $events->total()]) }}</p>
        <p>{{ __('admin.audit.timezone') }}</p>
    </div>
    <div class="space-y-4">
        @forelse ($events as $event)
            <article class="min-w-0 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="text-lg font-bold">{{ __('admin.audit.actions.'.$event->action) }}</h2>
                        <p class="mt-2 break-all text-sm text-slate-600">{{ __('admin.audit.subjects.'.$event->subject_type) }} · {{ $event->subject_identifier }}</p>
                    </div>
                    <p class="text-xs text-slate-500">{{ $event->occurred_at->locale(app()->getLocale())->translatedFormat('d F Y, H:i:s') }}</p>
                </div>
                <p class="mt-3 text-sm"><span class="text-slate-500">{{ __('admin.audit.administrator') }}:</span> {{ $event->actor_name ?: __('admin.audit.system') }}</p>
                @if ($event->previous_state || $event->new_state)
                    <div class="mt-4 grid gap-4 text-sm sm:grid-cols-2">
                        @foreach (['previous_state' => 'previous', 'new_state' => 'next'] as $property => $label)
                            <div class="rounded-xl bg-slate-50 p-4">
                                <h3 class="font-bold">{{ __('admin.audit.'.$label) }}</h3>
                                <dl class="mt-3 space-y-2">
                                    @forelse ($event->$property as $key => $value)
                                        <div class="flex flex-wrap justify-between gap-2"><dt class="text-slate-500">{{ __('admin.audit.state_fields.'.$key) }}</dt><dd class="font-semibold">{{ $stateValue($key, $value) }}</dd></div>
                                    @empty
                                        <div>—</div>
                                    @endforelse
                                </dl>
                            </div>
                        @endforeach
                    </div>
                @endif
                @if ($event->reason)<p class="mt-4 whitespace-pre-line break-words text-sm leading-6 text-slate-700">{{ $event->reason }}</p>@endif
                @if ($event->report_uuid)
                    <a href="{{ route('admin.reports.show', $event->report_uuid) }}" class="mt-4 inline-block text-sm font-bold text-[#07655d] hover:underline">{{ __('admin.audit.open_report') }}</a>
                @elseif ($event->institution_uuid)
                    <a href="{{ route('trust.admin.show', $event->institution_uuid) }}" class="mt-4 inline-block text-sm font-bold text-[#07655d] hover:underline">{{ __('admin.audit.open_institution') }}</a>
                @endif
            </article>
        @empty
            <div class="rounded-2xl border border-slate-200 bg-white p-8 text-center"><h2 class="font-bold">{{ __('admin.audit.empty') }}</h2><p class="mt-2 text-sm text-slate-500">{{ __('admin.audit.empty_help') }}</p></div>
        @endforelse
    </div>
    {{ $events->links() }}
</div>
@endsection
