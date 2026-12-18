<input type="hidden" name="structured_decision" value="1">
<div class="grid gap-4 md:grid-cols-2">
    <div>
        <label for="rejection_category" class="mb-2 block text-sm font-semibold">{{ __('multi_admin.decisions.rejection_category') }}</label>
        <select id="rejection_category" name="rejection_category" aria-describedby="rejection-category-help"
                class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm focus:border-[#07655d] focus:outline-none">
            <option value="">{{ __('multi_admin.decisions.no_category') }}</option>
            @foreach (\App\Models\ReportReviewDecision::REJECTION_CATEGORIES as $category)
                <option value="{{ $category }}" @selected(old('rejection_category') === $category)>{{ __('multi_admin.rejection_categories.'.$category) }}</option>
            @endforeach
        </select>
        <p id="rejection-category-help" class="mt-2 text-xs text-slate-500">{{ __('multi_admin.decisions.rejection_category_help') }}</p>
        @error('rejection_category')<p class="mt-2 text-sm text-red-700">{{ $message }}</p>@enderror
    </div>
    <div>
        <label for="internal_note" class="mb-2 block text-sm font-semibold">{{ __('multi_admin.common.internal_note_optional') }}</label>
        <textarea id="internal_note" name="internal_note" rows="3" maxlength="2000" aria-describedby="internal-note-help"
                  class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm focus:border-[#07655d] focus:outline-none">{{ is_string(old('internal_note')) ? old('internal_note') : '' }}</textarea>
        <p id="internal-note-help" class="mt-2 text-xs text-slate-500">{{ __('multi_admin.decisions.internal_note_help') }}</p>
        @error('internal_note')<p class="mt-2 text-sm text-red-700">{{ $message }}</p>@enderror
    </div>
</div>
<p class="rounded-xl bg-slate-50 p-3 text-xs leading-5 text-slate-600">{{ __('multi_admin.decisions.citizen_facing_help') }}</p>
<label class="flex min-h-11 items-start gap-3 text-sm font-semibold">
    <input type="checkbox" required class="mt-1 h-5 w-5" data-confirm-decision>
    <span>{{ __('multi_admin.decisions.confirm') }}</span>
</label>
