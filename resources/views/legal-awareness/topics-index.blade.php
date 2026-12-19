@extends('layouts.site')

@section('title', __('legal.topics.title').' — Truth Uncovered')

@section('content')
<section class="bg-gradient-to-br from-[#f7faf7] via-[#f1f8f4] to-[#e2f0e9]">
    <div class="mx-auto max-w-7xl px-5 py-12">
        <a href="{{ route('legal.public.index') }}" class="text-sm font-bold text-[#07655d] hover:underline">&larr; {{ __('legal.public.back') }}</a>
        <h1 class="mt-4 text-4xl font-extrabold text-[#102f3a]">{{ __('legal.topics.title') }}</h1>
        <p class="mt-3 max-w-3xl leading-7 text-slate-600">{{ __('legal.topics.intro') }}</p>
        @auth
            <a href="{{ route('legal.followed-topics.index') }}" class="mt-5 inline-flex min-h-11 items-center rounded-xl bg-[#07655d] px-5 py-3 text-sm font-bold text-white hover:bg-[#054f49]">{{ __('legal.topics.my_followed') }}</a>
        @endauth
    </div>
</section>

<section class="mx-auto max-w-7xl px-5 py-10">
    @forelse ($topics as $topic)
        <article class="mb-5 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h2 class="text-xl font-extrabold text-[#102f3a]">{{ $topic->localized('name') }}</h2>
                    @if ($topic->localized('description'))
                        <p class="mt-2 text-sm leading-6 text-slate-600">{{ $topic->localized('description') }}</p>
                    @endif
                    <p class="mt-2 text-xs font-semibold text-[#07655d]">{{ __('legal.topics.article_count', ['count' => $topic->published_articles_count]) }}</p>
                </div>
                @auth
                    @if (in_array($topic->getKey(), $followedTopicIds, true))
                        <form method="POST" action="{{ route('legal.topics.unfollow', $topic) }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="min-h-11 rounded-xl border border-[#07655d] px-4 py-2 text-sm font-bold text-[#07655d] hover:bg-[#eff7f2]">{{ __('legal.topics.unfollow') }}</button>
                        </form>
                    @else
                        <form method="POST" action="{{ route('legal.topics.follow', $topic) }}">
                            @csrf
                            <button type="submit" class="min-h-11 rounded-xl bg-[#07655d] px-4 py-2 text-sm font-bold text-white hover:bg-[#054f49]">{{ __('legal.topics.follow') }}</button>
                        </form>
                    @endif
                @else
                    <a href="{{ route('login') }}" class="min-h-11 rounded-xl border border-[#07655d] px-4 py-3 text-sm font-bold text-[#07655d] hover:bg-[#eff7f2]">{{ __('legal.topics.login_prompt') }}</a>
                @endauth
            </div>
            @if ($topic->articles->isNotEmpty())
                <ul class="mt-5 divide-y divide-slate-100">
                    @foreach ($topic->articles as $article)
                        <li class="py-3">
                            <a href="{{ route('legal.public.show', $article->slug) }}" class="font-bold text-[#07655d] underline">{{ $article->localized('title') }}</a>
                            @if ($article->localized('excerpt'))
                                <p class="mt-1 text-sm leading-6 text-slate-600">{{ $article->localized('excerpt') }}</p>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </article>
    @empty
        <p class="rounded-2xl border border-slate-200 bg-white p-8 text-slate-600">{{ __('legal.topics.empty') }}</p>
    @endforelse
</section>
@endsection
