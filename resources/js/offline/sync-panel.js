import { unlockVault, vaultExists } from './storage.js';
import { associateDrafts } from './association.js';
import { createSyncEngine } from './sync.js';
import { accountOwner, guestOwner, fetchContext } from './session.js';
import { confirmDialog } from './dialogs.js';

/** Consent, association and submission UI are separate from the local editor. */
export function createSyncPanel(host, callbacks) {
    let vault = null;
    let engine = null;
    let records = [];
    let busy = false;
    let destroyed = false;
    let language = 'en';
    let selected = '';
    let sessionContext = null;
    const transferIds = new Set();
    const t = (key) => callbacks.translate(key, language);
    const find = (selector) => host.querySelector(selector);
    host.className = 'tu-sync-panel';
    host.innerHTML = `
        <hr class="tu-divider"><h2 data-sync-t="sync_heading"></h2>
        <p class="tu-muted" data-sync-t="sync_notice"></p>
        <div class="tu-actions"><a class="tu-button" href="/login" data-sync-t="sign_in"></a><a class="tu-button tu-secondary" href="/register" data-sync-t="register"></a><button type="button" class="tu-secondary" data-check-session data-sync-t="check_session"></button></div>
        <p data-session-status role="status" aria-live="polite"></p>
        <section data-association hidden class="tu-group">
            <h3 data-sync-t="association_heading"></h3><p class="tu-muted" data-sync-t="association_notice"></p>
            <fieldset class="tu-transfer-list"><legend data-sync-t="selected_drafts"></legend><p class="tu-muted" data-sync-t="selection_hint"></p><div data-transfer-drafts></div><p data-transfer-count role="status" class="tu-muted"></p></fieldset>
            <label><span data-sync-t="destination_passphrase"></span><input type="password" data-destination-passphrase autocomplete="off" maxlength="256"></label>
            <label><span data-sync-t="destination_confirm"></span><input type="password" data-destination-confirm autocomplete="new-password" maxlength="256"></label>
            <label class="tu-checkbox"><input type="checkbox" data-associate-consent><span data-sync-t="association_consent"></span></label>
            <button type="button" data-associate data-sync-t="associate"></button>
        </section>
        <section data-account-sync hidden class="tu-group">
            <label><span data-sync-t="sync_draft"></span><select data-sync-draft></select></label>
            <div data-sync-review class="tu-notice"></div>
            <label class="tu-checkbox"><input type="checkbox" data-auto-sync><span data-sync-t="automatic_sync"></span></label>
            <div class="tu-actions"><button type="button" data-authorize-sync data-sync-t="authorize_sync"></button><button type="button" data-sync-now data-sync-t="sync_now"></button><button type="button" data-submit-offline data-sync-t="confirm_submit"></button></div>
            <section data-sync-conflict hidden class="tu-notice"><h3 data-sync-t="conflict_heading"></h3><p data-sync-t="conflict_notice"></p><p data-server-summary></p><a data-server-report data-sync-t="open_server_report"></a><button type="button" class="tu-secondary" data-conflict-copy data-sync-t="conflict_copy"></button></section>
            <p data-submission-receipt role="status" aria-live="polite"></p>
        </section>`;

    function currentId() { return find('[data-sync-draft]').value || selected; }
    function currentRecord() { return records.find((record) => record.id === currentId()); }
    function renderReview() {
        const record = currentRecord();
        const summary = find('[data-sync-review]');
        summary.textContent = record ? [record.payload.title || t('untitled'), `${t('version')}: ${record.version}`, `${t('attachments')}: ${record.files.length}`, t(`state_${record.sync?.state || 'local_only'}`)].join(' · ') : t('select_draft');
        const conflict = record?.sync?.conflict;
        find('[data-sync-conflict]').hidden = !conflict;
        find('[data-server-summary]').textContent = conflict ? `${conflict.payload?.title || t('untitled')} · ${t('version')} ${conflict.client_version}` : '';
        const serverLink = find('[data-server-report]');
        const reportUuid = conflict?.report_uuid;
        serverLink.hidden = !/^[0-9a-f-]{36}$/i.test(reportUuid || '');
        if (!serverLink.hidden) serverLink.href = `/reports/${reportUuid}`;
        else serverLink.removeAttribute('href');
        const receipt = record?.sync?.submittedReceipt;
        find('[data-submission-receipt]').textContent = receipt ? `${t('state_submitted')}: ${receipt.reference}` : '';
        find('[data-submit-offline]').disabled = busy || !record || !['synchronized', 'submission_pending'].includes(record.sync?.state);
        find('[data-sync-now]').disabled = busy || !record?.sync?.authorized || Boolean(receipt);
        find('[data-authorize-sync]').disabled = busy || !record || Boolean(receipt);
        find('[data-conflict-copy]').disabled = busy || !record;
    }

    function render() {
        host.hidden = !vault;
        if (!vault) return;
        host.querySelectorAll('[data-sync-t]').forEach((node) => { node.textContent = t(node.dataset.syncT); });
        find('[data-association]').hidden = !guestOwner(vault.owner);
        find('[data-account-sync]').hidden = !accountOwner(vault.owner);
        const old = currentId();
        const select = find('[data-sync-draft]');
        select.replaceChildren(new Option(t('select_draft'), ''));
        for (const draft of records) select.add(new Option(`${draft.payload.title || t('untitled')} · v${draft.version}`, draft.id));
        select.value = records.some((record) => record.id === old) ? old : selected;
        if (!select.value && records.length === 1) select.value = records[0].id;
        const list = find('[data-transfer-drafts]');
        list.replaceChildren();
        for (const id of transferIds) if (!records.some((record) => record.id === id)) transferIds.delete(id);
        for (const draft of records) {
            const label = document.createElement('label');
            label.className = 'tu-transfer-card tu-checkbox';
            const checkbox = document.createElement('input');
            checkbox.type = 'checkbox';
            checkbox.value = draft.id;
            checkbox.checked = transferIds.has(draft.id);
            const title = document.createElement('span');
            title.textContent = `${draft.payload.title || t('untitled')} · v${draft.version}`;
            label.append(checkbox, title);
            list.append(label);
        }
        renderTransferCount();
        renderSession();
        host.querySelectorAll('button,input,select').forEach((control) => { control.disabled = busy; });
        renderReview();
        find('[data-associate]').disabled = busy || !transferIds.size;
    }

    function renderTransferCount() {
        find('[data-transfer-count]').textContent = `${t('selection_count')}: ${transferIds.size}`;
        find('[data-associate]').disabled = busy || !transferIds.size;
    }
    function renderSession() {
        if (!sessionContext) return;
        find('[data-session-status]').textContent = sessionContext.owner ? t('signed_in_account') : t(sessionContext.connection === 'offline' ? 'network_offline' : sessionContext.connection === 'unreachable' ? 'server_unreachable' : 'authentication_required');
        for (const link of host.querySelectorAll('a[href="/login"],a[href="/register"]')) link.hidden = Boolean(sessionContext.owner);
    }

    async function checkContext() {
        const context = await fetchContext();
        if (destroyed) return context;
        callbacks.onContext(context);
        sessionContext = context;
        renderSession();
        return context;
    }

    async function action(callback) {
        if (busy || !vault || destroyed) return;
        if (callbacks.isDirty?.()) { callbacks.onError(new Error('SAVE_FIRST')); return; }
        busy = true;
        const active = vault;
        render();
        try { await callback(active); }
        catch (reason) { if (!destroyed && vault === active) callbacks.onError(reason); }
        finally { if (!destroyed && vault === active) { busy = false; try { await callbacks.onChanged(); } catch (reason) { callbacks.onError(reason); } render(); } }
    }

    find('[data-transfer-drafts]').addEventListener('change', (event) => {
        const control = event.target;
        if (!(control instanceof HTMLInputElement) || control.type !== 'checkbox') return;
        if (control.checked) transferIds.add(control.value); else transferIds.delete(control.value);
        renderTransferCount();
    });
    find('[data-sync-draft]').addEventListener('change', renderReview);
    find('[data-check-session]').addEventListener('click', async () => {
        const active = vault;
        try {
            const context = await checkContext();
            if (destroyed || vault !== active) return;
            const key = context.owner ? 'signed_in_account' : context.connection === 'offline' ? 'network_offline' : context.connection === 'unreachable' ? 'server_unreachable' : 'authentication_required';
            callbacks.onNotice?.(key, '', context.owner ? 'success' : 'info');
        } catch (reason) { if (vault === active && !destroyed) callbacks.onError(reason); }
    });
    find('[data-authorize-sync]').addEventListener('click', () => void action(async (active) => {
        if (!currentId()) throw new Error('no_draft');
        const consent = await confirmDialog({ title: t('sync_heading'), message: t('sync_consent'), confirm: t('authorize_sync'), cancel: t('cancel') });
        if (!consent || vault !== active || destroyed) return;
        const id = currentId();
        const dismiss = callbacks.onNotice?.('sync_processing', '', 'progress');
        try {
            await engine.authorize(id, { automatic: find('[data-auto-sync]').checked });
            const result = await engine.sync(id);
            if (vault === active && !destroyed && result?.status === 'synced' && result.sync_complete) callbacks.onNotice?.('sync_complete_notice');
        } finally { dismiss?.(); }
    }));
    find('[data-sync-now]').addEventListener('click', () => void action(async (active) => {
        const dismiss = callbacks.onNotice?.('sync_processing', '', 'progress');
        try {
            const result = await engine.sync(currentId());
            if (vault === active && !destroyed && result?.status === 'synced' && result.sync_complete) callbacks.onNotice?.('sync_complete_notice');
        } finally { dismiss?.(); }
    }));
    find('[data-submit-offline]').addEventListener('click', () => void action(async (active) => {
        const record = currentRecord();
        if (!record) throw new Error('no_draft');
        const confirmed = await confirmDialog({ title: t('confirm_submit'), message: `${record.payload.title || t('untitled')}\n${t('submission_consent')}`, confirm: t('confirm_submit'), cancel: t('cancel') });
        if (!confirmed || vault !== active || destroyed) return;
        const dismiss = callbacks.onNotice?.('sync_processing', '', 'progress');
        try {
            const result = await engine.submit(record.id, { confirmed: true });
            if (vault === active && !destroyed && result?.reference) callbacks.onNotice?.('submission_complete_notice', result.reference);
        } finally { dismiss?.(); }
    }));
    find('[data-conflict-copy]').addEventListener('click', () => void action(async (active) => {
        if (!await confirmDialog({ title: t('conflict_heading'), message: t('conflict_copy_notice'), confirm: t('conflict_copy'), cancel: t('cancel') })) return;
        const original = await active.get(currentId());
        const copy = await active.save({ payload: original.payload, files: original.files });
        selected = copy.id;
        await callbacks.onChanged(copy.id);
    }));
    find('[data-associate]').addEventListener('click', () => void action(async (source) => {
        const context = await checkContext();
        if (!context?.owner || context.role !== 'citizen') throw new Error('AUTH_REQUIRED');
        if (!find('[data-associate-consent]').checked) throw new Error('ASSOCIATION_CONSENT');
        const ids = Array.from(transferIds);
        if (!ids.length) throw new Error('no_draft');
        const passphrase = find('[data-destination-passphrase]').value;
        const confirmation = find('[data-destination-confirm]').value;
        find('[data-destination-passphrase]').value = '';
        find('[data-destination-confirm]').value = '';
        const exists = await vaultExists(context.owner);
        if (!exists && passphrase !== confirmation) throw new Error('confirm_error');
        const destination = await unlockVault(context.owner, passphrase, { create: !exists });
        let adopted = false;
        try {
            const current = await fetchContext();
            if (current.owner !== context.owner || current.role !== 'citizen') throw new Error('AUTH_REQUIRED');
            const results = await associateDrafts(source, destination, ids, { confirmedOwner: current.owner, consent: true });
            if (!results.some((result) => ['associated', 'already_associated'].includes(result.status))) throw new Error('ASSOCIATION_CONFLICT');
            const verified = await fetchContext();
            if (verified.owner !== current.owner || verified.role !== 'citizen') throw new Error('AUTH_REQUIRED');
            await callbacks.onLinked(destination, ids);
            adopted = true;
            if (results.some((result) => !['associated', 'already_associated'].includes(result.status))) {
                callbacks.onError(new Error('association_partial'));
            }
        } finally { if (!adopted) destination.lock(); }
    }));

    return Object.freeze({
        setState({ language: nextLanguage = language, selectedId = selected } = {}) {
            language = nextLanguage;
            if ((selectedId || '') !== selected) { selected = selectedId || ''; find('[data-sync-draft]').value = selected; }
            render();
        },
        setDrafts(next) { records = next; render(); },
        setVault(next) {
            engine?.stop();
            vault = next;
            records = [];
            transferIds.clear();
            sessionContext = null;
            selected = '';
            find('[data-sync-draft]').replaceChildren();
            find('[data-transfer-drafts]').replaceChildren();
            find('[data-session-status]').textContent = '';
            host.querySelectorAll('a[href="/login"],a[href="/register"]').forEach((link) => { link.hidden = false; });
            busy = false;
            engine = vault && accountOwner(vault.owner) ? createSyncEngine(vault, {
                onChange: () => { if (!destroyed) void callbacks.onChanged().catch(callbacks.onError); },
                onContext: (context) => { callbacks.onContext(context); if (vault === next) { sessionContext = context; renderSession(); } },
            }) : null;
            if (!vault) {
                host.querySelectorAll('input').forEach((input) => { if (input.type === 'checkbox') input.checked = false; else input.value = ''; });
                find('[data-sync-review]').textContent = '';
                find('[data-server-summary]').textContent = '';
                find('[data-submission-receipt]').textContent = '';
                find('[data-session-status]').textContent = '';
                find('[data-sync-draft]').replaceChildren();
                find('[data-transfer-drafts]').replaceChildren();
            }
            render();
        },
        destroy() { destroyed = true; engine?.stop(); vault = null; records = []; host.replaceChildren(); },
        get busy() { return busy || Boolean(engine?.busy); },
    });
}
