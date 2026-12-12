{{--
    Public identity preview on the report form (Member-3).
    Shows what a future APPROVED public summary may display. The anonymous
    text is the safe default. JavaScript only switches between two fixed,
    server-rendered texts; no personal data is placed in the page.
--}}
<div class="rounded-2xl border border-[#dce7e4] bg-[#f5f9f6] p-5" data-identity-preview>
    <p class="text-xs font-bold uppercase tracking-wider text-[#526873]">{{ __('verification.identity.preview_heading') }}</p>
    <div class="mt-3 rounded-xl border border-[#dce7e4] bg-white p-4">
        <p class="text-sm font-bold text-[#102f3a]">{{ __('verification.identity.preview_title') }}</p>
        <p class="mt-2 flex items-center gap-2 text-sm text-[#526873]">
            <span class="font-semibold">{{ __('verification.public.reporter') }}:</span>
            <span data-preview-anonymous @class(['hidden' => $selectedIdentity === 'verified_citizen'])>{{ __('verification.public.anonymous_citizen') }}</span>
            <span data-preview-verified @class(['hidden' => $selectedIdentity !== 'verified_citizen'])><x-verified-citizen-badge :show="true" /></span>
        </p>
    </div>
    <p class="mt-3 flex gap-2 text-xs leading-5 text-[#526873]">
        <svg viewBox="0 0 24 24" class="mt-0.5 h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>
        <span>{{ __('verification.identity.private_ownership') }}</span>
    </p>
    <p class="mt-2 text-xs leading-5 text-[#526873]">{{ __('verification.identity.self_identifying_warning') }}</p>
</div>
<script>
    (() => {
        const preview = document.querySelector('[data-identity-preview]');
        if (!preview) return;
        const anonymous = preview.querySelector('[data-preview-anonymous]');
        const verified = preview.querySelector('[data-preview-verified]');
        document.querySelectorAll('[data-identity-option]').forEach((input) => {
            input.addEventListener('change', () => {
                const showVerified = input.checked && input.value === 'verified_citizen';
                verified.classList.toggle('hidden', !showVerified);
                anonymous.classList.toggle('hidden', showVerified);
            });
        });
    })();
</script>
