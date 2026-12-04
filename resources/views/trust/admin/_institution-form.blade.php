{{-- Expects $options and optional $institution --}}
@use('App\Support\TrustDisplay')
@php $i = $institution ?? null; @endphp

<div class="grid gap-4 md:grid-cols-2">
    <div class="md:col-span-2">
        <label for="name" class="mb-1 block text-sm font-bold">{{ __('trust.admin.name') }} *</label>
        <input id="name" name="name" required maxlength="160" value="{{ old('name', $i?->name) }}"
               class="w-full rounded-xl border border-slate-300 px-4 py-2">
    </div>

    <div>
        <label for="category" class="mb-1 block text-sm font-bold">{{ __('trust.list.category') }} *</label>
        <select id="category" name="category" required class="w-full rounded-xl border border-slate-300 bg-white px-4 py-2">
            @foreach ($options['categories'] as $category)
                <option value="{{ $category }}" @selected(old('category', $i?->category?->value) === $category)>{{ TrustDisplay::category($category) }}</option>
            @endforeach
        </select>
    </div>

    <div>
        <label for="division" class="mb-1 block text-sm font-bold">{{ __('trust.list.division') }} *</label>
        <select id="division" name="division" required class="w-full rounded-xl border border-slate-300 bg-white px-4 py-2">
            @foreach ($options['divisions'] as $division)
                <option value="{{ $division }}" @selected(old('division', $i?->division) === $division)>{{ TrustDisplay::division($division) }}</option>
            @endforeach
        </select>
    </div>

    <div>
        <label for="district" class="mb-1 block text-sm font-bold">{{ __('trust.list.district') }} *</label>
        <select id="district" name="district" required class="w-full rounded-xl border border-slate-300 bg-white px-4 py-2">
            @foreach ($options['districts'] as $division => $districts)
                <optgroup label="{{ TrustDisplay::division($division) }}">
                    @foreach ($districts as $district)
                        <option value="{{ $district }}" @selected(old('district', $i?->district) === $district)>{{ TrustDisplay::district($district) }}</option>
                    @endforeach
                </optgroup>
            @endforeach
        </select>
    </div>

    <div class="flex items-end">
        <label class="flex items-center gap-2 text-sm font-bold">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" name="is_active" value="1" class="h-5 w-5 accent-[#07655d]"
                   @checked(old('is_active', $i?->is_active ?? true))>
            {{ __('trust.admin.active') }}
        </label>
    </div>

    <div class="md:col-span-2">
        <label for="description" class="mb-1 block text-sm font-bold">{{ __('trust.admin.description_label') }}</label>
        <textarea id="description" name="description" rows="2" maxlength="1000"
                  class="w-full rounded-xl border border-slate-300 px-4 py-2">{{ old('description', $i?->description) }}</textarea>
    </div>
</div>
