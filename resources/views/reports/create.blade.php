@extends('layouts.site')

@section('title', __('report_making.page_title_create'))

@section('content')

<section class="bg-gradient-to-br from-[#f1f8f4] to-[#e3f0e9] py-14">

    <div class="mx-auto max-w-7xl px-5">

        <p class="text-xs font-extrabold uppercase tracking-widest text-[#07655d]">
            {{ __('report_making.eyebrow') }}
        </p>

        <h1 class="mt-3 text-3xl font-extrabold text-[#102f3a] sm:text-5xl">
            {{ __('report_making.create_heading') }}
        </h1>

        <p class="mt-4 max-w-3xl text-base leading-7 text-slate-600">
            {{ __('report_making.create_intro') }}
        </p>

    </div>

</section>

<section class="mx-auto max-w-7xl px-5 py-10">

    @include('reports.partials.moderation-notices')

    @if (session('error'))

        <div
            class="mb-6 rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm font-semibold text-rose-900"
            role="alert"
        >
            {{ session('error') }}
        </div>

    @endif

    <div class="grid items-start gap-8 lg:grid-cols-3">

        <div class="lg:col-span-2">

            {{-- Existing three-step online report wizard --}}

            @include('reports.partials._form')

            {{-- Offline reporting is available to citizens --}}

            @unless(auth()->user()->isAdmin())

                <link rel="stylesheet" href="{{ asset('offline-report.css') }}">

                <p class="mt-6 text-sm text-slate-600">
                    <a
                        href="{{ url('/offline-report.html') }}"
                        class="font-bold text-[#07655d] hover:underline"
                        data-simple-offline-link
                        data-offline-email="{{ auth()->user()->email }}"
                    >{{ app()->getLocale() === 'bn' ? 'এই ডিভাইসে সংরক্ষিত রিপোর্ট খুলুন' : 'Open reports saved on this device' }}</a>
                </p>

                <noscript>

                    <p class="mt-4 text-sm text-slate-600">
                        {{ app()->getLocale() === 'bn'
                            ? 'অফলাইন রিপোর্টিং ব্যবহারের জন্য জাভাস্ক্রিপ্ট চালু করুন।'
                            : 'Enable JavaScript to use offline reporting.' }}
                    </p>

                </noscript>

            @endunless

        </div>

        <aside class="rounded-3xl border border-[#dcece0] bg-[#f2f7f3] p-6">

            <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-white text-[#07655d] shadow-sm">

                <svg
                    xmlns="http://www.w3.org/2000/svg"
                    viewBox="0 0 24 24"
                    class="h-6 w-6"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="2"
                    aria-hidden="true"
                >
                    <path d="M12 2 20 6v6c0 5-3.2 8.5-8 10-4.8-1.5-8-5-8-10V6l8-4Z"/>
                    <path d="m9 12 2 2 4-4"/>
                </svg>

            </div>

            <h2 class="mt-4 text-lg font-extrabold text-[#102f3a]">
                {{ __('report_making.aside.heading') }}
            </h2>

            <ul class="mt-4 space-y-3 text-sm leading-6 text-slate-600">

                <li>&bull; {{ __('report_making.aside.point_1') }}</li>

                <li>&bull; {{ __('report_making.aside.point_2') }}</li>

                <li>&bull; {{ __('report_making.aside.point_3') }}</li>

                <li>&bull; {{ __('report_making.aside.point_4') }}</li>

            </ul>

            <div class="mt-6 border-t border-slate-200 pt-5">

                <a
                    href="{{ route('reports.index') }}"
                    class="inline-flex items-center gap-2 text-sm font-bold text-[#07655d] hover:underline"
                >
                    {{ __('report_making.actions.back_to_my_reports') }} &rarr;
                </a>

            </div>

        </aside>

    </div>

</section>

@endsection
