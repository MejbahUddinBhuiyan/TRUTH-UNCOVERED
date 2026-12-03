@extends('layouts.site')

@section('title', __('citizen.register_page_title'))

@section('content')

<section class="px-5 py-16">

    <div class="mx-auto max-w-lg rounded-3xl
                border border-slate-200 bg-white
                p-8 shadow-sm">

        <p class="text-sm font-bold text-[#07655d]">
            {{ __('citizen.register_eyebrow') }}
        </p>

        <h1 class="mt-3 text-3xl font-extrabold">
            {{ __('citizen.register_heading') }}
        </h1>

        <p class="mt-3 text-sm leading-7 text-slate-600">
            {{ __('citizen.register_description') }}
        </p>

        <form
            method="POST"
            action="{{ route('register') }}"
            class="mt-8 space-y-5"
        >
            @csrf

            <!-- Name -->
            <div>
                <label for="name"
                       class="mb-2 block text-sm font-bold">
                    {{ __('citizen.full_name') }}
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
                    <p role="alert"
                       class="mt-2 text-sm text-red-700">
                        {{ $message }}
                    </p>
                @enderror
            </div>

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
                    maxlength="254"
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
                    autocomplete="new-password"
                    minlength="8"
                    required
                    class="w-full rounded-xl border border-slate-300
                           px-4 py-3 outline-none
                           focus:border-[#07655d]"
                >

                <p class="mt-2 text-xs text-slate-500">
                    {{ __('citizen.password_hint') }}
                </p>

                @error('password')
                    <p role="alert"
                       class="mt-2 text-sm text-red-700">
                        {{ $message }}
                    </p>
                @enderror
            </div>

            <!-- Confirm password -->
            <div>
                <label for="password_confirmation"
                       class="mb-2 block text-sm font-bold">
                    {{ __('citizen.confirm_password') }}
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
                {{ __('citizen.create_account') }}
            </button>

        </form>

        <p class="mt-7 text-center text-sm text-slate-600">
            {{ __('citizen.already_registered') }}

            <a href="{{ route('login') }}"
               class="font-bold text-[#07655d] hover:underline">
                {{ __('citizen.sign_in') }}
            </a>
        </p>

    </div>

</section>

@endsection
