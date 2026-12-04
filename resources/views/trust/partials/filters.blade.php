{{-- Category / division / district selects. Expects $options, $filters --}}
@use('App\Support\TrustDisplay')

<div>
    <label for="category" class="mb-2 block text-sm font-bold">{{ __('trust.list.category') }}</label>
    <select id="category" name="category" class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 focus:border-[#07655d]">
        <option value="">{{ __('trust.list.any') }}</option>
        @foreach ($options['categories'] as $category)
            <option value="{{ $category }}" @selected(($filters['category'] ?? '') === $category)>
                {{ TrustDisplay::category($category) }}
            </option>
        @endforeach
    </select>
    @error('category') <p class="mt-1 text-sm text-rose-700">{{ $message }}</p> @enderror
</div>

<div>
    <label for="division" class="mb-2 block text-sm font-bold">{{ __('trust.list.division') }}</label>
    <select id="division" name="division" class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 focus:border-[#07655d]">
        <option value="">{{ __('trust.list.any') }}</option>
        @foreach ($options['divisions'] as $division)
            <option value="{{ $division }}" @selected(($filters['division'] ?? '') === $division)>
                {{ TrustDisplay::division($division) }}
            </option>
        @endforeach
    </select>
    @error('division') <p class="mt-1 text-sm text-rose-700">{{ $message }}</p> @enderror
</div>

<div>
    <label for="district" class="mb-2 block text-sm font-bold">{{ __('trust.list.district') }}</label>
    <select id="district" name="district" class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 focus:border-[#07655d]">
        <option value="">{{ __('trust.list.any') }}</option>
        @foreach ($options['districts'] as $division => $districts)
            <optgroup label="{{ TrustDisplay::division($division) }}">
                @foreach ($districts as $district)
                    <option value="{{ $district }}" @selected(($filters['district'] ?? '') === $district)>
                        {{ TrustDisplay::district($district) }}
                    </option>
                @endforeach
            </optgroup>
        @endforeach
    </select>
    @error('district') <p class="mt-1 text-sm text-rose-700">{{ $message }}</p> @enderror
</div>
