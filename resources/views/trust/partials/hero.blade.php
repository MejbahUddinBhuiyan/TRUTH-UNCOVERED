{{-- Expects $eyebrow, $heading, optional $description --}}
<section class="bg-gradient-to-br from-[#f1f8f4] to-[#e3f0e9] py-12">
    <div class="mx-auto max-w-7xl px-5">
        <p class="text-sm font-bold uppercase tracking-widest text-[#07655d]">{{ $eyebrow }}</p>
        <h1 class="mt-3 text-3xl font-extrabold text-[#102f3a] sm:text-4xl">{{ $heading }}</h1>
        @isset($description)
            <p class="mt-4 max-w-3xl text-base leading-7 text-slate-600">{{ $description }}</p>
        @endisset
    </div>
</section>
