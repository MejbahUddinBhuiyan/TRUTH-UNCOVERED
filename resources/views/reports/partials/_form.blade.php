@use('App\Support\TrustDisplay')
@use('App\Rules\BribeAmount')

@php
    $isEdit = isset($report) && $report->exists;
    $selectedCategory = old('category', $report->category?->value ?? ($preselectedCategory ?? ''));
    $selectedDivision = old('division', $report->division ?? '');
    $selectedDistrict = old('district', $report->district ?? '');
    $selectedInstitutionId = (string) old('institution_id', $report->institution_id ?? '');
    $selectedIdentity = old('identity_preference', $report->identity_preference?->value ?? 'anonymous');
    $clientDraftUuid = old('client_draft_uuid', (string) \Illuminate\Support\Str::uuid());
    $amountValue = old('bribe_amount', $report->bribe_amount ?? '');
    $amountValue = is_string($amountValue) || is_int($amountValue) ? $amountValue : '';

    $initialStep = 1;
    if ($errors->has('bribe_amount')) {
        $initialStep = 1;
    } elseif ($errors->hasAny(['incident_date', 'incident_time', 'division', 'district', 'upazila_or_location', 'latitude', 'longitude', 'institution_id', 'institution_name'])) {
        $initialStep = 2;
    } elseif ($errors->has('identity_preference')) {
        $initialStep = 3;
    }
    $selectedLat = old('latitude', isset($report) && $report->latitude !== null ? number_format((float) $report->latitude, 6, '.', '') : '');
    $selectedLng = old('longitude', isset($report) && $report->longitude !== null ? number_format((float) $report->longitude, 6, '.', '') : '');
@endphp

@if ($errors->any())
    <div class="mb-6 rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-900" role="alert">
        <p class="font-bold">{{ __('validation.whoops') !== 'validation.whoops' ? __('validation.whoops') : 'Please review the highlighted fields:' }}</p>
        <ul class="mt-2 list-disc space-y-1 pl-5">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div
    id="report-wizard"
    data-initial-step="{{ $initialStep }}"
    class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8"
>
    {{-- 3-step guided indicator --}}
    <div class="mb-7 flex flex-wrap items-center gap-3 border-b border-slate-200 pb-5">
        @foreach ([1 => 'step_1', 2 => 'step_2', 3 => 'step_3'] as $stepNum => $stepKey)
            <button
                type="button"
                data-wizard-tab="{{ $stepNum }}"
                class="wizard-tab inline-flex items-center gap-2 rounded-full border px-4 py-2 text-xs font-bold transition
                       {{ $initialStep === $stepNum
                           ? 'border-[#07655d] bg-[#07655d] text-white'
                           : 'border-slate-200 bg-slate-50 text-slate-600 hover:border-[#07655d] hover:text-[#07655d]' }}"
            >
                {{ __('report_making.wizard.'.$stepKey) }}
            </button>
        @endforeach
        <span class="ml-auto text-xs text-slate-500">
            {{ __('report_making.wizard.step_hint') }}
        </span>
    </div>

    <form
        method="POST"
        action="{{ $isEdit ? route('reports.update', $report) : route('reports.store') }}"
        class="space-y-6"
        novalidate
    >
        @csrf
        @if ($isEdit)
            @method('PATCH')
        @else
            <input type="hidden" name="client_draft_uuid" value="{{ $clientDraftUuid }}">
        @endif

        {{-- STEP 1: Incident details --}}
        <div data-wizard-panel="1" class="{{ $initialStep === 1 ? '' : 'hidden' }} space-y-6">
            <div>
                <label for="category" class="mb-2 block text-sm font-bold text-[#102f3a]">
                    {{ __('report_making.fields.category') }} <span class="text-rose-600">*</span>
                </label>
                <select
                    id="category"
                    name="category"
                    class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm outline-none focus:border-[#07655d]"
                >
                    <option value="">{{ __('report_making.fields.category_placeholder') }}</option>
                    @foreach ($categories as $category)
                        <option
                            value="{{ $category->value }}"
                            @selected($selectedCategory === $category->value)
                        >
                            {{ $category->label() }}
                        </option>
                    @endforeach
                </select>
                @error('category')
                    <p class="mt-2 text-xs font-semibold text-rose-700" role="alert">{{ $message }}</p>
                @enderror
            </div>

            <div data-bribe-amount-field>
                <label for="bribe_amount" class="mb-2 block text-sm font-bold text-[#102f3a]">
                    {{ __('report_making.fields.bribe_amount') }}
                </label>
                <input
                    id="bribe_amount" type="text" name="bribe_amount" inputmode="decimal" maxlength="13"
                    value="{{ $amountValue }}"
                    placeholder="{{ __('report_making.fields.bribe_amount_placeholder') }}"
                    aria-describedby="bribe_amount_help bribe_amount_offline @error('bribe_amount') bribe_amount_error @enderror"
                    @error('bribe_amount') aria-invalid="true" @enderror
                    class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm outline-none focus:border-[#07655d]"
                >
                <p id="bribe_amount_help" class="mt-2 text-xs leading-6 text-slate-600">{{ __('report_making.fields.bribe_amount_help') }}</p>
                <p id="bribe_amount_offline" class="mt-1 text-xs leading-6 text-amber-800">{{ __('report_making.fields.bribe_amount_offline') }}</p>
                @error('bribe_amount')
                    <p id="bribe_amount_error" class="mt-2 text-xs font-semibold text-rose-700" role="alert">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="title" class="mb-2 block text-sm font-bold text-[#102f3a]">
                    {{ __('report_making.fields.title') }} <span class="text-rose-600">*</span>
                </label>
                <input
                    id="title"
                    type="text"
                    name="title"
                    maxlength="200"
                    value="{{ old('title', $report->title ?? '') }}"
                    placeholder="{{ __('report_making.fields.title_placeholder') }}"
                    class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm outline-none focus:border-[#07655d]"
                >
                @error('title')
                    <p class="mt-2 text-xs font-semibold text-rose-700" role="alert">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="description" class="mb-2 block text-sm font-bold text-[#102f3a]">
                    {{ __('report_making.fields.description') }} <span class="text-rose-600">*</span>
                </label>
                <textarea
                    id="description"
                    name="description"
                    rows="6"
                    maxlength="10000"
                    placeholder="{{ __('report_making.fields.description_placeholder') }}"
                    class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm leading-6 outline-none focus:border-[#07655d]"
                >{{ old('description', $report->description ?? '') }}</textarea>
                <p class="mt-1.5 text-xs text-slate-500">{{ __('report_making.fields.description_help') }}</p>
                @error('description')
                    <p class="mt-2 text-xs font-semibold text-rose-700" role="alert">{{ $message }}</p>
                @enderror
            </div>
        </div>

        {{-- STEP 2: Where & when --}}
        <div data-wizard-panel="2" class="{{ $initialStep === 2 ? '' : 'hidden' }} space-y-6">
            <div class="grid gap-5 sm:grid-cols-2">
                <div>
                    <label for="incident_date" class="mb-2 block text-sm font-bold text-[#102f3a]">
                        {{ __('report_making.fields.incident_date') }} <span class="text-rose-600">*</span>
                    </label>
                    <input
                        id="incident_date"
                        type="date"
                        name="incident_date"
                        max="{{ now()->format('Y-m-d') }}"
                        value="{{ old('incident_date', isset($report) && $report->incident_date ? $report->incident_date->format('Y-m-d') : '') }}"
                        class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm outline-none focus:border-[#07655d]"
                    >
                    @error('incident_date')
                        <p class="mt-2 text-xs font-semibold text-rose-700" role="alert">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="incident_time" class="mb-2 block text-sm font-bold text-[#102f3a]">
                        {{ __('report_making.fields.incident_time') }}
                    </label>
                    <input
                        id="incident_time"
                        type="time"
                        name="incident_time"
                        value="{{ old('incident_time', $report->incident_time ?? '') }}"
                        class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm outline-none focus:border-[#07655d]"
                    >
                    @error('incident_time')
                        <p class="mt-2 text-xs font-semibold text-rose-700" role="alert">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div class="grid gap-5 sm:grid-cols-2">
                <div>
                    <label for="division" class="mb-2 block text-sm font-bold text-[#102f3a]">
                        {{ __('report_making.fields.division') }} <span class="text-rose-600">*</span>
                    </label>
                    <select
                        id="division"
                        name="division"
                        class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm outline-none focus:border-[#07655d]"
                    >
                        <option value="">{{ __('report_making.fields.division_placeholder') }}</option>
                        @foreach ($divisions as $division)
                            <option value="{{ $division }}" @selected($selectedDivision === $division)>
                                {{ TrustDisplay::division($division) }}
                            </option>
                        @endforeach
                    </select>
                    @error('division')
                        <p class="mt-2 text-xs font-semibold text-rose-700" role="alert">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="district" class="mb-2 block text-sm font-bold text-[#102f3a]">
                        {{ __('report_making.fields.district') }} <span class="text-rose-600">*</span>
                    </label>
                    <select
                        id="district"
                        name="district"
                        data-selected-district="{{ $selectedDistrict }}"
                        class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm outline-none focus:border-[#07655d]"
                    >
                        <option value="">{{ __('report_making.fields.district_placeholder') }}</option>
                        @if ($selectedDivision !== '' && isset($divisionMapJson[$selectedDivision]))
                            @foreach ($divisionMapJson[$selectedDivision]['districts'] as $distOption)
                                <option
                                    value="{{ $distOption['value'] }}"
                                    @selected($selectedDistrict === $distOption['value'])
                                >
                                    {{ $distOption['label'] }}
                                </option>
                            @endforeach
                        @endif
                    </select>
                    @error('district')
                        <p class="mt-2 text-xs font-semibold text-rose-700" role="alert">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div>
                <label for="upazila_or_location" class="mb-2 block text-sm font-bold text-[#102f3a]">
                    {{ __('report_making.fields.upazila_or_location') }}
                </label>
                <input
                    id="upazila_or_location"
                    type="text"
                    name="upazila_or_location"
                    maxlength="255"
                    value="{{ old('upazila_or_location', $report->upazila_or_location ?? '') }}"
                    placeholder="{{ __('report_making.fields.upazila_placeholder') }}"
                    class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm outline-none focus:border-[#07655d]"
                >
                @error('upazila_or_location')
                    <p class="mt-2 text-xs font-semibold text-rose-700" role="alert">{{ $message }}</p>
                @enderror
            </div>

            {{-- Optional Interactive Map Picker --}}
            <div data-report-map-picker class="rounded-2xl border border-[#dcece0] bg-[#f7fbf8] p-4 sm:p-5">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h3 class="text-sm font-bold text-[#102f3a]">{{ __('report_making.fields.map_picker') }}</h3>
                        <p class="mt-1 text-xs leading-5 text-slate-600">{{ __('report_making.fields.map_picker_help') }}</p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <button type="button" data-map-picker-center class="rounded-xl border border-slate-300 bg-white px-3 py-1.5 text-xs font-bold text-[#102f3a] hover:border-[#07655d] hover:text-[#07655d]">
                            {{ __('report_making.fields.map_center_region') }}
                        </button>
                        <button type="button" data-map-picker-locate class="rounded-xl border border-[#07655d] bg-white px-3 py-1.5 text-xs font-bold text-[#07655d] hover:bg-[#e6f4ef]">
                            {{ __('report_making.fields.map_use_location') }}
                        </button>
                        <button type="button" data-map-picker-clear class="rounded-xl border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-600 hover:bg-slate-100">
                            {{ __('report_making.fields.map_clear') }}
                        </button>
                    </div>
                </div>

                <div
                    data-map-picker-canvas
                    aria-label="{{ __('report_making.fields.map_picker') }}"
                    class="z-10 mt-3 h-64 w-full overflow-hidden rounded-xl border border-slate-300 bg-white sm:h-72"
                ></div>

                <p data-map-picker-status role="status" aria-live="polite" class="mt-3 text-xs font-bold text-[#07655d]">
                    @if ($selectedLat !== '' && $selectedLng !== '')
                        {{ __('report_making.fields.map_selected', ['lat' => $selectedLat, 'lng' => $selectedLng]) }}
                    @else
                        {{ __('report_making.fields.map_none') }}
                    @endif
                </p>

                <div class="mt-3 grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="latitude" class="mb-1 block text-xs font-bold text-slate-700">{{ __('report_making.fields.latitude') }}</label>
                        <input
                            id="latitude"
                            name="latitude"
                            type="number"
                            step="0.000001"
                            min="-90"
                            max="90"
                            value="{{ $selectedLat }}"
                            placeholder="23.810300"
                            class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-mono outline-none focus:border-[#07655d]"
                        >
                        @error('latitude')
                            <p class="mt-1 text-xs font-semibold text-rose-700" role="alert">{{ $message }}</p>
                        @enderror
                    </div>
                    <div>
                        <label for="longitude" class="mb-1 block text-xs font-bold text-slate-700">{{ __('report_making.fields.longitude') }}</label>
                        <input
                            id="longitude"
                            name="longitude"
                            type="number"
                            step="0.000001"
                            min="-180"
                            max="180"
                            value="{{ $selectedLng }}"
                            placeholder="90.412500"
                            class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-mono outline-none focus:border-[#07655d]"
                        >
                        @error('longitude')
                            <p class="mt-1 text-xs font-semibold text-rose-700" role="alert">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <p class="mt-2.5 text-[11px] leading-5 text-slate-500">{{ __('report_making.fields.map_privacy_note') }}</p>
            </div>

            <div class="grid gap-5 sm:grid-cols-2">
                <div>
                    <label for="institution_id" class="mb-2 block text-sm font-bold text-[#102f3a]">
                        {{ __('report_making.fields.institution_id') }}
                    </label>
                    <select
                        id="institution_id"
                        name="institution_id"
                        class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm outline-none focus:border-[#07655d]"
                    >
                        <option value="">{{ __('report_making.fields.institution_placeholder') }}</option>
                        @foreach ($institutions as $institution)
                            <option
                                value="{{ $institution->id }}"
                                @selected($selectedInstitutionId === (string) $institution->id)
                            >
                                {{ $institution->name }} ({{ TrustDisplay::division($institution->division) }})
                            </option>
                        @endforeach
                    </select>
                    @error('institution_id')
                        <p class="mt-2 text-xs font-semibold text-rose-700" role="alert">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="institution_name" class="mb-2 block text-sm font-bold text-[#102f3a]">
                        {{ __('report_making.fields.institution_name') }}
                    </label>
                    <input
                        id="institution_name"
                        type="text"
                        name="institution_name"
                        maxlength="160"
                        value="{{ old('institution_name', $report->institution_name ?? '') }}"
                        placeholder="{{ __('report_making.fields.institution_name_placeholder') }}"
                        class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm outline-none focus:border-[#07655d]"
                    >
                    @error('institution_name')
                        <p class="mt-2 text-xs font-semibold text-rose-700" role="alert">{{ $message }}</p>
                    @enderror
                </div>
            </div>
        </div>

        {{-- STEP 3: Privacy & review --}}
        <div data-wizard-panel="3" class="{{ $initialStep === 3 ? '' : 'hidden' }} space-y-6">
            <div>
                <p class="mb-3 text-sm font-bold text-[#102f3a]">
                    {{ __('report_making.fields.identity_preference') }} <span class="text-rose-600">*</span>
                </p>

                <div class="space-y-3">
                    @foreach ($identityModes as $mode)
                        @php
                            // Verified Citizen attribution needs a current badge (Member-3).
                            $modeLocked = $mode === \App\Enums\IdentityDisplayMode::VerifiedCitizen
                                && ! (auth()->user()?->isVerifiedCitizen() ?? false);
                        @endphp
                        <label class="flex items-start gap-3 rounded-2xl border border-slate-200 bg-[#f9fcfa] p-4 transition {{ $modeLocked ? 'cursor-not-allowed opacity-60' : 'cursor-pointer hover:border-[#07655d]' }}">
                            <input
                                type="radio"
                                name="identity_preference"
                                value="{{ $mode->value }}"
                                data-identity-option
                                @checked($selectedIdentity === $mode->value)
                                @disabled($modeLocked && $selectedIdentity !== $mode->value)
                                class="mt-1 h-4 w-4 accent-[#07655d]"
                            >
                            <span>
                                <span class="block text-sm font-bold text-[#102f3a]">{{ $mode->label() }}</span>
                                <span class="mt-1 block text-xs leading-5 text-slate-600">{{ $mode->description() }}</span>
                                @if ($modeLocked)
                                    <span class="mt-2 block text-xs font-semibold text-[#07655d]">
                                        {{ __('verification.identity.requires_badge') }}
                                        <a href="{{ route('citizen.verification.index') }}" class="underline">{{ __('verification.identity.requires_badge_link') }}</a>
                                    </span>
                                @endif
                            </span>
                        </label>
                    @endforeach
                </div>
                @error('identity_preference')
                    <p class="mt-2 text-xs font-semibold text-rose-700" role="alert">{{ $message }}</p>
                @enderror
            </div>

            {{-- Public identity preview (Member-3) --}}
            @include('citizen.verification.partials._identity-preview', ['selectedIdentity' => $selectedIdentity])

            <div class="rounded-2xl border border-slate-200 bg-slate-50 p-5">
                <h3 class="text-sm font-extrabold text-[#102f3a]">
                    {{ __('report_making.details.metadata_heading') }}
                </h3>
                <dl class="mt-3 grid gap-3 text-xs sm:grid-cols-2">
                    <div>
                        <dt class="text-slate-500">{{ __('report_making.fields.category') }}</dt>
                        <dd id="preview-category" class="mt-0.5 font-bold text-[#102f3a]">—</dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">{{ __('report_making.fields.title') }}</dt>
                        <dd id="preview-title" class="mt-0.5 font-bold text-[#102f3a]">—</dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">{{ __('report_making.fields.division') }} / {{ __('report_making.fields.district') }}</dt>
                        <dd id="preview-location" class="mt-0.5 font-bold text-[#102f3a]">—</dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">{{ __('report_making.fields.incident_date') }}</dt>
                        <dd id="preview-date" class="mt-0.5 font-bold text-[#102f3a]">—</dd>
                    </div>
                </dl>
            </div>
        </div>

        {{-- Wizard navigation + Save Draft / Submit actions --}}
        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 pt-6">
            <div class="flex items-center gap-2">
                <button
                    type="button"
                    id="wizard-prev"
                    class="{{ $initialStep === 1 ? 'hidden ' : '' }}rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-bold text-slate-700 hover:bg-slate-50"
                >
                    &larr; {{ __('report_making.wizard.back') }}
                </button>
                <button
                    type="button"
                    id="wizard-next"
                    class="{{ $initialStep === 3 ? 'hidden ' : '' }}rounded-xl border border-[#07655d] bg-[#eff7f2] px-4 py-2.5 text-sm font-bold text-[#07655d] hover:bg-[#e1efe8]"
                >
                    {{ __('report_making.wizard.next') }} &rarr;
                </button>
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <button
                    type="submit"
                    name="action"
                    value="draft"
                    class="rounded-xl border border-slate-300 bg-white px-5 py-3 text-sm font-bold text-[#102f3a] transition hover:border-[#07655d] hover:bg-slate-50"
                >
                    {{ $isEdit ? __('report_making.actions.update_draft') : __('report_making.actions.save_draft') }}
                </button>

                <button
                    type="submit"
                    name="action"
                    value="submit"
                    class="rounded-xl bg-[#07655d] px-6 py-3 text-sm font-bold text-white shadow-sm transition hover:bg-[#054f49]"
                >
                    {{ __('report_making.actions.submit_report') }}
                </button>
            </div>
        </div>
    </form>
</div>

@php
    $mapPickerPayload = [
        ...($mapPickerConfig ?? []),
        'divisions' => $divisionMapJson,
        'messages' => [
            'selected' => __('report_making.fields.map_selected'),
            'none' => __('report_making.fields.map_none'),
            'geolocate_error' => __('report_making.fields.map_geolocate_error'),
            'geolocate_unsupported' => __('report_making.fields.map_geolocate_unsupported'),
        ],
    ];
@endphp
<script type="application/json" id="report-map-picker-config">@json($mapPickerPayload)</script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const amountCategories = @json(BribeAmount::CATEGORIES);
    const categorySelect = document.getElementById('category');
    const amountField = document.querySelector('[data-bribe-amount-field]');
    const amountInput = document.getElementById('bribe_amount');
    function updateAmountField() {
        const relevant = amountCategories.includes(categorySelect.value);
        amountField.hidden = !relevant;
        if (!relevant) {
            amountInput.value = '';
            amountInput.setCustomValidity('');
            amountInput.removeAttribute('aria-invalid');
        }
    }
    categorySelect.addEventListener('change', updateAmountField);
    updateAmountField();

    const divisionMap = @json($divisionMapJson);
    const districtPlaceholder = @json(__('report_making.fields.district_placeholder'));
    const divisionSelect = document.getElementById('division');
    const districtSelect = document.getElementById('district');

    function populateDistricts(division, selectedValue) {
        if (!districtSelect) return;
        districtSelect.innerHTML = '';

        const placeholderOpt = document.createElement('option');
        placeholderOpt.value = '';
        placeholderOpt.textContent = districtPlaceholder;
        districtSelect.appendChild(placeholderOpt);

        const entry = divisionMap[division];
        if (!entry || !Array.isArray(entry.districts)) return;

        entry.districts.forEach((item) => {
            const opt = document.createElement('option');
            opt.value = item.value;
            opt.textContent = item.label;
            if (selectedValue && selectedValue === item.value) {
                opt.selected = true;
            }
            districtSelect.appendChild(opt);
        });
    }

    if (divisionSelect && districtSelect) {
        const initialDistrict = districtSelect.dataset.selectedDistrict || '';
        if (divisionSelect.value) {
            populateDistricts(divisionSelect.value, initialDistrict);
        }

        divisionSelect.addEventListener('change', () => {
            populateDistricts(divisionSelect.value, '');
            updatePreview();
        });
        districtSelect.addEventListener('change', updatePreview);
    }

    const wizard = document.getElementById('report-wizard');
    if (!wizard) return;

    let currentStep = Number(wizard.dataset.initialStep || 1);
    const tabs = wizard.querySelectorAll('[data-wizard-tab]');
    const panels = wizard.querySelectorAll('[data-wizard-panel]');
    const prevBtn = document.getElementById('wizard-prev');
    const nextBtn = document.getElementById('wizard-next');
    amountInput.addEventListener('invalid', () => showStep(1));

    function updatePreview() {
        const cat = document.getElementById('category');
        const title = document.getElementById('title');
        const date = document.getElementById('incident_date');

        const previewCat = document.getElementById('preview-category');
        const previewTitle = document.getElementById('preview-title');
        const previewLoc = document.getElementById('preview-location');
        const previewDate = document.getElementById('preview-date');

        if (previewCat && cat) {
            previewCat.textContent = cat.value ? cat.options[cat.selectedIndex].text : '—';
        }
        if (previewTitle && title) {
            previewTitle.textContent = title.value.trim() || '—';
        }
        if (previewLoc && divisionSelect && districtSelect) {
            const divText = divisionSelect.value ? divisionSelect.options[divisionSelect.selectedIndex].text : '';
            const distText = districtSelect.value ? districtSelect.options[districtSelect.selectedIndex].text : '';
            const latEl = document.getElementById('latitude');
            const lngEl = document.getElementById('longitude');
            const coordText = (latEl?.value && lngEl?.value) ? ` (${latEl.value}, ${lngEl.value})` : '';
            previewLoc.textContent = ([distText, divText].filter(Boolean).join(', ') || '—') + coordText;
        }
        if (previewDate && date) {
            previewDate.textContent = date.value || '—';
        }
    }

    function showStep(step) {
        currentStep = Math.min(3, Math.max(1, step));

        panels.forEach((panel) => {
            panel.classList.toggle('hidden', Number(panel.dataset.wizardPanel) !== currentStep);
        });

        tabs.forEach((tab) => {
            const active = Number(tab.dataset.wizardTab) === currentStep;
            tab.classList.toggle('bg-[#07655d]', active);
            tab.classList.toggle('text-white', active);
            tab.classList.toggle('border-[#07655d]', active);
            tab.classList.toggle('bg-slate-50', !active);
            tab.classList.toggle('text-slate-600', !active);
            tab.classList.toggle('border-slate-200', !active);
        });

        if (prevBtn) prevBtn.classList.toggle('hidden', currentStep === 1);
        if (nextBtn) nextBtn.classList.toggle('hidden', currentStep === 3);

        if (currentStep === 3) {
            updatePreview();
        }
    }

    tabs.forEach((tab) => {
        tab.addEventListener('click', () => showStep(Number(tab.dataset.wizardTab)));
    });
    if (prevBtn) prevBtn.addEventListener('click', () => showStep(currentStep - 1));
    if (nextBtn) nextBtn.addEventListener('click', () => showStep(currentStep + 1));

    ['category', 'title', 'incident_date', 'latitude', 'longitude'].forEach((id) => {
        const el = document.getElementById(id);
        if (el) el.addEventListener('input', updatePreview);
    });

    showStep(currentStep);
});
</script>
