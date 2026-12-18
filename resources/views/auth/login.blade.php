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

        @php
            $selectedAccountType = old('account_type', 'citizen');
        @endphp

        <form
            method="POST"
            action="{{ route('login') }}"
            class="mt-8 space-y-5"
            data-auth-role-form
        >
            @csrf

            <!-- Account type selector -->
            <div>
                <span class="mb-2 block text-sm font-bold">
                    {{ __('citizen.account_type_label') }}
                </span>

                <div class="grid grid-cols-3 gap-2.5">
                    @foreach (['citizen', 'admin', 'other'] as $roleOption)
                        <label
                            data-role-option
                            class="flex focus-within:ring-2 focus-within:ring-offset-2 focus-within:ring-[#07655d] cursor-pointer items-center justify-center gap-2 rounded-xl border px-3 py-2.5 text-center text-xs font-bold transition sm:text-sm {{ $selectedAccountType === $roleOption ? 'border-[#07655d] bg-[#e6f4ef] text-[#07655d]' : 'border-slate-300 bg-white text-slate-700 hover:border-[#07655d]' }}"
                        >
                            <input
                                type="radio"
                                name="account_type"
                                value="{{ $roleOption }}"
                                @checked($selectedAccountType === $roleOption)
                                class="sr-only"
                            >
                            <span>{{ __('citizen.account_types.'.$roleOption) }}</span>
                        </label>
                    @endforeach
                </div>

                @error('account_type')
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
                    required
                    placeholder="name@example.com"
                    class="w-full rounded-xl border border-slate-300
                           px-4 py-3 outline-none
                           focus:border-[#07655d]"
                >

                <p
                    data-admin-email-hint
                    @if ($selectedAccountType !== 'admin') hidden @endif
                    class="mt-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs font-semibold text-amber-900"
                >
                    {{ __('citizen.admin_email_hint') }}
                </p>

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

<script>
    (function () {
        const form = document.querySelector('[data-auth-role-form]');
        if (!form) return;

        const hint = form.querySelector('[data-admin-email-hint]');
        const radios = form.querySelectorAll('input[name="account_type"]');
        const options = form.querySelectorAll('[data-role-option]');

        const syncState = () => {
            let selected = 'citizen';
            radios.forEach((radio, idx) => {
                if (radio.checked) {
                    selected = radio.value;
                    options[idx]?.classList.add('border-[#07655d]', 'bg-[#e6f4ef]', 'text-[#07655d]');
                    options[idx]?.classList.remove('border-slate-300', 'bg-white', 'text-slate-700');
                } else {
                    options[idx]?.classList.remove('border-[#07655d]', 'bg-[#e6f4ef]', 'text-[#07655d]');
                    options[idx]?.classList.add('border-slate-300', 'bg-white', 'text-slate-700');
                }
            });

            if (hint) {
                if (selected === 'admin') {
                    hint.removeAttribute('hidden');
                } else {
                    hint.setAttribute('hidden', 'hidden');
                }
            }
        };

        radios.forEach((radio) => radio.addEventListener('change', syncState));
        syncState();
    })();
</script>

@endsection
