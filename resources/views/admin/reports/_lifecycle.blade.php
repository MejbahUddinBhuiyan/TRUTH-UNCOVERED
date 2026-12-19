@php($lifecycleErrors = $errors->getBag('lifecycle'))

<section id="case-lifecycle" class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
    <h2 class="text-xl font-extrabold">{{ __('admin.lifecycle.heading') }}</h2>
    <p class="mt-2 text-sm leading-6 text-slate-600">{{ __('admin.lifecycle.description') }}</p>
    <p class="mt-3 text-sm font-semibold">{{ __('admin.review.current_status') }}: {{ $report->status->label() }}</p>
    <p class="mt-3 rounded-xl bg-slate-50 p-4 text-sm leading-6 text-slate-600">{{ __('admin.lifecycle.privacy_notice') }}</p>

    @if ($lifecycleErrors->any())
        <div role="alert" class="mt-5 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">
            <ul class="list-disc space-y-1 pl-5">
                @foreach ($lifecycleErrors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if (count($lifecycleOptions) > 0)
        <form data-admin-action method="POST" action="{{ route('admin.reports.lifecycle', $report) }}" class="mt-6 space-y-5">
            @csrf
            <input type="hidden" name="lifecycle_revision" value="{{ $reviewRevision }}">
            <div>
                <label for="lifecycle-status" class="mb-2 block text-sm font-semibold">{{ __('admin.lifecycle.decision') }}</label>
                <select id="lifecycle-status" name="lifecycle_status" required
                        aria-invalid="{{ $lifecycleErrors->has('lifecycle_status') ? 'true' : 'false' }}"
                        @if ($lifecycleErrors->has('lifecycle_status')) aria-describedby="lifecycle-status-error" @endif
                        class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm focus:border-[#07655d] focus:outline-none">
                    <option value="">{{ __('admin.lifecycle.placeholder') }}</option>
                    @foreach ($lifecycleOptions as $option)
                        <option value="{{ $option->value }}" @selected(old('lifecycle_status') === $option->value)>{{ __('admin.lifecycle.actions.'.$option->value) }}</option>
                    @endforeach
                </select>
                @error('lifecycle_status', 'lifecycle')
                    <p id="lifecycle-status-error" class="mt-2 text-sm text-red-700">{{ $message }}</p>
                @enderror
            </div>
            <div>
                <label for="lifecycle-note" class="mb-2 block text-sm font-semibold">{{ __('admin.lifecycle.note') }}</label>
                <textarea id="lifecycle-note" name="lifecycle_note" rows="4" required minlength="10" maxlength="2000"
                          aria-invalid="{{ $lifecycleErrors->has('lifecycle_note') ? 'true' : 'false' }}"
                          aria-describedby="lifecycle-note-help{{ $lifecycleErrors->has('lifecycle_note') ? ' lifecycle-note-error' : '' }}"
                          class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm focus:border-[#07655d] focus:outline-none">{{ is_string(old('lifecycle_note')) ? old('lifecycle_note') : '' }}</textarea>
                <p id="lifecycle-note-help" class="mt-2 text-xs text-slate-500">{{ __('admin.lifecycle.note_help') }}</p>
                @error('lifecycle_note', 'lifecycle')
                    <p id="lifecycle-note-error" class="mt-2 text-sm text-red-700">{{ $message }}</p>
                @enderror
                @error('lifecycle_revision', 'lifecycle')
                    <p class="mt-2 text-sm text-red-700">{{ $message }}</p>
                @enderror
            </div>
            <button type="submit" class="rounded-xl bg-[#07655d] px-6 py-3 text-sm font-bold text-white hover:bg-[#054e48]">{{ __('admin.lifecycle.submit') }}</button>
        </form>
    @else
        <p class="mt-5 rounded-xl bg-slate-50 px-5 py-4 text-sm text-slate-600">{{ __('admin.lifecycle.no_actions') }}</p>
    @endif
</section>
