@extends('layouts.site')

@section('title', __('report_making.page_title_edit'))

@section('content')

<section class="bg-gradient-to-br from-[#f1f8f4] to-[#e3f0e9] py-14">
    <div class="mx-auto max-w-7xl px-5">
        <a
            href="{{ route('reports.index') }}"
            class="inline-flex items-center gap-2 text-sm font-bold text-[#07655d] hover:underline"
        >
            &larr; {{ __('report_making.actions.back_to_my_reports') }}
        </a>

        <div class="mt-6 flex flex-wrap items-center gap-3">
            @include('reports.partials._status-badge', ['status' => $report->status])
            <span class="text-xs font-mono text-slate-500">{{ $report->uuid }}</span>
        </div>

        <h1 class="mt-4 text-3xl font-extrabold text-[#102f3a] sm:text-5xl">
            {{ __('report_making.edit_heading') }}
        </h1>

        <p class="mt-4 max-w-3xl text-base leading-7 text-slate-600">
            {{ __('report_making.edit_intro') }}
        </p>
    </div>
</section>

<section class="mx-auto max-w-7xl px-5 py-10">
    @if (session('status'))
        <div class="mb-6 rounded-2xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-semibold text-emerald-900" role="status">
            {{ session('status') }}
        </div>
    @endif

    @if (session('error'))
        <div class="mb-6 rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm font-semibold text-rose-900" role="alert">
            {{ session('error') }}
        </div>
    @endif

    <div class="grid items-start gap-8 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            @include('reports.partials._form', ['report' => $report])

            <div class="flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-rose-200 bg-rose-50/60 p-5">
                <p class="text-xs font-semibold text-rose-900">
                    {{ __('report_making.aside.point_1') }}
                </p>

                <form
                    method="POST"
                    action="{{ route('reports.destroy', $report) }}"
                    onsubmit="return confirm('{{ __('report_making.actions.delete_confirm') }}')"
                >
                    @csrf
                    @method('DELETE')
                    <button
                        type="submit"
                        class="rounded-xl border border-rose-300 bg-white px-4 py-2 text-xs font-bold text-rose-700 hover:bg-rose-100"
                    >
                        {{ __('report_making.actions.delete_draft') }}
                    </button>
                </form>
            </div>
        </div>

        <aside class="rounded-3xl border border-[#dcece0] bg-[#f2f7f3] p-6">
            <h2 class="text-lg font-extrabold text-[#102f3a]">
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
                    href="{{ route('reports.show', $report) }}"
                    class="inline-flex items-center gap-2 text-sm font-bold text-[#07655d] hover:underline"
                >
                    {{ __('report_making.actions.view_details') }} &rarr;
                </a>
            </div>
        </aside>
    </div>
</section>

@endsection
