@extends('layouts.admin')

@section('title', __($organization->exists ? 'multi_admin.organizations.edit_title' : 'multi_admin.organizations.create_title').' — Truth Uncovered')

@section('content')
@php
    $input = 'w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm focus:border-[#07655d] focus:outline-none focus:ring-2 focus:ring-[#07655d]/30';
    $value = static fn (string $field) => old($field, $organization->{$field});
@endphp
<div class="max-w-4xl space-y-6">
    <a href="{{ route('admin.organizations.index') }}" class="inline-block text-sm font-bold text-[#07655d] hover:underline">&larr; {{ __('multi_admin.organizations.back') }}</a>
    <h1 class="text-3xl font-extrabold">{{ __($organization->exists ? 'multi_admin.organizations.edit_title' : 'multi_admin.organizations.create_title') }}</h1>

    @if ($errors->any())
        <div role="alert" class="rounded-xl border border-red-200 bg-red-50 px-5 py-4 text-sm text-red-800"><ul class="list-disc pl-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    <form method="POST" action="{{ $organization->exists ? route('admin.organizations.update', $organization) : route('admin.organizations.store') }}" class="space-y-5 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        @csrf
        @if ($organization->exists)
            @method('PUT')
            <input type="hidden" name="version" value="{{ $organization->version }}">
        @endif
        <div class="grid gap-5 md:grid-cols-2">
            <div>
                <label for="name" class="mb-2 block text-sm font-semibold">{{ __('multi_admin.organizations.name') }}</label>
                <input id="name" name="name" required minlength="3" maxlength="160" value="{{ $value('name') }}" class="{{ $input }}">
                @error('name')<p class="mt-2 text-sm text-red-700">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="name_bn" class="mb-2 block text-sm font-semibold">{{ __('multi_admin.organizations.name_bn') }}</label>
                <input id="name_bn" name="name_bn" lang="bn" maxlength="160" value="{{ $value('name_bn') }}" class="{{ $input }}">
            </div>
            <div>
                <label for="type" class="mb-2 block text-sm font-semibold">{{ __('multi_admin.organizations.type') }}</label>
                <select id="type" name="type" required class="{{ $input }}">
                    @foreach (\App\Models\Organization::TYPES as $type)
                        <option value="{{ $type }}" @selected($value('type') === $type)>{{ __('multi_admin.organizations.types.'.$type) }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="division" class="mb-2 block text-sm font-semibold">{{ __('multi_admin.organizations.division') }}</label>
                <select id="division" name="division" class="{{ $input }}">
                    <option value="">{{ __('multi_admin.organizations.any_division') }}</option>
                    @foreach ($divisions as $division)
                        <option value="{{ $division }}" @selected($value('division') === $division)>{{ $division }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="district" class="mb-2 block text-sm font-semibold">{{ __('multi_admin.organizations.district') }}</label>
                <input id="district" name="district" maxlength="100" value="{{ $value('district') }}" class="{{ $input }}">
            </div>
            <div class="md:col-span-2">
                <label for="description" class="mb-2 block text-sm font-semibold">{{ __('multi_admin.organizations.description') }}</label>
                <textarea id="description" name="description" rows="3" maxlength="1000" class="{{ $input }}">{{ $value('description') }}</textarea>
            </div>
        </div>
        <fieldset class="rounded-xl border border-amber-200 bg-amber-50 p-4">
            <legend class="px-2 text-sm font-bold text-amber-950">{{ __('multi_admin.organizations.private_contact') }}</legend>
            <p class="text-xs leading-5 text-amber-950">{{ __('multi_admin.organizations.private_contact_help') }}</p>
            <div class="mt-3 grid gap-4 md:grid-cols-2">
                <div>
                    <label for="contact_email" class="mb-2 block text-sm font-semibold">{{ __('multi_admin.organizations.contact_email') }}</label>
                    <input id="contact_email" name="contact_email" type="email" maxlength="190" value="{{ $value('contact_email') }}" class="{{ $input }}">
                    @error('contact_email')<p class="mt-2 text-sm text-red-700">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="contact_phone" class="mb-2 block text-sm font-semibold">{{ __('multi_admin.organizations.contact_phone') }}</label>
                    <input id="contact_phone" name="contact_phone" maxlength="40" value="{{ $value('contact_phone') }}" class="{{ $input }}">
                    @error('contact_phone')<p class="mt-2 text-sm text-red-700">{{ $message }}</p>@enderror
                </div>
            </div>
        </fieldset>
        <label class="flex min-h-11 items-center gap-3 text-sm font-semibold">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" name="is_active" value="1" class="h-5 w-5" @checked((bool) $value('is_active'))>
            {{ __('multi_admin.organizations.is_active') }}
        </label>
        <div class="flex flex-wrap gap-3">
            <button type="submit" class="inline-flex min-h-11 items-center rounded-xl bg-[#07655d] px-6 py-3 text-sm font-bold text-white hover:bg-[#054e48]">{{ __('multi_admin.common.save') }}</button>
            <a href="{{ route('admin.organizations.index') }}" class="inline-flex min-h-11 items-center rounded-xl border border-slate-300 px-6 py-3 text-sm font-bold hover:bg-slate-50">{{ __('multi_admin.common.cancel') }}</a>
        </div>
    </form>
</div>
@endsection
