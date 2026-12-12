@extends('layouts.admin')

@section('title', __('admin.evidence.detail_title').' — Truth Uncovered')

@section('content')
<div class="space-y-6">
    <a href="{{ route('admin.evidence.index') }}" class="inline-block text-sm font-bold text-[#07655d] hover:underline">&larr; {{ __('admin.evidence.back') }}</a>
    <header class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        <p class="break-all text-sm font-semibold text-[#07655d]">{{ $report->reference }}</p>
        <h1 class="mt-2 break-words text-2xl font-extrabold">{{ __('admin.evidence.detail_title') }}: {{ $report->title }}</h1>
        <span class="mt-3 inline-block rounded-lg border px-3 py-1 text-xs font-semibold {{ $report->status->badgeClasses() }}">{{ $report->status->label() }}</span>
        <p class="mt-4 text-sm leading-6 text-slate-600">{{ __('admin.evidence.secure_notice') }}</p>
        <div class="mt-4 flex flex-wrap gap-3 text-sm font-bold text-[#07655d]">
            <a href="{{ route('admin.reports.show', $report) }}" class="rounded-xl border border-slate-200 px-4 py-2 hover:bg-slate-50">{{ __('admin.evidence.report') }}</a>
            <a href="{{ route('evidence.index', $report) }}" class="rounded-xl border border-slate-200 px-4 py-2 hover:bg-slate-50">{{ __('admin.evidence.vault') }}</a>
        </div>
    </header>

    <p class="text-sm text-slate-600">{{ __('admin.evidence.items_found', ['count' => $items->total()]) }}</p>
    <div class="space-y-4">
        @forelse ($items as $item)
            <article class="min-w-0 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 class="min-w-0 break-all text-lg font-bold">{{ $item->original_name }}</h2>
                    <span class="rounded-lg bg-slate-100 px-3 py-1 text-xs font-semibold">{{ $item->kind->label() }}</span>
                </div>
                @if ($item->description)
                    <p class="mt-3 break-words text-sm text-slate-600">{{ $item->description }}</p>
                @endif
                <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-3">
                    <div><dt class="text-slate-500">{{ __('admin.evidence.mime_type') }}</dt><dd class="mt-1 break-all font-semibold">{{ $item->mime_type }}</dd></div>
                    <div><dt class="text-slate-500">{{ __('admin.evidence.size') }}</dt><dd class="mt-1 font-semibold">{{ $item->humanSize() }}</dd></div>
                    <div><dt class="text-slate-500">{{ __('admin.evidence.uploaded_at') }}</dt><dd class="mt-1 font-semibold">{{ $item->created_at->locale(app()->getLocale())->translatedFormat('d F Y, H:i') }}</dd></div>
                    <div class="sm:col-span-3"><dt class="text-slate-500">SHA-256</dt><dd class="mt-1 break-all font-mono text-xs">{{ $item->sha256 }}</dd></div>
                </dl>
                <a href="{{ route('evidence.show', $item) }}" class="mt-5 inline-block rounded-xl bg-[#07655d] px-4 py-3 text-sm font-bold text-white hover:bg-[#054f49]">{{ __('admin.evidence.preview_custody') }}</a>
            </article>
        @empty
            <div class="rounded-2xl border border-slate-200 bg-white p-8 text-center">
                <h2 class="font-bold">{{ __('admin.evidence.no_items') }}</h2>
            </div>
        @endforelse
    </div>
    {{ $items->links() }}
</div>
@endsection
