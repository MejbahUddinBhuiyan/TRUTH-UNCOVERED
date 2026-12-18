@extends('layouts.admin')

@section('title', __('impact.admin.title').' — Truth Uncovered')

@section('content')
@php $input = 'w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm'; @endphp
<div class="space-y-6">
    <header class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-3xl font-extrabold">{{ __('impact.admin.title') }}</h1>
            <p class="mt-2 max-w-3xl text-sm leading-6 text-slate-600">{{ __('impact.admin.subtitle') }}</p>
        </div>
        <a href="{{ route('admin.impact-stories.create') }}" class="inline-flex min-h-11 items-center rounded-xl bg-[#07655d] px-5 py-3 text-sm font-bold text-white hover:bg-[#054e48]">{{ __('impact.admin.create') }}</a>
    </header>

    @if (session('success'))<p role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 px-5 py-4 text-sm font-semibold text-emerald-800">{{ session('success') }}</p>@endif

    <div class="grid gap-3 sm:grid-cols-3 xl:grid-cols-6">
        @foreach ([null, 'draft', 'pending_review', 'published', 'rejected', 'archived'] as $status)
            <a href="{{ route('admin.impact-stories.index', array_filter(['status' => $status])) }}" class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm hover:border-[#07655d]" data-story-count="{{ $status ?? 'total' }}">
                <p class="text-xs font-semibold text-slate-600">{{ $status ? __('impact.admin.counts.'.$status) : __('impact.admin.counts.total') }}</p>
                <p class="mt-1 text-2xl font-extrabold text-[#07655d]">{{ $status ? (int) ($counts[$status] ?? 0) : (int) $counts->sum() }}</p>
            </a>
        @endforeach
    </div>

    <form method="GET" class="grid gap-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm md:grid-cols-3 xl:grid-cols-6">
        <div class="md:col-span-2">
            <label for="story-search" class="mb-2 block text-sm font-semibold">{{ __('impact.admin.search') }}</label>
            <input id="story-search" name="search" maxlength="150" value="{{ $filters['search'] ?? '' }}" class="{{ $input }}">
        </div>
        <div>
            <label for="story-status" class="mb-2 block text-sm font-semibold">{{ __('impact.admin.status') }}</label>
            <select id="story-status" name="status" class="{{ $input }}"><option value="">{{ __('multi_admin.common.all') }}</option>
                @foreach (\App\Models\ImpactStory::STATUSES as $status)<option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ __('impact.statuses.'.$status) }}</option>@endforeach
            </select>
        </div>
        <div>
            <label for="story-category" class="mb-2 block text-sm font-semibold">{{ __('impact.admin.category') }}</label>
            <select id="story-category" name="category" class="{{ $input }}"><option value="">{{ __('multi_admin.common.all') }}</option>
                @foreach (\App\Enums\ReportCategory::cases() as $category)<option value="{{ $category->value }}" @selected(($filters['category'] ?? '') === $category->value)>{{ $category->label() }}</option>@endforeach
            </select>
        </div>
        <div>
            <label for="story-author" class="mb-2 block text-sm font-semibold">{{ __('impact.admin.author') }}</label>
            <select id="story-author" name="author" class="{{ $input }}"><option value="">{{ __('multi_admin.common.all') }}</option>
                @foreach ($authors as $author)<option value="{{ $author->id }}" @selected((string) ($filters['author'] ?? '') === (string) $author->id)>{{ $author->name }}</option>@endforeach
            </select>
        </div>
        <div>
            <label for="story-from" class="mb-2 block text-sm font-semibold">{{ __('impact.admin.published_from') }}</label>
            <input id="story-from" type="date" name="published_from" value="{{ $filters['published_from'] ?? '' }}" class="{{ $input }}">
        </div>
        <div>
            <label for="story-to" class="mb-2 block text-sm font-semibold">{{ __('impact.admin.published_to') }}</label>
            <input id="story-to" type="date" name="published_to" value="{{ $filters['published_to'] ?? '' }}" class="{{ $input }}">
            @error('published_to')<p class="mt-2 text-sm text-red-700">{{ $message }}</p>@enderror
        </div>
        <div class="flex flex-wrap items-end gap-3 md:col-span-3 xl:col-span-5">
            <button type="submit" class="inline-flex min-h-11 items-center rounded-xl bg-[#07655d] px-5 py-3 text-sm font-bold text-white">{{ __('multi_admin.common.apply') }}</button>
            <a href="{{ route('admin.impact-stories.index') }}" class="inline-flex min-h-11 items-center rounded-xl border border-slate-300 px-5 py-3 text-sm font-bold">{{ __('multi_admin.common.clear') }}</a>
        </div>
    </form>

    <section class="rounded-2xl border border-slate-200 bg-white shadow-sm">
        <ul class="divide-y divide-slate-100">
            @forelse ($stories as $story)
                <li class="flex flex-col gap-3 p-5 lg:flex-row lg:items-center lg:justify-between" data-admin-story>
                    <div class="min-w-0">
                        <a href="{{ route('admin.impact-stories.show', $story) }}" class="break-words text-lg font-extrabold hover:text-[#07655d]">{{ $story->localized('title') }}</a>
                        <p class="mt-1 text-sm text-slate-600">
                            {{ $story->categoryLabel() }} &middot; {{ __('impact.admin.case') }}: {{ $story->report?->reference ?? '—' }}
                            &middot; {{ __('impact.admin.by', ['name' => $story->author?->name ?? __('multi_admin.common.former_admin')]) }}
                            &middot; {{ __('impact.admin.updated', ['date' => $story->updated_at?->copy()->timezone('Asia/Dhaka')->format('d M Y')]) }}
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-3">
                        @include('admin.impact-stories._badge', ['status' => $story->status])
                        <a href="{{ route('admin.impact-stories.show', $story) }}" class="inline-flex min-h-11 items-center rounded-xl border border-slate-300 px-4 py-2 text-sm font-bold hover:bg-slate-50">{{ $story->status === 'pending_review' ? __('impact.admin.review') : __('impact.admin.view') }}</a>
                        @if ($story->isEditable())<a href="{{ route('admin.impact-stories.edit', $story) }}" class="inline-flex min-h-11 items-center rounded-xl border border-slate-300 px-4 py-2 text-sm font-bold hover:bg-slate-50">{{ __('multi_admin.common.edit') }}</a>@endif
                        @if ($story->status === 'published')<a href="{{ route('impact-stories.show', $story->slug) }}" class="text-sm font-semibold text-[#07655d] underline">{{ __('impact.admin.open_public') }}</a>@endif
                    </div>
                </li>
            @empty
                <li class="p-8 text-center"><p class="font-bold">{{ __('impact.admin.empty') }}</p><p class="mt-1 text-sm text-slate-600">{{ __('impact.admin.empty_help') }}</p></li>
            @endforelse
        </ul>
    </section>
    {{ $stories->links() }}
</div>
@endsection
