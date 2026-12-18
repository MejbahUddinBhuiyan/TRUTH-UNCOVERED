@php
    $class = match ($status) {
        'published' => 'border-emerald-200 bg-emerald-50 text-emerald-900',
        'approved' => 'border-teal-200 bg-teal-50 text-teal-900',
        'pending_review', 'changes_requested' => 'border-amber-200 bg-amber-50 text-amber-900',
        'rejected' => 'border-red-200 bg-red-50 text-red-900',
        'archived' => 'border-slate-300 bg-slate-100 text-slate-600',
        default => 'border-slate-200 bg-white text-slate-700',
    };
@endphp
<span class="inline-block rounded-full border px-3 py-1 text-xs font-bold {{ $class }}" data-story-status="{{ $status }}">{{ __('impact.statuses.'.$status) }}</span>
