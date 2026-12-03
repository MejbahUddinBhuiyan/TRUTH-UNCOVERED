
@extends('layouts.site')

@section('title', 'Create Account | Truth Uncovered')

@section('content')
<section class="px-5 py-16">
    <div class="mx-auto max-w-lg rounded-3xl
                border border-slate-200 bg-white p-8 shadow-sm">

        <p class="text-sm font-bold text-[#07655d]">
            JOIN TRUTH UNCOVERED
        </p>

        <h1 class="mt-3 text-3xl font-extrabold">
            Create your account
        </h1>

        <p class="mt-3 text-sm leading-6 text-slate-600">
            Register to access your private citizen dashboard.
            Do not submit actual sensitive incidents while
            this platform is under development.
        </p>

        <form method="POST"
              action="{{ route('register') }}"
              class="mt-8 space-y-5">

            @csrf

            <div>
                <label for="name"
                       class="mb-2 block text-sm font-bold">
                    Full name
                </label>

                <input
                    id="name"
                    type="text"
                    name="name"
                    value="{{ old('name') }}"
                    autocomplete="name"
                    maxlength="255"
                    required
                    class="w-full rounded-xl border border-slate-300
                           px-4 py-3 outline-none
                           focus:border-[#07655d]"
                >

                @error('name')
                    <p class="mt-2 text-sm text-red-700">
                        {{ $message }}
                    </p>
                @enderror
            </div>

            <div>
                <label for="email"
                       class="mb-2 block text-sm font-bold">
                    Email address
                </label>

                <input
                    id="email"
                    type="email"
                    name="email"
                    value="{{ old('email') }}"
                    autocomplete="email"
                    maxlength="254"
                    required
                    class="w-full rounded-xl border border-slate-300
                           px-4 py-3 outline-none
                           focus:border-[#07655d]"
                >

                @error('email')
                    <p class="mt-2 text-sm text-red-700">
                        {{ $message }}
                    </p>
                @enderror
            </div>

            <div>
                <label for="password"
                       class="mb-2 block text-sm font-bold">
                    Password
                </label>

                <input
                    id="password"
                    type="password"
                    name="password"
                    autocomplete="new-password"
                    minlength="8"
                    required
                    class="w-full rounded-xl border border-slate-300
                           px-4 py-3 outline-none
                           focus:border-[#07655d]"
                >

                <p class="mt-2 text-xs text-slate-500">
                    At least 8 characters, including letters
                    and numbers.
                </p>

                @error('password')
                    <p class="mt-2 text-sm text-red-700">
                        {{ $message }}
                    </p>
                @enderror
            </div>

            <div>
                <label for="password_confirmation"
                       class="mb-2 block text-sm font-bold">
                    Confirm password
                </label>

                <input
                    id="password_confirmation"
                    type="password"
                    name="password_confirmation"
                    autocomplete="new-password"
                    minlength="8"
                    required
                    class="w-full rounded-xl border border-slate-300
                           px-4 py-3 outline-none
                           focus:border-[#07655d]"
                >
            </div>

            <button
                type="submit"
                class="w-full rounded-xl bg-[#07655d]
                       px-5 py-3 font-bold text-white
                       hover:bg-[#054f49]"
            >
                Create Account
            </button>
        </form>

        <p class="mt-7 text-center text-sm text-slate-600">
            Already have an account?
            <a href="{{ route('login') }}"
               class="font-bold text-[#07655d] hover:underline">
                Sign in
            </a>
        </p>

    </div>
</section>
@endsection
