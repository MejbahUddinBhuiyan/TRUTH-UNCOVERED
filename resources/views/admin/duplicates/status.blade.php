@extends('layouts.admin')

@section('title', __('duplicates.status_page.heading'))

@section('content')

@include('admin.duplicates._nav', ['active' => 'status'])

<section class="mx-auto max-w-7xl space-y-6 px-5 py-8">

    @include('admin.duplicates._flash')
    @include('admin.duplicates._stats', ['stats' => $stats])

    <form method="GET" action="{{ route('duplicates.status') }}" class="flex flex-wrap items-end gap-3 rounded-2xl border border-slate-200 bg-white p-4">
        <div>
            <label for="state" class="mb-1 block text-xs font-bold">{{ __('duplicates.status_page.state') }}</label>
            <select id="state" name="state" class="rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm">
                <option value="">{{ __('duplicates.status_page.all') }}</option>
                @foreach (\App\Models\DuplicateDetectionRun::STATUSES as $s)
                    <option value="{{ $s }}" @selected(($filters['state'] ?? '') === $s)>{{ __('duplicates.run_status.'.$s) }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="rounded-xl bg-[#07655d] px-5 py-2 text-sm font-bold text-white">{{ __('duplicates.filters.apply') }}</button>
    </form>

    <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white">
        <table class="min-w-full text-left text-sm">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                <tr>
                    <th class="px-4 py-3">{{ __('duplicates.status_page.report') }}</th>
                    <th class="px-4 py-3">{{ __('duplicates.status_page.state') }}</th>
                    <th class="px-4 py-3">{{ __('duplicates.status_page.attempts') }}</th>
                    <th class="px-4 py-3">{{ __('duplicates.status_page.candidates') }}</th>
                    <th class="px-4 py-3">{{ __('duplicates.status_page.matches') }}</th>
                    <th class="px-4 py-3">{{ __('duplicates.status_page.processed') }}</th>
                    <th class="px-4 py-3">{{ __('duplicates.status_page.error') }}</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($runs as $run)
                    <tr>
                        <td class="px-4 py-3">
                            <div class="font-bold">{{ $run->report?->reference ?? '—' }}</div>
                            <div class="text-xs text-slate-500">{{ \Illuminate\Support\Str::limit((string) $run->report?->title, 60) }}</div>
                        </td>
                        <td class="px-4 py-3 font-semibold">
                            {{ __('duplicates.run_status.'.$run->processing_status) }}
                            @if ($run->processing_status === 'completed' && $run->match_count === 0)
                                <div class="text-xs font-normal text-slate-500">{{ __('duplicates.status_page.no_matches') }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-3">{{ $run->attempt_count }}</td>
                        <td class="px-4 py-3">{{ $run->candidate_count }}</td>
                        <td class="px-4 py-3">{{ $run->match_count }}</td>
                        <td class="px-4 py-3">{{ $run->processed_at?->format('Y-m-d H:i') ?? '—' }}</td>
                        <td class="px-4 py-3 text-xs text-slate-600">
                            @if ($run->safe_error_code)
                                {{ __('duplicates.errors.'.(array_key_exists($run->safe_error_code, __('duplicates.errors')) ? $run->safe_error_code : 'UNKNOWN')) }}
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            @if ($run->isFailed())
                                <form method="POST" action="{{ route('duplicates.retry', $run->id) }}">
                                    @csrf
                                    <button type="submit" class="rounded-lg border border-[#07655d] px-3 py-1.5 text-xs font-bold text-[#07655d] hover:bg-[#e6f4ef]">
                                        {{ __('duplicates.status_page.retry') }}
                                    </button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-4 py-10 text-center text-slate-500">{{ __('duplicates.status_page.none') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div>{{ $runs->links() }}</div>
</section>
@endsection
