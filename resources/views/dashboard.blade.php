
@extends('layouts.site')

@section('title', 'Dashboard | Truth Uncovered')

@section('content')
<section class="mx-auto max-w-7xl px-5 py-16">

    <p class="text-sm font-bold uppercase tracking-wider
              text-[#07655d]">
        Citizen dashboard
    </p>

    <h1 class="mt-3 text-3xl font-extrabold sm:text-4xl">
        Welcome, {{ auth()->user()->name }}
    </h1>

    <p class="mt-4 text-slate-600">
        Your private Truth Uncovered workspace.
    </p>

    <div class="mt-10 grid gap-6 md:grid-cols-2">

        <div class="rounded-2xl border border-slate-200
                    bg-white p-7 shadow-sm">
            <h2 class="text-xl font-bold">
                My Account
            </h2>

            <p class="mt-5 text-sm text-slate-500">
                Registered name
            </p>

            <p class="mt-1 font-semibold">
                {{ auth()->user()->name }}
            </p>

            <p class="mt-5 text-sm text-slate-500">
                Email address
            </p>

            <p class="mt-1 font-semibold break-all">
                {{ auth()->user()->email }}
            </p>
        </div>

        <div class="rounded-2xl border border-slate-200
                    bg-white p-7 shadow-sm">

            <h2 class="text-xl font-bold">
                Reporting workspace
            </h2>

            <p class="mt-4 leading-7 text-slate-600">
                Report creation, submission tracking,
                and the public report directory interface
                will be connected in the upcoming milestones.
            </p>

            <p class="mt-5 text-sm font-semibold text-[#07655d]">
                Account access is now available.
            </p>
        </div>
    </div>

    <form method="POST"
          action="{{ route('logout') }}"
          class="mt-10">
        @csrf

        <button
            type="submit"
            class="rounded-xl border border-slate-300
                   bg-white px-6 py-3 font-bold
                   hover:bg-slate-100"
        >
            Sign out
        </button>
    </form>

</section>
@endsection
