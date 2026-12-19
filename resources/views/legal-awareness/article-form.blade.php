@extends('layouts.site')

@section('title', __($article->exists ? 'legal.editor.edit_title' : 'legal.editor.create_title').' — Truth Uncovered')

@section('content')
@php
    $input = 'w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm focus:border-[#07655d] focus:outline-none focus:ring-2 focus:ring-[#07655d]/30';
    $value = fn (string $field) => old($field, $article->{$field});
    $selectedTopics = old('topics', $article->exists ? $article->topics->modelKeys() : []);
@endphp
<section class="mx-auto max-w-6xl space-y-6 px-5 py-10">
    <a href="{{ route('legal.contributor.articles.index') }}" class="inline-block text-sm font-bold text-[#07655d] hover:underline">&larr; {{ __('legal.editor.back') }}</a>
    <header>
        <h1 class="text-3xl font-extrabold text-[#102f3a]">{{ __($article->exists ? 'legal.editor.edit_title' : 'legal.editor.create_title') }}</h1>
        <p class="mt-2 max-w-3xl text-sm leading-6 text-slate-600">{{ __('legal.editor.intro') }}</p>
    </header>

    @if (session('success'))<p role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 px-5 py-4 text-sm font-semibold text-emerald-800">{{ session('success') }}</p>@endif
    @if ($errors->any())<div role="alert" class="rounded-xl border border-red-200 bg-red-50 px-5 py-4 text-sm text-red-800"><ul class="list-disc pl-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

    <form method="POST" action="{{ $article->exists ? route('legal.contributor.articles.update', $article) : route('legal.contributor.articles.store') }}" class="space-y-6">
        @csrf
        @if ($article->exists)
            @method('PUT')
            <input type="hidden" name="version" value="{{ old('version', $article->version) }}">
        @else
            <input type="hidden" name="submission_key" value="{{ old('submission_key', $submissionKey) }}">
        @endif

        <section class="grid gap-5 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm md:grid-cols-2">
            <div>
                <label for="article_category_id" class="mb-2 block text-sm font-semibold">{{ __('legal.editor.category') }}</label>
                <select id="article_category_id" name="article_category_id" required class="{{ $input }}">
                    <option value="">{{ __('legal.editor.choose_category') }}</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" @selected((string) $value('article_category_id') === (string) $category->id)>{{ $category->localized('name') }}</option>
                    @endforeach
                </select>
                @error('article_category_id')<p class="mt-2 text-sm text-red-700">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="slug" class="mb-2 block text-sm font-semibold">{{ __('legal.editor.slug') }}</label>
                <input id="slug" name="slug" value="{{ $value('slug') }}" maxlength="190" class="{{ $input }}">
                <p class="mt-1 text-xs text-slate-500">{{ __('legal.editor.slug_help') }}</p>
                @error('slug')<p class="mt-2 text-sm text-red-700">{{ $message }}</p>@enderror
            </div>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="text-xl font-extrabold">{{ __('legal.editor.content') }}</h2>
            <div class="mt-4 grid gap-5 lg:grid-cols-2">
                @foreach (['en' => 'English', 'bn' => 'বাংলা'] as $locale => $language)
                    <fieldset class="space-y-4 rounded-xl border border-slate-200 p-4" @if ($locale === 'bn') lang="bn" @endif>
                        <legend class="px-2 text-sm font-extrabold text-[#07655d]">{{ $language }}</legend>
                        <div>
                            <label for="title_{{ $locale }}" class="mb-2 block text-sm font-semibold">{{ __("legal.editor.title_{$locale}") }}</label>
                            <input id="title_{{ $locale }}" name="title_{{ $locale }}" @if ($locale === 'en') required @endif maxlength="200" value="{{ $value('title_'.$locale) }}" class="{{ $input }}">
                            @error('title_'.$locale)<p class="mt-2 text-sm text-red-700">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="excerpt_{{ $locale }}" class="mb-2 block text-sm font-semibold">{{ __("legal.editor.excerpt_{$locale}") }}</label>
                            <textarea id="excerpt_{{ $locale }}" name="excerpt_{{ $locale }}" rows="2" maxlength="2000" class="{{ $input }}">{{ $value('excerpt_'.$locale) }}</textarea>
                            @error('excerpt_'.$locale)<p class="mt-2 text-sm text-red-700">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="body_{{ $locale }}" class="mb-2 block text-sm font-semibold">{{ __("legal.editor.body_{$locale}") }}</label>
                            <textarea id="body_{{ $locale }}" name="body_{{ $locale }}" rows="14" maxlength="100000" @if ($locale === 'en') required @endif class="{{ $input }} leading-7">{{ $value('body_'.$locale) }}</textarea>
                            <p class="mt-1 text-xs text-slate-500">{{ __('legal.editor.body_help') }}</p>
                            @error('body_'.$locale)<p class="mt-2 text-sm text-red-700">{{ $message }}</p>@enderror
                        </div>
                    </fieldset>
                @endforeach
            </div>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="text-xl font-extrabold">{{ __('legal.editor.topics') }}</h2>
            @if ($topics->isEmpty())
                <p class="mt-3 text-sm text-slate-600">{{ __('legal.editor.no_topics') }}</p>
            @else
                <div class="mt-4 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($topics as $topic)
                        <label class="flex min-h-11 items-center gap-3 rounded-xl border border-slate-200 p-3 text-sm">
                            <input type="checkbox" name="topics[]" value="{{ $topic->id }}" class="h-5 w-5" @checked(in_array($topic->id, $selectedTopics))>
                            <span>{{ $topic->localized('name') }}</span>
                        </label>
                    @endforeach
                </div>
            @endif
            @error('topics')<p class="mt-3 text-sm text-red-700">{{ $message }}</p>@enderror
            @error('topics.*')<p class="mt-3 text-sm text-red-700">{{ $message }}</p>@enderror
        </section>

        @foreach (['en' => __('legal.editor.sources_en'), 'bn' => __('legal.editor.sources_bn')] as $locale => $heading)
            @php $sourceRows = old('sources_'.$locale, $article->{'sources_'.$locale} ?? []); @endphp
            <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm" @if ($locale === 'bn') lang="bn" @endif>
                <h2 class="text-xl font-extrabold">{{ $heading }}</h2>
                <p class="mt-1 text-sm text-slate-600">{{ __('legal.editor.source_help') }}</p>
                <div class="mt-4 space-y-4">
                    @foreach (range(0, 4) as $index)
                        @php $source = $sourceRows[$index] ?? []; @endphp
                        <div class="grid gap-4 md:grid-cols-2">
                            <div>
                                <label for="source-{{ $locale }}-label-{{ $index }}" class="mb-2 block text-sm font-semibold">{{ __('legal.editor.source_label') }}</label>
                                <input id="source-{{ $locale }}-label-{{ $index }}" name="sources_{{ $locale }}[{{ $index }}][label]" maxlength="200" value="{{ data_get($source, 'label') }}" class="{{ $input }}">
                            </div>
                            <div>
                                <label for="source-{{ $locale }}-url-{{ $index }}" class="mb-2 block text-sm font-semibold">{{ __('legal.editor.source_url') }}</label>
                                <input id="source-{{ $locale }}-url-{{ $index }}" name="sources_{{ $locale }}[{{ $index }}][url]" type="url" maxlength="2048" value="{{ data_get($source, 'url') }}" class="{{ $input }}">
                                @error('sources_'.$locale.'.'.$index.'.url')<p class="mt-2 text-sm text-red-700">{{ $message }}</p>@enderror
                                @error('sources_'.$locale.'.'.$index)<p class="mt-2 text-sm text-red-700">{{ $message }}</p>@enderror
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>
        @endforeach

        <div class="flex flex-wrap gap-3 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <button type="submit" name="intent" value="draft" class="inline-flex min-h-11 items-center rounded-xl border border-[#07655d] px-5 py-3 text-sm font-bold text-[#07655d] hover:bg-[#eff7f2]">{{ __('legal.editor.save_draft') }}</button>
            <button type="submit" name="intent" value="preview" @if ($article->exists) formtarget="_blank" @endif class="inline-flex min-h-11 items-center rounded-xl border border-slate-300 px-5 py-3 text-sm font-bold hover:bg-slate-50">{{ __('legal.editor.preview') }}</button>
            <button type="submit" name="intent" value="publish" class="inline-flex min-h-11 items-center rounded-xl bg-[#07655d] px-5 py-3 text-sm font-bold text-white hover:bg-[#054f49]">{{ __('legal.editor.publish') }}</button>
            @if ($article->exists)
                <button type="submit" name="intent" value="update" class="inline-flex min-h-11 items-center rounded-xl border border-slate-300 px-5 py-3 text-sm font-bold hover:bg-slate-50">{{ __('legal.editor.update') }}</button>
            @endif
            <a href="{{ route('legal.contributor.articles.index') }}" class="inline-flex min-h-11 items-center rounded-xl px-5 py-3 text-sm font-bold text-slate-600 hover:bg-slate-100">{{ __('legal.editor.cancel') }}</a>
        </div>
    </form>

    @if ($article->exists)
        <div class="flex flex-wrap gap-3 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            @if ($article->status === \App\Models\Article::PUBLISHED)
                <form method="POST" action="{{ route('legal.contributor.articles.unpublish', $article) }}">
                    @csrf
                    <input type="hidden" name="version" value="{{ $article->version }}">
                    <button type="submit" class="inline-flex min-h-11 items-center rounded-xl border border-amber-300 px-5 py-3 text-sm font-bold text-amber-900 hover:bg-amber-50">{{ __('legal.editor.unpublish') }}</button>
                </form>
            @endif
            @if ($article->status !== \App\Models\Article::ARCHIVED)
                <form method="POST" action="{{ route('legal.contributor.articles.archive', $article) }}">
                    @csrf
                    <input type="hidden" name="version" value="{{ $article->version }}">
                    <button type="submit" class="inline-flex min-h-11 items-center rounded-xl border border-red-300 px-5 py-3 text-sm font-bold text-red-800 hover:bg-red-50">{{ __('legal.editor.archive') }}</button>
                </form>
            @endif
        </div>
    @endif
</section>
@endsection
