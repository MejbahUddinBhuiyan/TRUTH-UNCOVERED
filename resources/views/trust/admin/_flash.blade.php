@if (session('status'))
    <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-semibold text-emerald-800" role="status">
        {{ session('status') }}
    </div>
@endif

@if ($errors->any())
    <div class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800" role="alert">
        <ul class="list-disc pl-5">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div class="rounded-xl border border-amber-300 bg-amber-50 p-3 text-xs font-bold text-amber-900">
    ⚠ {{ __('trust.admin.synthetic_warning') }}
</div>
