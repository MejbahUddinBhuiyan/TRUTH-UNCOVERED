import { fetchContext, installSessionProtection, LANGUAGE_HINT, preference } from './session.js';
import { createWorkspace, workspaceHints, reopenWorkspace, preparePublicKey, normalizeEmail, failure,
    deviceEnrollment, enrollDevice, forgetDeviceEnrollment, pendingCount } from './simple-storage.js';
import { createSimpleSync, matchingCitizen, authenticatedRequest } from './simple-sync.js';
import { render, renderTranslations, clearValidation, validateForm } from './simple-view.js';
import { t, pendingSummary } from './simple-i18n.js';
import { confirmDialog, closeDialogs } from './dialogs.js';
import { notify, clearNotifications } from './notifications.js';
import { installOnlineBridge } from './online-bridge.js';

const root = document.querySelector('[data-simple-offline]');
const find = (selector) => root?.querySelector(selector);
let locale = (root ? preference(LANGUAGE_HINT) : document.documentElement.lang) === 'bn' ? 'bn' : 'en';
let reference;
let view;
let email = normalizeEmail(document.querySelector('[data-simple-offline-link]')?.dataset.offlineEmail || '');
let password = null; // Memory only. Never persisted, broadcast, logged or included in sync.
let contexts = [];
let active = null;
let selected = null;
let files = [];
let dirty = false;
let busy = false;
let checking = false;
let checkAgain = false;
let authPaused = false;
let generation = 0;
let context;
let verifiedContext;
let timer;
let failures = 0;
let stopped = false;
let retryRequested = false;
let statusKey = '';
let statusDetail = '';
let engine;
let channel;
let bridgeId;
let authController;
let initialized = false;
let accountId = null;
let authoredWithoutIdentity = false;
let updatePending = null;
let updateRequired = false;
let enrollment = null;
let hadVerifiedSession = false;
const announced = new Set();
const suspendedInputs = new Map();
let recoveryIssues = new Set();
const reportPayload = (form) => Object.fromEntries([...form.elements]
    .filter((node) => node.name && node.type !== 'file').map((node) => [node.name, node.value]));
const needsAuthorLogin = () => authoredWithoutIdentity && dirty || contexts.some((workspace) => !workspace.meta.accountId);

function credentialAvailability(current = context) {
    if (!root || !initialized) return;
    const onlineLogin = Boolean(current?.reachable && (current.role === 'guest' ||
        current.role === 'citizen' && current.offline_status !== 'revoked' && matchingCitizen(current, email, accountId) && needsAuthorLogin()));
    find('[data-password-field]').hidden = !onlineLogin;
    find('[data-password]').disabled = busy || !onlineLogin;
    find('[data-password]').required = onlineLogin;
    if (!onlineLogin) find('[data-password]').value = '';
    find('[data-email]').disabled = busy;
}

function status(key, detail = '', toast = false, kind = 'info', reportId = '') {
    statusKey = key;
    statusDetail = detail;
    const message = `${t(locale, key)}${detail ? ` ${detail}` : ''}`;
    if (find('[data-status]')) find('[data-status]').textContent = message;
    const auth = ['login_required', 'guest_login', 'session_expired', 'auth_failed', 'wrong_account', 'account_revoked'].includes(key);
    const scope = auth ? 'simple-offline-auth' : kind === 'error' ? `simple-offline-sync${reportId ? `:${reportId}` : ''}` : 'simple-offline';
    const notice = `${scope}|${key}|${detail}`;
    if (toast && !announced.has(notice)) {
        announced.add(notice);
        notify(message, { kind, language: locale, scope, key });
    }
    if (find('[data-sync-state]')) find('[data-sync-state]').textContent = message;
}

function clearNotices(scope, { prefix = false } = {}) {
    clearNotifications(scope, { prefix });
    for (const value of announced) if (value.startsWith(`${scope}|`) || prefix && value.startsWith(`${scope}:`)) announced.delete(value);
}

function renderRecoveryNotices() {
    const node = find('[data-recovery-notice]') || document.querySelector('[data-recovery-notice]');
    if (!node) return;
    node.textContent = [...recoveryIssues].map((key) => t(locale, key)).join(' ');
    node.hidden = recoveryIssues.size === 0;
}

const historicalWorkspace = (meta) => !meta.accountId;

async function refreshPreparation() {
    enrollment = await deviceEnrollment(email || null);
    if (find('[data-enrollment-status]')) find('[data-enrollment-status]').textContent = t(locale, enrollment ? 'enrollment_ready' : 'enrollment_missing');
    if (find('[data-forget-enrollment]')) find('[data-forget-enrollment]').hidden = !enrollment;
    if (find('[data-enroll-device]')) find('[data-enroll-device]').hidden = Boolean(enrollment) || !matchingCitizen(context || {}, email, accountId);
    if (find('[data-provisional-warning]')) find('[data-provisional-warning]').hidden = Boolean(enrollment);
}

async function refreshPending(current = context) {
    const epoch = generation;
    let count = await pendingCount(current);
    // Live handles contain only work this page may currently display. After
    // logout/reopen there are no handles, so no other account's count is exposed.
    if (count === null && !current?.reachable && contexts.length) {
        count = 0;
        for (const workspace of [...contexts]) count += (await workspace.list()).length;
    }
    if (epoch !== generation) return;
    const node = find('[data-pending-count]') || document.querySelector('[data-offline-pending-count]');
    if (node) node.textContent = pendingSummary(locale, count);
}

function concealPending() {
    for (const node of document.querySelectorAll('[data-pending-count],[data-offline-pending-count],[data-sync-state]')) {
        node.textContent = t(locale, 'awaiting_auth');
    }
}
function setBusy(value) {
    busy = value;
    root?.querySelectorAll('[data-save],[data-submit],[data-continue],[data-new],[data-switch-account],[data-clear-files],[data-logout],[data-lang]').forEach((button) => { button.disabled = value; });
    find('[data-report-form]')?.querySelectorAll('input,select,textarea').forEach((control) => { control.disabled = value || Boolean(selected?.queued); });
    credentialAvailability();
}
function showEntry({ focus = true } = {}) {
    if (!root) return;
    find('[data-entry]').hidden = false;
    find('[data-editor]').hidden = true;
    find('[data-password]').value = '';
    credentialAvailability();
    if (focus) find('[data-email]')?.focus();
}
function showEditor({ focus = false } = {}) {
    if (!root) return;
    find('[data-entry]').hidden = true;
    find('[data-editor]').hidden = false;
    find('[data-account]').textContent = email;
    find('[data-password]').value = '';
    if (focus) find('[name=category]')?.focus();
}
function clearMemory({ clearEmail = false } = {}) {
    generation++;
    password = null;
    accountId = null;
    context = null;
    verifiedContext = null;
    authoredWithoutIdentity = false;
    authPaused = true;
    authController?.abort();
    authController = null;
    for (const workspace of contexts) workspace.lock();
    contexts = [];
    active = null;
    engine?.stop();
    closeDialogs();
    clearNotifications('simple-offline'); clearNotices('simple-offline-auth'); clearNotices('simple-offline-sync', { prefix: true });
    selected = null;
    files = [];
    dirty = false;
    find('[data-report-form]')?.reset();
    find('[data-drafts]')?.replaceChildren();
    if (find('[data-files]')) find('[data-files]').value = '';
    if (find('[data-file-list]')) find('[data-file-list]').textContent = t(locale, 'no_files');
    if (find('[data-account]')) find('[data-account]').textContent = '';
    if (find('[data-status]')) find('[data-status]').textContent = '';
    statusKey = ''; statusDetail = '';
    recoveryIssues.clear(); renderRecoveryNotices();
    concealPending();
    if (clearEmail) { email = ''; if (find('[data-email]')) find('[data-email]').value = ''; }
    setBusy(false);
    showEntry();
}

// Revoke UI/credentials before any dirty-form deferral. Save a snapshot for
// its original owner only; storage failure retains input in this page's memory.
async function suspendForAccountChange() {
    const previous = { email, accountId, contexts: [...contexts], active, selected };
    const form = find('[data-report-form]');
    const snapshot = dirty && form ? { payload: reportPayload(form), files: [...files] } : null;
    password = null;
    authController?.abort(); engine?.stop();
    generation++;
    contexts = []; active = null; selected = null; accountId = previous.accountId;
    verifiedContext = null;
    recoveryIssues.clear(); renderRecoveryNotices();
    concealPending();
    closeDialogs(); clearNotifications('simple-offline');
    files = []; dirty = false;
    form?.reset(); find('[data-drafts]')?.replaceChildren();
    if (find('[data-file-list]')) find('[data-file-list]').textContent = t(locale, 'no_files');
    if (find('[data-account]')) find('[data-account]').textContent = '';
    authPaused = true;
    showEntry();
    status('login_required', t(locale, context?.role === 'guest' ? 'session_expired' : 'wrong_account'), true, 'error');
    if (snapshot) {
        const parked = { ...snapshot, email: previous.email, accountId: previous.accountId, bound: false };
        suspendedInputs.set(previous.accountId || `provisional:${previous.email}`, parked);
        try {
            const workspace = (previous.selected ? previous.active : null) || await createWorkspace(previous.email);
            if (!previous.contexts.includes(workspace)) previous.contexts.push(workspace);
            const latest = previous.selected ? await workspace.get(previous.selected.id) : null;
            const saved = await workspace.save({ id: previous.selected?.id, revision: latest?.revision || previous.selected?.revision || 0,
                payload: snapshot.payload, files: snapshot.files, queued: false });
            parked.id = saved.id; parked.workspaceId = workspace.meta.id;
            parked.bound = Boolean(workspace.meta.accountId);
        } catch { /* The owner-gated in-memory snapshot remains available. */ }
    }
    for (const workspace of previous.contexts) workspace.lock();
}

async function restoreSuspended(current) {
    const key = suspendedInputs.has(current.account_id) ? current.account_id : `provisional:${email}`;
    const snapshot = suspendedInputs.get(key);
    if (!snapshot || (snapshot.accountId ? snapshot.accountId !== current.account_id : snapshot.email !== email)) return;
    const epoch = generation;
    const form = find('[data-report-form]');
    if (!form) return;
    const workspace = contexts.find((item) => item.meta.id === snapshot.workspaceId);
    if (workspace && snapshot.id) {
        const record = await workspace.get(snapshot.id);
        if (epoch !== generation || suspendedInputs.get(key) !== snapshot) return;
        if (record) {
            const editing = await workspace.beginEdit(record.id, record.revision);
            if (epoch !== generation || suspendedInputs.get(key) !== snapshot) return;
            active = workspace; selected = editing;
        }
    }
    if (epoch !== generation || suspendedInputs.get(key) !== snapshot) return;
    for (const [name, value] of Object.entries(snapshot.payload)) if (form.elements.namedItem(name)) form.elements.namedItem(name).value = value ?? '';
    view.populateDistricts(snapshot.payload.district || '');
    view.refreshAmountField();
    files = snapshot.files;
    find('[data-file-list]').textContent = files.map((file) => file.name).join(', ') || t(locale, 'no_files');
    dirty = true;
    suspendedInputs.delete(key);
}
function makeEngine() {
    engine?.stop();
    engine = createSimpleSync({
        onStatus: (key) => status(key),
        onAcknowledged: ({ id, queued, receipt }) => {
            clearNotices('simple-offline-auth'); clearNotices('simple-offline-sync'); clearNotices(`simple-offline-sync:${id}`);
            if (selected?.id === id && !dirty) resetForm();
            status(queued ? 'submitted' : 'saved_draft_synced', queued ? `${t(locale, 'reference')}: ${receipt.reference}` : '', true, 'success');
            channel?.postMessage({ type: 'changed' });
            void refreshDrafts();
            void refreshPending();
            if (!root && bridgeId === id) location.assign('/reports');
        },
        onError: (error) => {
            const auth = error.code === 'AUTH_REQUIRED';
            if (auth) {
                void suspendForAccountChange();
            } else {
                showError(error);
            }
        },
    });
}
function showError(error) {
    if (root) root.dataset.lastError = error.code || error.name || 'UNKNOWN_ERROR';
    let key = 'failed';
    if (['UNSUPPORTED_BROWSER'].includes(error.code)) key = 'unsupported';
    else if (['SETUP_REQUIRED'].includes(error.code)) key = 'setup_required';
    else if (error.code === 'AUTH_REQUIRED') key = 'login_required';
    else if (['INVALID_FILE_SIZE', 'INVALID_FILE_TYPE', 'ATTACHMENT_LIMIT'].includes(error.code)) key = 'invalid_file';
    else if (['STORAGE_ERROR', 'DATABASE_BLOCKED'].includes(error.code) || error.name === 'QuotaExceededError' || error.name === 'UnknownError') key = 'storage_failed';
    else if (error.code === 'VERSION_CONFLICT') key = 'busy';
    else if (error.code === 'CORRUPT_DRAFT') key = 'report_unreadable';
    else if (error.code === 'ATTACHMENTS_FROZEN') key = 'attachments_frozen';
    if (root) {
        if (!find('[data-status]')) { root.textContent = t(locale, key); return; }
        find('[data-retry]').hidden = false;
        clearValidation(root);
        // Server validation contains only application messages, never response HTML.
        for (const [field, messages] of Object.entries(error.validation || {})) {
            const name = field.replace(/^payload\./, '');
            const node = [...root.querySelectorAll('[data-error]')].find((item) => item.dataset.error === name);
            if (node) {
                node.textContent = messages.join(' ');
                root.querySelector(`[name="${name}"]`)?.setAttribute('aria-invalid', 'true');
            }
        }
        root.querySelector('[aria-invalid="true"]')?.focus();
    }
    status(key, '', true, 'error', error.reportId || '');
}

async function recover(current, epoch) {
    if (!matchingCitizen(current, email, accountId)) throw failure('AUTH_REQUIRED');
    accountId = current.account_id;
    for (const workspace of contexts) {
        await workspace.bindAccount(current);
        if (epoch !== generation || stopped) return;
    }
    const existing = new Set(contexts.map((workspace) => workspace.meta.id));
    const issues = new Set();
    for (const meta of await workspaceHints(email, current)) {
        if (existing.has(meta.id)) continue;
        if (historicalWorkspace(meta)) { issues.add('historical_unrecoverable'); continue; }
        if (meta.schemaVersion !== 2 || !meta.wrappedKey) { issues.add('recovery_failed'); continue; }
        try {
        const result = await authenticatedRequest('/recover-key', email, { accountId, body: {
            workspace_id: meta.id, wrapped_key: meta.wrappedKey, key_id: meta.keyId,
            ...(meta.enrollmentProof ? { enrollment_proof: meta.enrollmentProof } : {}),
        } });
        if (epoch !== generation || stopped) return;
        if (result.owner !== current.owner || result.account_id !== accountId) throw failure('AUTH_REQUIRED');
        const recovered = await reopenWorkspace(meta, result.secret, email, current);
        if (epoch !== generation || stopped) { recovered.lock(); return; }
        contexts.push(recovered);
        } catch (error) {
            if (epoch !== generation || stopped) return;
            if (error.code === 'AUTH_REQUIRED') throw error;
            // One ambiguous/unreadable workspace must not block healthy ones.
            issues.add('recovery_failed');
        }
    }
    if (epoch !== generation || stopped) return;
    recoveryIssues = issues;
    renderRecoveryNotices();
    active ||= contexts[0] || null;
}

async function authenticate(current, epoch) {
    if (matchingCitizen(current, email, accountId) && !needsAuthorLogin()) { password = null; return current; }
    if (current.role !== 'guest' && !matchingCitizen(current, email, accountId)) {
        password = null;
        throw failure('AUTH_REQUIRED');
    }
    if (!password) throw failure('AUTH_REQUIRED');
    let temporary = password;
    password = null;
    const controller = new AbortController();
    authController = controller;
    const timeout = setTimeout(() => controller.abort(), 20_000);
    try {
        const response = await fetch(current.role === 'citizen' ? '/reports/offline-api/reauthenticate' : '/login', { method: 'POST', credentials: 'same-origin', cache: 'no-store', signal: controller.signal,
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': current.csrf_token },
            body: JSON.stringify({ email, password: temporary }),
        });
        if (epoch !== generation || stopped) throw failure('ABORTED');
        if (!response.ok) throw failure(response.status === 419 ? 'SESSION_EXPIRED' : 'LOGIN_FAILED');
        const verified = await fetchContext();
        if (verified.offline_status === 'revoked') { context = verified; throw failure('ACCOUNT_REVOKED'); }
        if (!matchingCitizen(verified, email)) throw failure('LOGIN_FAILED');
        authoredWithoutIdentity = false;
        clearNotices('simple-offline-auth');
        return verified;
    } catch (error) {
        if (error.code) throw error;
        throw failure('LOGIN_FAILED');
    } finally { temporary = null; clearTimeout(timeout); if (authController === controller) authController = null; }
}

function schedule(delay) {
    clearTimeout(timer);
    if (!stopped) timer = setTimeout(() => void check(), delay);
}
/** One foreground coordinator per page, with backoff and atomic per-report leases. */
async function check({ retry = false } = {}) {
    if (stopped) return;
    if (checking) { checkAgain = true; retryRequested ||= retry; return; }
    retry ||= retryRequested;
    retryRequested = false;
    checking = true;
    const epoch = generation;
    let retryDelay = root ? 30_000 : 300_000;
    try {
        const next = await fetchContext();
        if (epoch !== generation || stopped) return;
        context = next;
        credentialAvailability(next);
        await refreshPending(next);
        if (epoch !== generation || stopped) return;
        if (root) {
            find('[data-connection]').textContent = t(locale, next.reachable ? 'online' : navigator.onLine === false ? 'offline' : 'unreachable');
            find('[data-connection]').dataset.state = next.reachable ? 'online' : 'offline';
            if (find('[data-pending]')) find('[data-pending]').hidden = next.reachable;
            if (find('[data-logout]')) find('[data-logout]').hidden = !next.reachable || next.role === 'guest';
        }
        if (!next.reachable) {
            password = null;
            failures++;
            retryDelay = Math.min(120_000, 10_000 * (2 ** Math.min(failures, 4)));
            return;
        }
        failures = 0;
        if (next.offline_status === 'revoked') {
            if (contexts.length || dirty) await suspendForAccountChange();
            verifiedContext = null;
            const revoked = await deviceEnrollment(next.email);
            if (revoked) await forgetDeviceEnrollment({ accountId: revoked.account_id, disable: false });
            await refreshPreparation();
            clearNotices('simple-offline-auth');
            showEntry({ focus: false });
            status('account_revoked');
            return;
        }
        if (!email && next.role === 'citizen' && next.email) {
            email = normalizeEmail(next.email);
            if (find('[data-email]')) find('[data-email]').value = email;
        }
        if (!email) return;
        // Account switching is handled before any dirty-editor deferral.
        if (next.role !== 'guest' && !matchingCitizen(next, email, accountId)) {
            if (contexts.length || dirty || !authPaused) await suspendForAccountChange();
            else { showEntry({ focus: false }); status('login_required', t(locale, 'wrong_account')); }
            return;
        }
        if (next.role === 'guest' && !password) {
            if (verifiedContext && (contexts.length || dirty)) await suspendForAccountChange();
            authPaused = true;
            verifiedContext = null;
            showEntry({ focus: false });
            status(hadVerifiedSession ? 'session_expired' : 'guest_login');
            return;
        }
        // Keep an unfinished form intact if provisional credentials later fail.
        if (root && dirty && !password && !matchingCitizen(next, email, accountId)) {
            showEntry();
            status('login_required', t(locale, 'preserved_input'));
            return;
        }
        const verified = await authenticate(next, epoch);
        if (epoch !== generation || stopped) return;
        if (!matchingCitizen(verified, email, accountId)) { await suspendForAccountChange(); return; }
        if (accountId === verified.account_id) {
            email = normalizeEmail(verified.email);
            if (find('[data-email]')) find('[data-email]').value = email;
        }
        context = verified;
        verifiedContext = verified;
        hadVerifiedSession = true;
        authPaused = false;
        clearNotices('simple-offline-auth');
        // Enrollment authorizes only future encryption, never this recovery or upload.
        try { await enrollDevice(verified); } catch (error) { if (error.code === 'AUTH_REQUIRED') throw error; }
        if (epoch !== generation || stopped) return;
        await refreshPreparation();
        await recover(verified, epoch);
        if (epoch !== generation || stopped) return;
        const latestSession = await fetchContext();
        if (epoch !== generation || stopped) return;
        if (!latestSession.reachable) return;
        if (!matchingCitizen(latestSession, email, accountId)) { await suspendForAccountChange(); return; }
        makeEngine();
        await restoreSuspended(verified);
        if (epoch !== generation || stopped) return;
        showEditor();
        if (find('[data-verification]')) { find('[data-verification]').textContent = t(locale, 'verified'); find('[data-verification]').hidden = false; }
        if (['pending', 'reopen_help', 'auth_failed', 'wrong_account', 'login_required', 'guest_login', 'session_expired'].includes(statusKey)) status('verified');
        await refreshDrafts();
        // Do not race a citizen actively editing the saved copy.
        if (!busy && !dirty && !updateRequired && !updatePending) {
            setBusy(true);
            try {
                for (const workspace of contexts) {
                    if (!root && (await workspace.list()).length) retryDelay = 30_000;
                    await engine.run(workspace, { retry });
                    if (epoch !== generation || stopped) break;
                }
            } finally { setBusy(false); }
        }
        if (find('[data-retry]')) find('[data-retry]').hidden = !recoveryIssues.has('recovery_failed') && !['failed', 'storage_failed'].includes(statusKey);
    } catch (error) {
        if (epoch !== generation || stopped || error.code === 'ABORTED') return;
        if (error.code === 'ACCOUNT_REVOKED') {
            if (contexts.length || dirty) await suspendForAccountChange();
            const revoked = await deviceEnrollment(email);
            if (revoked) await forgetDeviceEnrollment({ accountId: revoked.account_id, disable: false });
            verifiedContext = null;
            await refreshPreparation();
            clearNotices('simple-offline-auth');
            showEntry();
            status('account_revoked');
            return;
        }
        if (['AUTH_REQUIRED', 'LOGIN_FAILED', 'SESSION_EXPIRED'].includes(error.code)) {
            // Authentication may finish after the citizen starts typing. Keep
            // report controls, File objects and encryption context intact.
            password = null;
            authPaused = true;
            showEntry();
            status('login_required', t(locale, error.code === 'LOGIN_FAILED' ? 'auth_failed' : error.code === 'SESSION_EXPIRED' ? 'session_expired' :
                context?.role === 'guest' ? 'guest_login' : 'wrong_account'), true, 'error');
            if (find('[data-email]')) find('[data-email]').value = email;
            if (find('[data-retry]')) find('[data-retry]').hidden = false;
        } else if (error.code !== 'NETWORK_ERROR') showError(error);
    } finally {
        checking = false;
        schedule(retryDelay);
        if ((checkAgain || retryRequested) && !stopped) { checkAgain = false; schedule(50); }
    }
}

function resetForm() {
    if (selected?.id) void active?.endEdit(selected.id).catch(() => {});
    selected = null;
    files = [];
    dirty = false;
    const form = find('[data-report-form]');
    form?.reset();
    if (form) {
        form.elements.identity_preference.value = 'anonymous';
        view.populateDistricts();
        view.refreshAmountField();
        clearValidation(form);
        form.querySelectorAll('input,select,textarea').forEach((node) => { node.disabled = false; });
        find('[data-file-list]').textContent = t(locale, 'no_files');
    }
}
async function refreshDrafts() {
    if (!root || !email) return;
    const epoch = generation;
    const list = find('[data-drafts]');
    const records = [];
    for (const workspace of [...contexts]) {
        const values = await workspace.list();
        if (epoch !== generation || stopped) return;
        for (const record of values) records.push({ ...record, workspace });
    }
    if (epoch !== generation || stopped) return;
    const current = records.find((record) => record.id === selected?.id && record.version === selected?.version);
    if (current && !dirty) selected = current;
    list.replaceChildren();
    if (!records.length) { const empty = document.createElement('p'); empty.className = 'so-muted'; empty.textContent = t(locale, 'empty'); list.append(empty); }
    for (const record of records) {
        const row = document.createElement('article');
        row.className = 'so-draft-row';
        row.dataset.localReport = record.id;
        const title = document.createElement('strong');
        title.textContent = record.corrupt ? t(locale, 'report_unreadable') : record.payload.title || t(locale, 'untitled');
        const state = document.createElement('span');
        state.textContent = t(locale, record.state === 'failed' ? 'failed' : record.state === 'authentication_required' ? 'awaiting_auth' : record.queued ? 'queued' : 'saved_local');
        const button = document.createElement('button');
        button.type = 'button'; button.className = 'so-text-button'; button.textContent = t(locale, 'open');
        button.disabled = Boolean(record.corrupt);
        button.addEventListener('click', () => void openDraft(record.workspace, record.id));
        row.append(title, state, button);
        if (record.state === 'failed' && [409, 422].includes(record.lastError?.status) && !record.receipt) {
            const edit = document.createElement('button');
            edit.type = 'button'; edit.className = 'so-text-button'; edit.textContent = t(locale, 'edit_report');
            edit.addEventListener('click', () => void (async () => {
                const epoch = generation;
                if (busy || !await discardChanges() || epoch !== generation) return;
                try {
                    const server = record.serverVersion ? await authenticatedRequest(`/drafts/${record.id}/state`, email,
                        { accountId: record.workspace.meta.accountId, body: {} }) : null;
                    await record.workspace.editRejected(record.id, record.revision, server?.data);
                    if (epoch !== generation) return;
                    dirty = false;
                    await openDraft(record.workspace, record.id);
                    if (epoch === generation) dirty = true;
                } catch (error) { if (epoch === generation) showError(error); }
            })());
            row.append(edit);
        }
        list.append(row);
    }
    await refreshPending();
}
async function discardChanges() {
    return !dirty || await confirmDialog({ title: t(locale, 'unsaved_title'), message: t(locale, 'unsaved'), confirm: t(locale, 'discard'), cancel: t(locale, 'cancel') });
}
async function openDraft(workspace, id) {
    const epoch = generation;
    if (busy || !await discardChanges()) return;
    if (epoch !== generation) return;
    try {
        let record = await workspace.get(id);
        if (epoch !== generation) return;
        if (!record) { await refreshDrafts(); return; }
        const restored = [];
        for (const file of record.files) {
            restored.push(await workspace.file(id, file.id));
            if (epoch !== generation) return;
        }
        resetForm(); active = workspace; selected = record;
        if (!record.queued) record = selected = await workspace.beginEdit(record.id, record.revision);
        const form = find('[data-report-form]');
        for (const [name, value] of Object.entries(record.payload)) if (form.elements.namedItem(name)) form.elements.namedItem(name).value = value ?? '';
        view.populateDistricts(record.payload.district || '');
        view.refreshAmountField();
        files = restored;
        find('[data-file-list]').textContent = files.map((file) => file.name).join(', ') || t(locale, 'no_files');
        if (record.queued) {
            form.querySelectorAll('input,select,textarea').forEach((node) => { node.disabled = true; });
            status('local_saved');
        }
    } catch (error) { if (epoch === generation) showError(error); }
}

async function save(queued) {
    if (busy || !email) return;
    const epoch = generation;
    const form = find('[data-report-form]');
    if (selected?.queued) { status('local_saved'); return; }
    if (queued && !validateForm(form, locale)) { status('invalid_report', '', true, 'error'); return; }
    const payload = Object.fromEntries(new FormData(form));
    const intendedEmail = email;
    const editing = selected;
    const selectedFiles = [...files];
    setBusy(true);
    try {
        if (queued && !await confirmDialog({ title: t(locale, 'submission_title'), message: t(locale, 'submission_confirm'), confirm: t(locale, 'confirm_submit'), cancel: t(locale, 'cancel') })) return;
        if (epoch !== generation) return;
        // Every new report needs current write authorization. An unlocked older
        // workspace must not extend preparation after device enrollment is forgotten.
        const current = editing && active ? null : await fetchContext();
        if (epoch !== generation) return;
        const workspace = (editing ? active : null) || await createWorkspace(intendedEmail,
            matchingCitizen(current || {}, email, accountId) ? current : null);
        if (epoch !== generation) { workspace.lock(); return; }
        active = workspace;
        if (!contexts.includes(workspace)) contexts.push(workspace);
        const latest = editing ? await workspace.get(editing.id) : null;
        if (latest && latest.version !== editing.version) throw failure('VERSION_CONFLICT');
        const record = await workspace.save({ id: editing?.id, revision: latest?.revision || editing?.revision || 0, payload, files: selectedFiles, queued });
        if (epoch !== generation) { workspace.lock(); return; }
        selected = record;
        dirty = false;
        status(queued ? 'local_saved' : 'draft_saved', '', true, 'success');
        await refreshDrafts();
        channel?.postMessage({ type: 'changed' });
        if (queued) resetForm();
    } catch (error) { showError(error); }
    finally { if (epoch === generation) { setBusy(false); schedule(100); } }
}

async function start() {
    installSessionProtection();
    if (!root) installOnlineBridge({ getEmail: () => email, getContext: () => verifiedContext, getGeneration: () => generation, onSaved: (workspace, record) => {
        if (workspace.email !== email || stopped) { workspace.lock(); return; }
        contexts.push(workspace); active = workspace; bridgeId = record.id; schedule(100);
    } });
    if (root) {
        const response = await fetch('/build/offline/reference.json', { credentials: 'omit', signal: AbortSignal.timeout(8000) });
        if (!response.ok) throw failure('SETUP_REQUIRED');
        reference = await response.json();
        view = render(root, { locale, reference });
        find('[data-login-form]').addEventListener('submit', (event) => {
            event.preventDefault();
            if (busy) return;
            if (!validateForm(find('[data-login-form]'), locale)) return;
            const nextEmail = normalizeEmail(find('[data-email]').value);
            const nextPassword = !find('[data-password]').disabled ? find('[data-password]').value : null;
            if (nextEmail !== email && (dirty || contexts.length || suspendedInputs.size)) {
                // Changing an authentication field is not permission to discard
                // a live author key, unsaved input, or selected evidence.
                find('[data-password]').value = '';
                find('[data-email]').value = email;
                status('login_required', t(locale, 'auth_failed'), true, 'error');
                return;
            }
            if (nextEmail !== email) clearMemory();
            email = nextEmail;
            password = nextPassword;
            find('[data-password]').value = '';
            authPaused = false;
            stopped = false;
            showEditor({ focus: true });
            if (find('[data-verification]')) { find('[data-verification]').textContent = t(locale, 'pending'); find('[data-verification]').hidden = false; }
            status('pending');
            const entryEpoch = generation;
            const entryEmail = email;
            const entryIsCurrent = () => entryEpoch === generation && entryEmail === email && !stopped;
            void (async () => {
                await refreshPreparation();
                if (!entryIsCurrent()) return;
                if (!accountId && enrollment) accountId = enrollment.account_id;
                if (!accountId && !matchingCitizen(context || {}, email)) authoredWithoutIdentity = true;
                const hints = await workspaceHints(email, accountId ? { account_id: accountId } : null);
                if (!entryIsCurrent()) return;
                const unopened = hints.filter((meta) => !contexts.some((workspace) => workspace.meta.id === meta.id));
                if (unopened.some(historicalWorkspace)) {
                    recoveryIssues.add('historical_unrecoverable');
                    renderRecoveryNotices();
                }
                if (unopened.some((meta) => !historicalWorkspace(meta)) && !contexts.length) status('reopen_help');
                schedule(10);
            })().catch((error) => { if (entryIsCurrent()) showError(error); });
        });
        find('[data-report-form]').addEventListener('submit', (event) => event.preventDefault());
        find('[data-report-form]').addEventListener('input', () => { dirty = true; });
        root.addEventListener('input', (event) => {
            event.target.removeAttribute?.('aria-invalid');
            const name = event.target.name || (event.target.matches?.('[data-password]') ? 'password' : '');
            const error = [...root.querySelectorAll('[data-error]')].find((node) => node.dataset.error === name);
            if (error) error.textContent = '';
        });
        find('[data-files]').addEventListener('change', (event) => {
            files = Array.from(event.target.files || []);
            dirty = true;
            find('[data-file-list]').textContent = files.map((file) => file.name).join(', ') || t(locale, 'no_files');
        });
        find('[data-clear-files]').addEventListener('click', () => { files = []; dirty = true; find('[data-files]').value = ''; find('[data-file-list]').textContent = t(locale, 'no_files'); });
        find('[data-save]').addEventListener('click', () => void save(false));
        find('[data-submit]').addEventListener('click', () => void save(true));
        find('[data-new]').addEventListener('click', () => void discardChanges().then((confirmed) => { if (confirmed) resetForm(); }));
        find('[data-switch-account]').addEventListener('click', () => void discardChanges().then((confirmed) => {
            if (!confirmed) return;
            clearMemory({ clearEmail: true });
            // Suppress automatic re-entry under the existing server session until explicit entry.
            stopped = true; clearTimeout(timer);
        }));
        find('[data-logout]')?.addEventListener('click', () => void (async () => {
            setBusy(true);
            try {
                const current = await fetchContext();
                if (!current.reachable) throw failure('NETWORK_ERROR');
                const response = await fetch('/logout', { method: 'POST', credentials: 'same-origin', cache: 'no-store',
                    headers: { Accept: 'application/json', 'X-CSRF-TOKEN': current.csrf_token },
                });
                if (!response.ok) throw failure('AUTH_REQUIRED');
                // Notify all existing tabs through the established logout channel.
                if ('BroadcastChannel' in globalThis) {
                    const logout = new BroadcastChannel('truth-uncovered-offline-session');
                    logout.postMessage({ type: 'logout' }); logout.close();
                }
                clearMemory();
                stopped = true; clearTimeout(timer);
                find('[data-logout]').hidden = true;
                status('login_required');
            } catch (error) { showError(error); }
            finally { setBusy(false); }
        })());
        find('[data-retry]').addEventListener('click', () => { stopped = false; void check({ retry: true }); });
        find('[data-forget-enrollment]')?.addEventListener('click', () => void (async () => {
            if (!await confirmDialog({ title: t(locale, 'forget_enrollment'), message: t(locale, 'forget_enrollment_confirm'),
                confirm: t(locale, 'forget_enrollment'), cancel: t(locale, 'cancel') })) return;
            await forgetDeviceEnrollment();
            await refreshPreparation();
            status('enrollment_forgotten');
        })().catch(showError));
        find('[data-enroll-device]')?.addEventListener('click', () => void (async () => {
            const current = await fetchContext();
            if (!matchingCitizen(current, email, accountId)) throw failure('AUTH_REQUIRED');
            await enrollDevice(current, { explicit: true });
            await refreshPreparation();
        })().catch(showError));
        find('[data-update]').addEventListener('click', () => void (async () => {
            if (busy || checking) return;
            if (dirty) { await save(false); if (dirty) return; }
            if (updateRequired) location.reload();
            else updatePending?.activate?.();
        })());
        for (const button of root.querySelectorAll('[data-lang]')) button.addEventListener('click', () => {
            locale = button.dataset.lang === 'bn' ? 'bn' : 'en'; preference(LANGUAGE_HINT, locale);
            renderTranslations(root, { locale, reference });
            if (statusKey) status(statusKey, statusDetail);
            renderRecoveryNotices();
            void refreshPending();
            if (find('[data-connection]')) find('[data-connection]').textContent = t(locale, context?.reachable ? 'online' : 'offline');
            find('[data-file-list]').textContent = files.map((file) => file.name).join(', ') || t(locale, 'no_files');
            if (find('[data-verification]')) find('[data-verification]').textContent = t(locale, matchingCitizen(context || {}, email) ? 'verified' : 'pending');
            void refreshDrafts();
            void refreshPreparation();
        });
        addEventListener('beforeunload', (event) => {
            if (dirty || contexts.some((workspace) => !workspace.meta.accountId) || [...suspendedInputs.values()].some((snapshot) => !snapshot.id || !snapshot.bound)) {
                event.preventDefault(); event.returnValue = '';
            }
        });
        initialized = true;
        find('[data-continue]').disabled = false;
        credentialAvailability();
    }
    function openChannel() {
        if (!('BroadcastChannel' in globalThis)) return;
        channel = new BroadcastChannel('truth-uncovered-simple');
        channel.onmessage = (event) => {
            if (event.data?.type === 'changed') { void refreshDrafts().catch(() => {}); schedule(1500); }
        };
    }
    openChannel();
    addEventListener('tu-offline-logout', () => { void suspendForAccountChange(); stopped = true; clearTimeout(timer); });
    addEventListener('online', () => schedule(250));
    addEventListener('offline', () => {
        password = null;
        credentialAvailability({ reachable: false });
        if (find('[data-connection]')) find('[data-connection]').textContent = t(locale, 'offline');
        schedule(30_000);
    });
    document.addEventListener('visibilitychange', () => { if (!document.hidden) schedule(500); });
    addEventListener('pagehide', () => { stopped = true; clearTimeout(timer); clearMemory({ clearEmail: true }); channel?.close(); channel = null; });
    addEventListener('pageshow', (event) => { if (event.persisted) { openChannel(); stopped = false; schedule(100); } });
    function pauseForUpdate(detail, required = false) {
        updatePending ||= detail;
        updateRequired ||= required;
        engine?.stop();
        if (find('[data-update-notice]')) find('[data-update-notice]').hidden = false;
        if (find('[data-update]')) find('[data-update]').hidden = false;
        status('update_notice');
    }
    addEventListener('truth-uncovered:update-available', (event) => pauseForUpdate(event.detail));
    addEventListener('truth-uncovered:update-required', () => pauseForUpdate(null, true));
    addEventListener('truth-uncovered:update-prepare', (event) => {
        // The ordinary online form is tracked by pwa.js. Its dirty state
        // must not be overridden by this coordinator's offline-only flag.
        event.detail.ready = (root ? !dirty : event.detail.ready === true) && !busy && !checking;
        pauseForUpdate(updatePending);
    });
    if (window.truthUncoveredUpdate) pauseForUpdate(window.truthUncoveredUpdate, window.truthUncoveredUpdate.required);
    // Verify reachability independently of optional storage preparation. A
    // denied/stalled IndexedDB must not postpone the installed login form.
    const initialCheck = check();
    // Provision only public encryption material during an online visit; never cache auth responses.
    try { await preparePublicKey(); if (root) root.dataset.offlineReady = 'true'; }
    catch { if (root) root.dataset.offlineReady = 'cached'; }
    try { await refreshPreparation(); } catch { /* Storage errors still leave the credential handler available. */ }
    await initialCheck;
}

void start().catch(showError);
