{{-- Expects $label and $value (0..1 float or null). Never colour-only: text + bar. --}}
@php($pct = $value === null ? null : max(0, min(100, round($value * 100))))
<div>
    <div class="flex justify-between text-xs font-semibold text-slate-600">
        <span>{{ $label }}</span>
        <span>{{ $pct === null ? __('duplicates.compare.not_available') : $pct.'%' }}</span>
    </div>
    <div class="mt-1 h-2 rounded-full bg-slate-100" @if ($pct !== null) role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $pct }}" aria-label="{{ $label }}" @endif>
        @if ($pct !== null)
            <div class="h-2 rounded-full bg-[#07655d]" style="width: {{ $pct }}%"></div>
        @endif
    </div>
</div>
