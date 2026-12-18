{{-- Shared public rendering of a story (public page and admin preview). Escaped output only. --}}
@php $locale = $locale ?? app()->getLocale(); @endphp
<article class="space-y-8" @if ($locale === 'bn') lang="bn" @endif data-story-body>
    @foreach (\App\Models\ImpactStory::SECTIONS as $index => $section)
        @php $text = $story->localized($section, $locale); @endphp
        @if (filled($text))
            @if ($section === 'outcome')
                <section class="rounded-3xl border border-[#bfe2d6] bg-[#eff7f2] p-6 sm:p-8" aria-labelledby="story-{{ $section }}" data-outcome-card>
                    <p class="text-sm font-bold uppercase tracking-wide text-[#07655d]">{{ __('impact.public.documented_outcome') }}@if ($story->caseOutcome) · {{ __('impact.outcome_types.'.$story->caseOutcome->outcome_type) }}@endif</p>
                    <h2 id="story-{{ $section }}" class="mt-2 text-2xl font-extrabold text-[#102f3a]">{{ $index + 1 }}. {{ __('impact.public.sections.'.$section) }}</h2>
                    <div class="mt-4 max-w-prose whitespace-pre-line break-words text-lg leading-8 text-slate-800">{{ $text }}</div>
                    @if ($story->caseOutcome)
                        <p class="mt-5 rounded-xl bg-white p-4 leading-7 text-slate-700">{{ $story->caseOutcome->publicSummary($locale) }}</p>
                    @endif
                </section>
            @else
                <section aria-labelledby="story-{{ $section }}">
                    <h2 id="story-{{ $section }}" class="text-2xl font-extrabold text-[#102f3a]">{{ $index + 1 }}. {{ __('impact.public.sections.'.$section) }}</h2>
                    <div class="mt-4 max-w-prose whitespace-pre-line break-words text-lg leading-8 text-slate-700">{{ $text }}</div>
                </section>
            @endif
        @endif
    @endforeach
</article>
