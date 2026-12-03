
@extends('layouts.site')

@section('title', 'Public Reports | Truth Uncovered')

@section('content')

<section class="bg-gradient-to-br from-[#f1f8f4]
                to-[#e3f0e9] py-16">

    <div class="mx-auto max-w-7xl px-5">

        <p class="text-sm font-bold uppercase
                  tracking-widest text-[#07655d]">
            Public information
        </p>

        <h1 class="mt-4 text-4xl font-extrabold
                   text-[#102f3a] sm:text-5xl">
            Public Verified Report Directory
        </h1>

        <p class="mt-5 max-w-3xl text-lg leading-8
                  text-slate-600">
            Explore approved public summaries of
            community concerns across Bangladesh.
            Search by keyword, category, location,
            or incident date.
        </p>

        <div class="mt-6 rounded-xl border
                    border-amber-200 bg-white/80 p-4
                    text-sm leading-6 text-slate-600">

            Publication approval does not independently
            establish an allegation as fact.
            Current example records are fictional.
            Private reporter identities and evidence
            are not displayed here.

        </div>
    </div>
</section>

<section class="mx-auto max-w-7xl px-5 py-12">

    <!-- Filter panel -->
    <div class="rounded-3xl border border-slate-200
                bg-white p-6 shadow-sm md:p-8">

        <h2 class="text-xl font-extrabold">
            Search public reports
        </h2>

        <form
            method="GET"
            action="{{ route('public-reports.index') }}"
            class="mt-6 space-y-5"
        >

            <!-- Keyword search -->
            <div>
                <label
                    for="search"
                    class="mb-2 block text-sm font-bold"
                >
                    Search by keyword
                </label>

                <input
                    id="search"
                    type="search"
                    name="search"
                    maxlength="100"
                    value="{{ $filters['search'] ?? '' }}"
                    placeholder="Search reports, references, institutions..."
                    class="w-full rounded-xl border
                           border-slate-300 bg-white
                           px-4 py-3 outline-none
                           focus:border-[#07655d]"
                >
            </div>

            <!-- Category and division -->
            <div class="grid gap-5 md:grid-cols-2">

                <div>
                    <label
                        for="category"
                        class="mb-2 block text-sm font-bold"
                    >
                        Category
                    </label>

                    <select
                        id="category"
                        name="category"
                        class="w-full rounded-xl border
                               border-slate-300 bg-white
                               px-4 py-3"
                    >
                        <option value="">All categories</option>

                        @foreach ($categories as $category)
                            <option
                                value="{{ $category }}"
                                @selected(
                                    ($filters['category'] ?? '') === $category
                                )
                            >
                                {{ $category }}
                            </option>
                        @endforeach

                    </select>
                </div>

                <div>
                    <label
                        for="division"
                        class="mb-2 block text-sm font-bold"
                    >
                        Division
                    </label>

                    <select
                        id="division"
                        name="division"
                        class="w-full rounded-xl border
                               border-slate-300 bg-white
                               px-4 py-3"
                    >
                        <option value="">All divisions</option>

                        @foreach ($divisions as $division)
                            <option
                                value="{{ $division }}"
                                @selected(
                                    ($filters['division'] ?? '') === $division
                                )
                            >
                                {{ $division }}
                            </option>
                        @endforeach

                    </select>
                </div>

            </div>

            <!-- Date range -->
            <div class="grid gap-5 md:grid-cols-2">

                <div>
                    <label
                        for="from"
                        class="mb-2 block text-sm font-bold"
                    >
                        Incident date from
                    </label>

                    <input
                        id="from"
                        type="date"
                        name="from"
                        value="{{ $filters['from'] ?? '' }}"
                        class="w-full rounded-xl border
                               border-slate-300 px-4 py-3"
                    >

                    @error('from')
                        <p class="mt-2 text-sm text-red-700">
                            {{ $message }}
                        </p>
                    @enderror
                </div>

                <div>
                    <label
                        for="to"
                        class="mb-2 block text-sm font-bold"
                    >
                        Incident date to
                    </label>

                    <input
                        id="to"
                        type="date"
                        name="to"
                        value="{{ $filters['to'] ?? '' }}"
                        class="w-full rounded-xl border
                               border-slate-300 px-4 py-3"
                    >

                    @error('to')
                        <p class="mt-2 text-sm text-red-700">
                            {{ $message }}
                        </p>
                    @enderror
                </div>

            </div>

            <div class="flex flex-wrap gap-3">

                <button
                    type="submit"
                    class="rounded-xl bg-[#07655d]
                           px-7 py-3 font-bold text-white
                           hover:bg-[#054f49]"
                >
                    Apply Filters
                </button>

                <a
                    href="{{ route('public-reports.index') }}"
                    class="rounded-xl border border-slate-300
                           bg-white px-7 py-3 font-bold
                           hover:bg-slate-100"
                >
                    Reset
                </a>

            </div>
        </form>
    </div>

    <!-- Results header -->
    <div class="mt-12 flex flex-wrap items-center
                justify-between gap-4">

        <div>
            <h2 class="text-2xl font-extrabold">
                Public reports
            </h2>

            <p class="mt-2 text-sm text-slate-500">
                {{ $reports->total() }}
                approved public
                {{ $reports->total() === 1 ? 'summary' : 'summaries' }}
                found
            </p>
        </div>

        <span class="rounded-full bg-[#e8f4ee]
                     px-4 py-2 text-xs font-bold
                     text-[#07655d]">
            APPROVED FOR PUBLICATION
        </span>

    </div>

    <!-- Report cards -->
    @if ($reports->count() > 0)

        <div class="mt-7 grid gap-6
                    md:grid-cols-2 lg:grid-cols-3">

            @foreach ($reports as $report)

                <article
                    class="flex h-full flex-col rounded-2xl
                           border border-slate-200
                           bg-white p-6 shadow-sm
                           transition hover:shadow-md"
                >

                    <div class="flex items-center
                                justify-between gap-2">

                        <span
                            class="rounded-full bg-[#e8f4ee]
                                   px-3 py-1 text-xs
                                   font-bold text-[#07655d]"
                        >
                            {{ $report->category }}
                        </span>

                        <span class="text-xs text-slate-500">
                            {{ $report->reference }}
                        </span>

                    </div>

                    <h3 class="mt-5 text-xl font-extrabold
                               leading-snug text-[#102f3a]">
                        {{ $report->title }}
                    </h3>

                    <p class="mt-4 flex-1 text-sm
                              leading-7 text-slate-600">
                        {{ \Illuminate\Support\Str::limit(
                            $report->summary,
                            170
                        ) }}
                    </p>

                    <div class="mt-6 border-t border-slate-100
                                pt-5 text-sm">

                        <p class="font-semibold text-slate-700">
                            {{ $report->division }}
                            @if ($report->district)
                                · {{ $report->district }}
                            @endif
                        </p>

                        @if ($report->incident_date)
                            <p class="mt-2 text-slate-500">
                                Incident:
                                {{ $report->incident_date->format('d M Y') }}
                            </p>
                        @endif

                        @if ($report->published_at)
                            <p class="mt-2 text-slate-500">
                                Published:
                                {{ $report->published_at->format('d M Y') }}
                            </p>
                        @endif

                    </div>

                    
<a
    href="{{ route('public-reports.show', [
        'reference' => $report->reference
    ]) }}"
    class="mt-5 inline-flex items-center
           justify-center rounded-xl bg-[#07655d]
           px-5 py-3 text-sm font-bold text-white
           transition hover:bg-[#054f49]"
>
    View Details
    <span class="ml-2" aria-hidden="true">&rarr;</span>
</a>


                </article>

            @endforeach

        </div>

        <!-- Pagination -->
        <div class="mt-10">
            {{ $reports->links() }}
        </div>

    @else

        <!-- Empty results -->
        <div class="mt-8 rounded-3xl border
                    border-slate-200 bg-white
                    px-6 py-16 text-center">

            <h3 class="text-2xl font-extrabold">
                No matching reports found
            </h3>

            <p class="mx-auto mt-4 max-w-md
                      text-slate-600">
                Try another keyword, category, division,
                or date range.
            </p>

            <a
                href="{{ route('public-reports.index') }}"
                class="mt-7 inline-block rounded-xl
                       bg-[#07655d] px-6 py-3
                       font-bold text-white"
            >
                Clear Filters
            </a>

        </div>

    @endif

</section>

@endsection
