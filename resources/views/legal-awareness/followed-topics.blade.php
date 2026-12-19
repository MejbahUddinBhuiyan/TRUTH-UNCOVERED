@extends('layouts.site')

@section('title', __('legal.topics.my_followed').' — Truth Uncovered')

@section('content')
<section class="mx-auto max-w-7xl px-5 py-10">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-3xl font-extrabold text-[#102f3a]">{{ __('legal.topics.my_followed') }}</h1>
            <p class="mt-2 text-slate-600">{{ __('legal.topics.followed_intro') }}</p>
        </div>
        <a href="{{ route('legal.topics.index') }}" class="rounded-xl border border-[#07655d] px-4 py-3 text-sm font-bold text-[#07655d] hover:bg-[#eff7f2]">{{ __('legal.topics.browse') }}</a>
    </div>

    <div class="mt-8 space-y-5">
        @forelse ($topics as $topic)
            <article class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h2 class="text-xl font-extrabold text-[#102f3a]">{{ $topic->localized('name') }}</h2>
                        <p class="mt-2 text-sm text-slate-600">{{ __('legal.topics.article_count', ['count' => $topic->published_articles_count]) }}</p>
                    </div>
                    <form method="POST" action="{{ route('legal.topics.unfollow', $topic) }}">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="min-h-11 rounded-xl border border-[#07655d] px-4 py-2 text-sm font-bold text-[#07655d] hover:bg-[#eff7f2]">{{ __('legal.topics.unfollow') }}</button>
                    </form>
                </div>
                @if ($topic->articles->isNotEmpty())
                    <div class="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach ($topic->articles as $article)
                            <a href="{{ route('legal.public.show', $article->slug) }}" class="rounded-xl border border-slate-200 p-4 hover:border-[#07655d]">
                                <p class="text-xs font-bold uppercase text-[#07655d]">{{ $article->category?->localized('name') }}</p>
                                <h3 class="mt-2 font-extrabold text-[#102f3a]">{{ $article->localized('title') }}</h3>
                                @if ($article->localized('excerpt'))
                                    <p class="mt-2 line-clamp-3 text-sm leading-6 text-slate-600">{{ $article->localized('excerpt') }}</p>
                                @endif
                            </a>
                        @endforeach
                    </div>
                @else
                    <p class="mt-5 text-sm text-slate-600">{{ __('legal.topics.no_published_articles') }}</p>
                @endif
            </article>
        @empty
            <p class="rounded-2xl border border-slate-200 bg-white p-8 text-slate-600">{{ __('legal.topics.followed_empty') }}</p>
        @endforelse
    </div>
    {{ $topics->links() }}
</section>
@endsection
