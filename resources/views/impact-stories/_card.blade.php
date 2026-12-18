<article class="flex h-full min-w-0 flex-col rounded-3xl border border-slate-200 bg-white p-6 shadow-sm" data-story-card>
    <div class="flex flex-wrap items-center gap-2">
        <span class="rounded-full bg-[#eff7f2] px-3 py-1 text-xs font-bold text-[#07655d]">{{ $story->categoryLabel() }}</span>
        <span class="rounded-full border border-emerald-200 bg-emerald-50 px-3 py-1 text-xs font-bold text-emerald-800">✓ {{ __('impact.public.documented_outcome') }}</span>
    </div>
    <h3 class="mt-4 break-words text-xl font-extrabold leading-snug text-[#102f3a]">
        <a href="{{ route('impact-stories.show', $story->slug) }}" class="hover:text-[#07655d] focus:outline-none focus:ring-2 focus:ring-[#07655d]">{{ $story->localized('title') }}</a>
    </h3>
    <p class="mt-3 flex-1 break-words leading-7 text-slate-600">{{ $story->localized('summary') }}</p>
    <p class="mt-4 text-sm text-slate-500">
        @if ($story->localized('location')){{ $story->localized('location') }} · @endif
        {{ __('impact.public.published_on', ['date' => $story->published_at?->copy()->timezone('Asia/Dhaka')->locale(app()->getLocale())->translatedFormat('d M Y')]) }}
    </p>
    <div class="mt-5 flex flex-wrap items-center gap-2">
        <a href="{{ route('impact-stories.show', $story->slug) }}" class="inline-flex min-h-11 items-center rounded-xl bg-[#07655d] px-5 py-2 text-sm font-bold text-white hover:bg-[#054e48]">{{ __('impact.public.read') }}</a>
        @include('impact-stories._share', ['story' => $story, 'compact' => true])
    </div>
</article>
