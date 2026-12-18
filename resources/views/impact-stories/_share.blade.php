{{-- Share controls. Only the public title, approved summary and canonical URL are shared. --}}
@php
    $shareUrl = route('impact-stories.show', $story->slug);
    $shareTitle = $story->localized('title');
    $shareText = $shareTitle.' — '.$shareUrl;
@endphp
<div class="flex flex-wrap items-center gap-2" data-share data-share-url="{{ $shareUrl }}" data-share-title="{{ $shareTitle }}" data-share-text="{{ $story->localized('summary') }}">
    @if (! ($compact ?? false))
        <a href="https://www.facebook.com/sharer/sharer.php?u={{ rawurlencode($shareUrl) }}" target="_blank" rel="noopener noreferrer" class="inline-flex min-h-11 items-center rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm font-bold text-[#102f3a] hover:bg-slate-50" data-share-facebook>{{ __('impact.share.facebook') }}<span class="sr-only"> {{ __('impact.share.new_window') }}</span></a>
        <a href="https://wa.me/?text={{ rawurlencode($shareText) }}" target="_blank" rel="noopener noreferrer" class="inline-flex min-h-11 items-center rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm font-bold text-[#102f3a] hover:bg-slate-50" data-share-whatsapp>{{ __('impact.share.whatsapp') }}<span class="sr-only"> {{ __('impact.share.new_window') }}</span></a>
        <a href="https://www.linkedin.com/sharing/share-offsite/?url={{ rawurlencode($shareUrl) }}" target="_blank" rel="noopener noreferrer" class="inline-flex min-h-11 items-center rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm font-bold text-[#102f3a] hover:bg-slate-50" data-share-linkedin>{{ __('impact.share.linkedin') }}<span class="sr-only"> {{ __('impact.share.new_window') }}</span></a>
    @endif
    <button type="button" class="inline-flex min-h-11 items-center rounded-xl border border-[#07655d] bg-white px-4 py-2 text-sm font-bold text-[#07655d] hover:bg-[#eff7f2]" data-share-copy>{{ __('impact.share.copy') }}</button>
    <button type="button" hidden class="inline-flex min-h-11 items-center rounded-xl bg-[#07655d] px-4 py-2 text-sm font-bold text-white hover:bg-[#054e48]" data-share-native>{{ __('impact.share.native') }}</button>
    <span class="text-sm font-semibold text-emerald-800" role="status" aria-live="polite" data-share-feedback></span>
</div>

@once
@push('scripts')
<script>
(() => {
    const copied = @json(__('impact.share.copied'));
    const failed = @json(__('impact.share.copy_failed'));
    const fallbackCopy = (text) => {
        const field = document.createElement('textarea');
        field.value = text; field.setAttribute('readonly', ''); field.style.position = 'fixed'; field.style.opacity = '0';
        document.body.appendChild(field); field.select();
        let ok = false; try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
        field.remove(); return ok;
    };
    document.querySelectorAll('[data-share]').forEach((box) => {
        const url = box.dataset.shareUrl;
        const feedback = box.querySelector('[data-share-feedback]');
        const native = box.querySelector('[data-share-native]');
        if (native && typeof navigator.share === 'function') {
            native.hidden = false;
            native.addEventListener('click', () => {
                navigator.share({ title: box.dataset.shareTitle, text: box.dataset.shareText, url }).catch(() => {});
            });
        }
        box.querySelector('[data-share-copy]')?.addEventListener('click', async () => {
            let ok = false;
            try { if (navigator.clipboard && window.isSecureContext) { await navigator.clipboard.writeText(url); ok = true; } } catch (e) { ok = false; }
            if (!ok) { ok = fallbackCopy(url); }
            if (feedback) { feedback.textContent = ok ? copied : failed + ' ' + url; }
        });
    });
})();
</script>
@endpush
@endonce
