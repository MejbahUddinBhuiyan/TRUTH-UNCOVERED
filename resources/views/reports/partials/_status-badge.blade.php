@props(['status'])

@php
    $resolved = $status instanceof \App\Enums\ReportStatus
        ? $status
        : \App\Enums\ReportStatus::from((string) $status);
@endphp

<span {{ $attributes->merge([
    'class' => 'inline-flex items-center rounded-full border px-3 py-1 text-xs font-bold '.$resolved->badgeClasses(),
]) }}>
    {{ $resolved->label() }}
</span>
