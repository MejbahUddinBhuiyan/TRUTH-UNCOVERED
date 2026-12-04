{{-- Expects $trust (array from PublicTrustView) and optional $size ('lg') --}}
@use('App\Support\TrustDisplay')
@php
    $large = ($size ?? null) === 'lg';
@endphp

@if ($trust['status'] === 'scored')
    <span @class([
        'inline-flex items-baseline gap-1 rounded-xl font-extrabold',
        TrustDisplay::scoreColour($trust['score']),
        'px-5 py-3 text-5xl' => $large,
        'px-3 py-1 text-lg' => ! $large,
    ]) data-testid="trust-score">
        {{ TrustDisplay::number($trust['score'], 2) }}
        <span @class(['font-semibold opacity-70', 'text-base' => $large, 'text-xs' => ! $large])>/ {{ TrustDisplay::number(100) }}</span>
    </span>
@else
    <span @class([
        'inline-flex items-center rounded-xl bg-slate-100 font-bold text-slate-600',
        'px-5 py-3 text-xl' => $large,
        'px-3 py-1 text-xs' => ! $large,
    ]) data-testid="trust-status">
        {{ __('trust.status.'.$trust['status']) }}
    </span>
@endif
