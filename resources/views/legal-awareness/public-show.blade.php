@extends('layouts.site')

@section('title', $article->localized('title').' — Truth Uncovered')
@section('meta_description', $article->localized('excerpt') ?? \Illuminate\Support\Str::limit($article->localized('body'), 160))

@section('content')
<article class="mx-auto max-w-4xl space-y-8 px-5 py-10">
    <a href="{{ route('legal.public.index') }}" class="inline-block text-sm font-bold text-[#07655d] hover:underline">&larr; {{ __('legal.public.back') }}</a>
    <header class="rounded-3xl border border-[#dce8e1] bg-white p-6 shadow-sm sm:p-10">
        <p class="text-sm font-bold uppercase tracking-wide text-[#07655d]">{{ $article->category?->localized('name') }}</p>
        <h1 class="mt-4 break-words text-3xl font-extrabold leading-tight text-[#102f3a] sm:text-4xl">{{ $article->localized('title') }}</h1>
        <p class="mt-4 text-sm text-slate-500">{{ __('legal.public.published', ['date' => $article->published_at?->timezone('Asia/Dhaka')->format('d M Y')]) }}</p>
        <p class="mt-1 text-sm text-slate-500">{{ __('legal.public.updated', ['date' => $article->updated_at?->timezone('Asia/Dhaka')->format('d M Y')]) }}</p>
        <p class="mt-1 text-sm text-slate-600">{{ __('legal.public.author', ['name' => $article->author?->name ?? __('legal.public.former_author')]) }}</p>
        @if ($article->topics->isNotEmpty())
            <div class="mt-5 flex flex-wrap items-center gap-2" aria-label="{{ __('legal.public.topics') }}">
                @foreach ($article->topics as $topic)
                    <div class="flex items-center gap-2 rounded-full bg-[#eff7f2] px-3 py-1 text-sm font-semibold text-[#075e56]">
                        <a href="{{ route('legal.public.index', ['topic' => $topic->slug]) }}" class="hover:underline">{{ $topic->localized('name') }}</a>
                        @auth
                            @if (in_array($topic->getKey(), $followedTopicIds, true))
                                <form method="POST" action="{{ route('legal.topics.unfollow', $topic) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="underline">{{ __('legal.topics.unfollow') }}</button>
                                </form>
                            @else
                                <form method="POST" action="{{ route('legal.topics.follow', $topic) }}">
                                    @csrf
                                    <button type="submit" class="underline">{{ __('legal.topics.follow') }}</button>
                                </form>
                            @endif
                        @else
                            <a href="{{ route('login') }}" class="underline">{{ __('legal.topics.login_prompt') }}</a>
                        @endauth
                    </div>
                @endforeach
            </div>
        @endif
    </header>

    @if ($article->localized('excerpt'))
        <p class="rounded-2xl bg-[#eff7f2] p-5 text-lg leading-8 text-slate-700">{{ $article->localized('excerpt') }}</p>
    @endif
    @include('legal-awareness._article-body')

    @if ($sources->isNotEmpty())
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm" aria-labelledby="article-sources">
            <h2 id="article-sources" class="text-xl font-extrabold text-[#102f3a]">{{ __('legal.public.sources') }}</h2>
            <ul class="mt-4 list-disc space-y-2 pl-5">
                @foreach ($sources as $source)
                    <li><a href="{{ $source['url'] }}" target="_blank" rel="noopener noreferrer" class="break-all font-semibold text-[#07655d] underline">{{ $source['label'] }}</a></li>
                @endforeach
            </ul>
        </section>
    @endif

    <aside class="rounded-2xl border border-amber-200 bg-amber-50 p-6 text-amber-950" aria-labelledby="legal-disclaimer">
        <h2 id="legal-disclaimer" class="font-extrabold">{{ __('legal.public.disclaimer_title') }}</h2>
        <p class="mt-2 text-sm leading-6">{{ __('legal.public.disclaimer') }}</p>
    </aside>

    @if ($related->isNotEmpty())
        <section aria-labelledby="related-articles">
            <h2 id="related-articles" class="text-2xl font-extrabold text-[#102f3a]">{{ __('legal.public.related') }}</h2>
            <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($related as $relatedArticle)
                    <a href="{{ route('legal.public.show', $relatedArticle->slug) }}" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm hover:border-[#07655d]">
                        <p class="text-xs font-bold uppercase tracking-wide text-[#07655d]">{{ $relatedArticle->category?->localized('name') }}</p>
                        <p class="mt-2 font-extrabold text-[#102f3a]">{{ $relatedArticle->localized('title') }}</p>
                        @if ($relatedArticle->localized('excerpt'))<p class="mt-2 line-clamp-3 text-sm leading-6 text-slate-600">{{ $relatedArticle->localized('excerpt') }}</p>@endif
                    </a>
                @endforeach
            </div>
        </section>
    @endif
</article>
@endsection
