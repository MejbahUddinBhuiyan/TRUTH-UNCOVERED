
@extends('layouts.site')

@section('title', __('dashboard.page_title'))

@section('content')

<section class="mx-auto max-w-7xl px-5 py-16">

    <!-- Dashboard heading -->
    <p class="text-sm font-bold uppercase tracking-wider
              text-[#07655d]">
        {{ __('dashboard.eyebrow') }}
    </p>

    <h1 class="mt-3 text-3xl font-extrabold sm:text-4xl">
        {{ __('dashboard.welcome', [
            'name' => auth()->user()->name
        ]) }}
    </h1>

    <p class="mt-4 text-slate-600">
        {{ __('dashboard.description') }}
    </p>

    <div class="mt-6">
        @include('reports.partials.moderation-notices')
    </div>

    <!-- Dashboard cards -->
    <div class="mt-10 grid gap-6 md:grid-cols-2">

        <!-- Account information -->
        <div class="rounded-2xl border border-slate-200
                    bg-white p-7 shadow-sm">

            <h2 class="text-xl font-bold">
                {{ __('dashboard.account_heading') }}
            </h2>

            <p class="mt-5 text-sm text-slate-500">
                {{ __('dashboard.registered_name') }}
            </p>

            <p class="mt-1 font-semibold break-words">
                {{ auth()->user()->name }}
            </p>

            {{-- Verified Citizen badge (Member-3) --}}
            <x-verified-citizen-badge :user="auth()->user()" class="mt-3" />

            <p class="mt-5 text-sm text-slate-500">
                {{ __('dashboard.email_address') }}
            </p>

            <p class="mt-1 font-semibold break-all">
                {{ auth()->user()->email }}
            </p>

        </div>

        <!-- Reporting workspace -->
        <div class="rounded-2xl border border-slate-200
                    bg-white p-7 shadow-sm">

            <h2 class="text-xl font-bold">
                {{ __('dashboard.workspace_heading') }}
            </h2>

            <p class="mt-4 leading-7 text-slate-600">
                {{ __('dashboard.workspace_description') }}
            </p>

            <p class="mt-5 text-sm font-semibold
                      text-[#07655d]">
                {{ __('dashboard.account_status') }}
            </p>

            @php
                $userDraftCount = auth()->user()->reports()->where('status', 'draft')->count();
                $userSubmittedCount = auth()->user()->reports()->where('status', '!=', 'draft')->count();
            @endphp

            <div class="mt-4 flex flex-wrap gap-3 text-xs font-bold">
                <span class="rounded-full bg-slate-100 px-3 py-1.5 text-slate-700">
                    {{ __('dashboard.drafts_count', ['count' => $userDraftCount]) }}
                </span>
                <span class="rounded-full bg-[#e6f4ef] px-3 py-1.5 text-[#07655d]">
                    {{ __('dashboard.submitted_count', ['count' => $userSubmittedCount]) }}
                </span>
            </div>

            <div class="mt-6 flex flex-wrap gap-3">
                <a
                    href="{{ route('reports.create') }}"
                    class="inline-flex items-center justify-center rounded-xl
                           bg-[#07655d] px-5 py-3 text-sm font-bold text-white
                           transition hover:bg-[#054f49]"
                >
                    {{ __('dashboard.create_report_cta') }} &rarr;
                </a>

                <a
                    href="{{ route('reports.index') }}"
                    class="inline-flex items-center justify-center rounded-xl
                           border border-slate-300 bg-white px-5 py-3 text-sm
                           font-bold text-[#102f3a] transition hover:border-[#07655d]"
                >
                    {{ __('dashboard.my_reports_cta') }}
                </a>

                <!-- Public Report Directory navigation -->
                <a
                    href="{{ route('public-reports.index') }}"
                    class="inline-flex items-center justify-center rounded-xl
                           border border-slate-200 bg-slate-50 px-5 py-3
                           text-sm font-bold text-slate-700 transition hover:bg-slate-100"
                >
                    {{ __('dashboard.browse_public_reports') }}
                </a>
            </div>

        </div>

    </div>

    {{-- Verified Citizen badge status (Member-3) --}}
    @include('citizen.verification.partials._dashboard-card')

    <!-- Logout -->
    <form
        method="POST"
        action="{{ route('logout') }}"
        class="mt-10"
    >
        @csrf

        <button
            type="submit"
            class="rounded-xl border border-slate-300
                   bg-white px-6 py-3 font-bold
                   hover:bg-slate-100"
        >
            {{ __('dashboard.sign_out') }}
        </button>

    </form>

</section>

@endsection
