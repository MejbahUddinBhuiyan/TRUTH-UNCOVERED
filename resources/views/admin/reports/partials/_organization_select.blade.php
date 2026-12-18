<div>
    <label for="{{ $id }}" class="mb-2 block text-sm font-semibold">{{ __('multi_admin.assignments.organization') }}</label>
    <select id="{{ $id }}" name="organization" required class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm focus:border-[#07655d] focus:outline-none focus:ring-2 focus:ring-[#07655d]/30">
        <option value="">{{ __('multi_admin.assignments.choose_organization') }}</option>
        @foreach ($workflow['organizations'] as $organization)
            @continue($organization->uuid === $exclude)
            <option value="{{ $organization->uuid }}" @selected(old('organization') === $organization->uuid)>{{ $organization->displayName() }}@if ($organization->district) — {{ $organization->district }}@endif</option>
        @endforeach
    </select>
    @error('organization')<p class="mt-2 text-sm text-red-700">{{ $message }}</p>@enderror
    @if ($workflow['organizations']->isEmpty())
        <p class="mt-2 text-sm text-amber-800">{{ __('multi_admin.assignments.no_organizations') }} <a href="{{ route('admin.organizations.create') }}" class="font-bold underline">{{ __('multi_admin.organizations.add') }}</a></p>
    @endif
</div>
