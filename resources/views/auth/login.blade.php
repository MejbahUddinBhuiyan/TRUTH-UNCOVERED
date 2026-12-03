@extends('layouts.site')

@section('title', __('citizen.login_page_title'))

@section('content')

<section class="px-5 py-20">

    <div class="mx-auto max-w-lg rounded-3xl
                border border-slate-200 bg-white
                p-8 shadow-sm">

        <p class="text-sm font-bold text-[#07655d]">
            {{ __('citizen.login_eyebrow') }}
        </p>

        <h1 class="mt-3 text-3xl font-extrabold">
            {{ __('citizen.login_heading') }}
        </h1>

        <p class="mt-3 text-sm leading-7 text-slate-600">
            {{ __('citizen.login_description') }}
        </p>

        <form
            method="POST"
            action="{{ route('login') }}"
            class="mt-8 space-y-5"
        >
            @csrf

            <!-- Email -->
            <div>
                <label for="email"
                       class="mb-2 block text-sm font-bold">
                    {{ __('citizen.email') }}
                </label>

                <input
                    id="email"
                    type="email"
                    name="email"
                    value="{{ old('email') }}"
                    autocomplete="email"
                    required
                    class="w-full rounded-xl border border-slate-300
                           px-4 py-3 outline-none
                           focus:border-[#07655d]"
                >

                @error('email')
                    <p role="alert"
                       class="mt-2 text-sm text-red-700">
                        {{ $message }}
                    </p>
                @enderror
            </div>

            <!-- Password -->
            <div>
                <label for="password"
                       class="mb-2 block text-sm font-bold">
                    {{ __('citizen.password') }}
                </label>

                <input
                    id="password"
                    type="password"
                    name="password"
                    autocomplete="current-password"
                    required
                    class="w-full rounded-xl border border-slate-300
                           px-4 py-3 outline-none
                           focus:border-[#07655d]"
                >

                @error('password')
                    <p role="alert"
                       class="mt-2 text-sm text-red-700">
                        {{ $message }}
                    </p>
                @enderror
            </div>

            <label class="flex items-center gap-3 text-sm
                          text-slate-600">

                <input
                    type="checkbox"
                    name="remember"
                    value="1"
                    @checked(old('remember'))
                    class="accent-[#07655d]"
                >

                {{ __('citizen.remember_me') }}
            </label>

            <button
                type="submit"
                class="w-full rounded-xl bg-[#07655d]
                       px-5 py-3 font-bold text-white
                       hover:bg-[#054f49]"
            >
                {{ __('citizen.login_button') }}
            </button>

        </form>

        <p class="mt-7 text-center text-sm text-slate-600">
            {{ __('citizen.no_account') }}

            <a href="{{ route('register') }}"
               class="font-bold text-[#07655d] hover:underline">
                {{ __('citizen.sign_up') }}
            </a>
        </p>

    </div>

</section>

@endsection
