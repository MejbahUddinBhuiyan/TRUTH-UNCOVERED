@extends('layouts.admin')

@section('title', __('legal.admin.'.$taxonomy.'.title').' — Truth Uncovered')

@section('content')
@php
    $input = 'w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm focus:border-[#07655d] focus:outline-none focus:ring-2 focus:ring-[#07655d]/30';
    $baseRoute = 'admin.legal-awareness.'.$taxonomy;
@endphp
<div class="space-y-6">
    <header>
        <h1 class="text-3xl font-extrabold">{{ __('legal.admin.'.$taxonomy.'.title') }}</h1>
        <p class="mt-2 max-w-3xl text-sm leading-6 text-slate-600">{{ __('legal.admin.'.$taxonomy.'.subtitle') }}</p>
    </header>
    @if (session('success'))<p role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 px-5 py-4 text-sm font-semibold text-emerald-800">{{ session('success') }}</p>@endif
    @if ($errors->any())<div role="alert" class="rounded-xl border border-red-200 bg-red-50 px-5 py-4 text-sm text-red-800"><ul class="list-disc pl-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

    <form method="POST" action="{{ route($baseRoute.'.store') }}" class="space-y-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        @csrf
        <h2 class="text-xl font-extrabold">{{ __('legal.admin.'.$taxonomy.'.add') }}</h2>
        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            <div><label for="new-slug" class="mb-2 block text-sm font-semibold">{{ __('legal.admin.common.slug') }}</label><input id="new-slug" name="slug" required maxlength="120" pattern="[a-z0-9]+(-[a-z0-9]+)*" value="{{ old('slug') }}" class="{{ $input }}"></div>
            <div><label for="new-name-en" class="mb-2 block text-sm font-semibold">{{ __('legal.admin.common.name_en') }}</label><input id="new-name-en" name="name_en" required maxlength="160" value="{{ old('name_en') }}" class="{{ $input }}"></div>
            <div><label for="new-name-bn" class="mb-2 block text-sm font-semibold">{{ __('legal.admin.common.name_bn') }}</label><input id="new-name-bn" name="name_bn" required lang="bn" maxlength="160" value="{{ old('name_bn') }}" class="{{ $input }}"></div>
            <div><label for="new-description-en" class="mb-2 block text-sm font-semibold">{{ __('legal.admin.common.description_en') }}</label><textarea id="new-description-en" name="description_en" rows="2" maxlength="2000" class="{{ $input }}">{{ old('description_en') }}</textarea></div>
            <div><label for="new-description-bn" class="mb-2 block text-sm font-semibold">{{ __('legal.admin.common.description_bn') }}</label><textarea id="new-description-bn" name="description_bn" rows="2" lang="bn" maxlength="2000" class="{{ $input }}">{{ old('description_bn') }}</textarea></div>
        </div>
        <button type="submit" class="inline-flex min-h-11 items-center rounded-xl bg-[#07655d] px-5 py-3 text-sm font-bold text-white hover:bg-[#054e48]">{{ __('legal.admin.common.create') }}</button>
    </form>

    <section class="space-y-4">
        @forelse ($items as $item)
            <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <form method="POST" action="{{ route($baseRoute.'.update', $item) }}" class="space-y-4">
                    @csrf
                    @method('PUT')
                    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                        <div><label for="slug-{{ $item->id }}" class="mb-2 block text-sm font-semibold">{{ __('legal.admin.common.slug') }}</label><input id="slug-{{ $item->id }}" name="slug" required maxlength="120" pattern="[a-z0-9]+(-[a-z0-9]+)*" value="{{ $item->slug }}" class="{{ $input }}"></div>
                        <div><label for="name-en-{{ $item->id }}" class="mb-2 block text-sm font-semibold">{{ __('legal.admin.common.name_en') }}</label><input id="name-en-{{ $item->id }}" name="name_en" required maxlength="160" value="{{ $item->name_en }}" class="{{ $input }}"></div>
                        <div><label for="name-bn-{{ $item->id }}" class="mb-2 block text-sm font-semibold">{{ __('legal.admin.common.name_bn') }}</label><input id="name-bn-{{ $item->id }}" name="name_bn" required lang="bn" maxlength="160" value="{{ $item->name_bn }}" class="{{ $input }}"></div>
                        <div><label for="description-en-{{ $item->id }}" class="mb-2 block text-sm font-semibold">{{ __('legal.admin.common.description_en') }}</label><textarea id="description-en-{{ $item->id }}" name="description_en" rows="2" maxlength="2000" class="{{ $input }}">{{ $item->description_en }}</textarea></div>
                        <div><label for="description-bn-{{ $item->id }}" class="mb-2 block text-sm font-semibold">{{ __('legal.admin.common.description_bn') }}</label><textarea id="description-bn-{{ $item->id }}" name="description_bn" rows="2" lang="bn" maxlength="2000" class="{{ $input }}">{{ $item->description_bn }}</textarea></div>
                    </div>
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <p class="text-xs text-slate-500">
                            {{ __('legal.admin.'.$taxonomy.'.article_count', ['count' => $item->articles_count]) }}
                            @if ($taxonomy === 'topics') &middot; {{ __('legal.admin.topics.follower_count', ['count' => $item->subscriptions_count]) }}@endif
                        </p>
                        <div class="flex flex-wrap gap-3">
                            <button type="submit" class="inline-flex min-h-11 items-center rounded-xl border border-[#07655d] px-4 py-2 text-sm font-bold text-[#07655d] hover:bg-[#eff7f2]">{{ __('legal.admin.common.save') }}</button>
                            @if ($item->articles_count === 0 && ($taxonomy !== 'topics' || $item->subscriptions_count === 0))
                                <button form="delete-{{ $taxonomy }}-{{ $item->id }}" type="submit" class="inline-flex min-h-11 items-center rounded-xl border border-red-300 px-4 py-2 text-sm font-bold text-red-800 hover:bg-red-50">{{ __('legal.admin.common.delete') }}</button>
                            @endif
                        </div>
                    </div>
                </form>
                @if ($item->articles_count === 0 && ($taxonomy !== 'topics' || $item->subscriptions_count === 0))
                    <form id="delete-{{ $taxonomy }}-{{ $item->id }}" method="POST" action="{{ route($baseRoute.'.destroy', $item) }}" class="hidden">@csrf @method('DELETE')</form>
                @endif
            </article>
        @empty
            <div class="rounded-2xl border border-slate-200 bg-white p-8 text-center"><p class="font-bold">{{ __('legal.admin.'.$taxonomy.'.empty') }}</p></div>
        @endforelse
    </section>
</div>
@endsection
