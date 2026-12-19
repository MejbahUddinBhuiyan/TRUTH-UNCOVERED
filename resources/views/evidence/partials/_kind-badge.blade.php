@php
    $classes = match ($kind) {
        \App\Enums\EvidenceKind::Image => 'bg-sky-50 text-sky-800 border-sky-200',
        \App\Enums\EvidenceKind::Video => 'bg-violet-50 text-violet-800 border-violet-200',
        default => 'bg-amber-50 text-amber-800 border-amber-200',
    };
@endphp
<span class="inline-flex items-center rounded-full border px-3 py-1 text-xs font-bold {{ $classes }}">
    {{ $kind->label() }}
</span>
