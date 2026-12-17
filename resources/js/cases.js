import { confirmDialog, closeDialogs } from './offline/dialogs.js';

const formSelector = '[data-case-follow-up-form], [data-case-stage-form]';
const states = new WeakMap();
const stages = ['received', 'verified', 'under_investigation', 'action_taken', 'closed'];
let caseEpoch = 0;
const privateRoots = ['data-case-page', 'data-case-admin-page', 'data-case-report-page', 'data-case-list-page'];
const rootFor = () => document.querySelector(privateRoots.map((name) => `[${name}]`).join(','));
const words = () => JSON.parse(document.querySelector('[data-case-messages]')?.textContent || '{}');
const stateFor = (form) => {
    if (!states.has(form)) states.set(form, { busy: false, uncertain: false, acknowledged: false, blocked: false, dirty: false });
    return states.get(form);
};

function notice(scope, message, kind = 'error') {
    let node = scope.querySelector('[data-case-form-status]');
    if (!node) {
        node = document.createElement('p');
        node.dataset.caseFormStatus = '';
        node.className = 'case-result rounded-2xl border p-5 font-semibold leading-7';
        node.tabIndex = -1;
        scope.prepend(node);
    }
    node.replaceChildren(document.createTextNode(message));
    node.hidden = false;
    node.dataset.kind = kind;
    node.setAttribute('role', kind === 'error' ? 'alert' : 'status');
    node.focus();
    return node;
}

function offerRefresh(scope) {
    const node = scope.querySelector('[data-case-form-status]');
    if (!node || node.querySelector('[data-case-refresh]')) return;
    const button = document.createElement('button');
    button.type = 'button';
    button.dataset.caseRefresh = '';
    button.className = 'mt-3 block min-h-11 rounded-xl border border-current px-4 py-2 font-bold underline';
    button.textContent = words().reload;
    node.append(button);
}

function controls(form, busy) {
    const state = stateFor(form);
    form.setAttribute('aria-busy', String(busy));
    const button = form.querySelector('[data-case-submit], [data-case-stage-submit]');
    if (button) {
        const label = button.querySelector('[data-case-submit-label], span:last-child') || button;
        button.dataset.caseOriginalLabel ??= label.textContent;
        label.textContent = busy ? words()[form.matches('[data-case-stage-form]') ? 'saving_stage' : 'submitting'] : button.dataset.caseOriginalLabel;
        button.disabled = busy || state.acknowledged || state.blocked;
    }
    const locked = busy || state.uncertain || state.acknowledged || state.blocked;
    form.querySelectorAll('textarea').forEach((field) => { field.readOnly = locked; });
    form.querySelectorAll('input[type=radio]').forEach((field) => { field.disabled = locked; });
}

function snapshot(form) {
    const values = new FormData(form);
    const selected = form.querySelector('input[name=case_stage]:checked');
    if (selected) values.set('case_stage', selected.value);
    return Object.fromEntries(['content', 'idempotency_key', 'explanation', 'private_notes', 'case_stage']
        .map((name) => [name, values.get(name)]).filter(([, value]) => typeof value === 'string'));
}

async function refreshPage({ preserve = false, message = '' } = {}) {
    const epoch = caseEpoch;
    const previous = rootFor();
    if (!previous) return;
    const oldForm = previous.querySelector(formSelector);
    const saved = preserve && oldForm ? snapshot(oldForm) : null;
    const response = await fetch(location.href, { credentials: 'same-origin', cache: 'no-store',
        headers: { Accept: 'text/html' }, signal: AbortSignal.timeout(20_000) });
    if (!response.ok || new URL(response.url).pathname !== location.pathname) throw new Error('REFRESH_FAILED');
    const html = new DOMParser().parseFromString(await response.text(), 'text/html');
    if (epoch !== caseEpoch) return;
    const attribute = privateRoots.find((name) => previous.hasAttribute(name));
    const next = html.querySelector(`[${attribute}]`);
    if (!next) throw new Error('REFRESH_FAILED');
    const nextForm = next.querySelector(formSelector);
    if (saved && !nextForm) {
        const state = stateFor(oldForm);
        state.blocked = true;
        controls(oldForm, false);
        notice(oldForm, words().closed);
        return;
    }
    if (saved && nextForm) {
        for (const [name, value] of Object.entries(saved)) {
            const field = nextForm.elements.namedItem(name);
            if (name === 'case_stage') {
                nextForm.querySelectorAll('input[name=case_stage]').forEach((radio) => { radio.checked = radio.value === value; });
            } else if (field) field.value = value;
        }
        stateFor(nextForm).dirty = true;
    }
    next.querySelectorAll(formSelector).forEach((form) => { form.noValidate = true; });
    previous.replaceWith(next);
    if (message) notice(next.querySelector(formSelector) || next.querySelector('[data-case-admin]') || next, message, 'success');
    else if (saved && nextForm) nextForm.querySelector('textarea')?.focus();
}

function validation(form, errors) {
    const text = words();
    const messages = { content: text.content_invalid, idempotency_key: text.failed,
        case_stage: text.stage_invalid, explanation: text.explanation_invalid,
        private_notes: text.private_notes_invalid, revision: text.stale };
    for (const [name, message] of Object.entries(messages)) {
        if (!Object.hasOwn(errors, name)) continue;
        const node = [...form.querySelectorAll('[data-case-field-error]')].find((item) => item.dataset.caseFieldError === name);
        if (node) node.textContent = message;
        const field = form.elements.namedItem(name);
        if (field instanceof HTMLElement) field.setAttribute('aria-invalid', 'true');
        if (name === 'case_stage') form.querySelectorAll('input[name=case_stage]').forEach((radio) => radio.setAttribute('aria-invalid', 'true'));
    }
    notice(form, Object.hasOwn(errors, 'revision') ? text.stale : text.validation);
    if (Object.hasOwn(errors, 'revision')) offerRefresh(form);
    form.querySelector('[aria-invalid=true]:not([type=hidden])')?.focus();
}

function validInput(form) {
    const errors = {};
    const length = (name) => Array.from(String(form.elements.namedItem(name)?.value || '').trim()).length;
    if (form.matches('[data-case-stage-form]')) {
        if (!form.querySelector('input[name=case_stage]:checked')) errors.case_stage = true;
        if (length('explanation') < 10 || length('explanation') > 2000) errors.explanation = true;
        if (length('private_notes') > 2000) errors.private_notes = true;
    } else if (length('content') < 10 || length('content') > 10000) errors.content = true;
    if (Object.keys(errors).length) { validation(form, errors); return false; }
    return true;
}

document.addEventListener('submit', async (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || !form.matches(formSelector)) return;
    event.preventDefault();
    const state = stateFor(form);
    if (state.busy || state.acknowledged || state.blocked) return;
    form.querySelectorAll('[data-case-field-error]').forEach((node) => { node.textContent = ''; });
    form.querySelectorAll('[aria-invalid]').forEach((node) => node.removeAttribute('aria-invalid'));
    if (!validInput(form)) return;
    state.busy = true;
    const admin = form.matches('[data-case-stage-form]');
    if (admin) {
        const confirmed = await confirmDialog({ title: form.dataset.confirmTitle, message: form.dataset.confirmMessage,
            confirm: form.dataset.confirmConfirm, cancel: form.dataset.confirmCancel });
        if (!confirmed) { state.busy = false; return; }
    }
    const payload = state.uncertain && state.pendingPayload ? state.pendingPayload : new FormData(form);
    state.pendingPayload = payload;
    const epoch = caseEpoch;
    // Read the original radio selection before locking the controls.
    controls(form, true);
    form.querySelectorAll('[data-case-field-error]').forEach((node) => { node.textContent = ''; });
    form.querySelectorAll('[aria-invalid]').forEach((node) => node.removeAttribute('aria-invalid'));
    notice(form, words()[admin ? 'saving_stage' : 'submitting'], 'info');
    try {
        const response = await fetch(form.action, { method: 'POST', body: payload, credentials: 'same-origin', cache: 'no-store',
            headers: { Accept: 'application/json' }, signal: AbortSignal.timeout(25_000) });
        let result;
        try { result = await response.json(); } catch { result = null; }
        if (epoch !== caseEpoch) return;
        if (response.ok) {
            const receipt = admin ? result?.data : result?.data?.follow_up;
            const valid = admin ? stages.includes(receipt?.case_stage) && /^[a-f0-9]{64}$/.test(receipt?.case_revision || '')
                : /^[a-f0-9-]{36}$/i.test(receipt?.uuid || '') && typeof receipt.content === 'string'
                    && typeof result.data.created === 'boolean';
            if (!valid) throw new Error('UNCONFIRMED_RESPONSE');
            state.acknowledged = true;
            state.dirty = false;
            const message = words()[admin ? 'stage_saved' : 'follow_up_saved'];
            notice(form, message, 'success');
            try { await refreshPage({ message }); }
            catch { notice(form, `${message} ${words().recorded_refresh}`, 'success'); offerRefresh(form); }
        } else if (response.status === 422) {
            state.uncertain = false;
            validation(form, result?.errors || {});
        } else if ([401, 403, 419].includes(response.status) || new URL(response.url).pathname === '/login') {
            notice(form, words().auth_required);
        } else if (response.status === 409) {
            state.uncertain = true;
            notice(form, words().conflict);
            offerRefresh(form);
        } else if (response.status === 413) {
            state.uncertain = false;
            notice(form, words().too_large);
        } else {
            state.uncertain = true;
            notice(form, words().uncertain);
            offerRefresh(form);
        }
    } catch {
        if (epoch !== caseEpoch) return;
        state.uncertain = true;
        notice(form, words().uncertain);
        offerRefresh(form);
    } finally {
        state.busy = false;
        if (form.isConnected) controls(form, false);
    }
});

document.addEventListener('click', async (event) => {
    const button = event.target.closest('[data-case-refresh]');
    if (!button) return;
    const scope = button.closest('form') || rootFor();
    const form = scope.matches('form') ? scope : scope.querySelector(formSelector);
    const acknowledged = form && stateFor(form).acknowledged;
    button.disabled = true;
    button.textContent = words().refreshing;
    try { await refreshPage({ preserve: !acknowledged, message: acknowledged ? words()[form.matches('[data-case-stage-form]') ? 'stage_saved' : 'follow_up_saved'] : '' }); }
    catch { notice(scope, words().refresh_failed); offerRefresh(scope); }
    finally { if (button.isConnected) button.disabled = false; }
});

document.addEventListener('input', (event) => {
    const form = event.target.closest(formSelector);
    if (!form) return;
    stateFor(form).dirty = true;
    event.target.removeAttribute('aria-invalid');
    const error = [...form.querySelectorAll('[data-case-field-error]')].find((node) => node.dataset.caseFieldError === event.target.name);
    if (error) error.textContent = '';
});

window.addEventListener('beforeunload', (event) => {
    if ([...document.querySelectorAll(formSelector)].some((form) => stateFor(form).dirty && !stateFor(form).acknowledged)) {
        event.preventDefault(); event.returnValue = '';
    }
});

function concealPrivateCase() {
    const root = rootFor();
    if (!root) return;
    caseEpoch++;
    closeDialogs();
    const message = document.createElement('p');
    message.className = 'm-5 rounded-xl border border-slate-300 bg-white p-5 text-lg font-semibold';
    message.textContent = words().signed_out;
    message.setAttribute('role', 'status');
    const login = document.createElement('a');
    login.href = root.dataset.caseLoginUrl || '/login';
    login.className = 'm-5 inline-flex min-h-11 items-center rounded-xl bg-[#07655d] px-5 py-3 font-bold text-white';
    login.textContent = words().sign_in;
    root.replaceChildren(message, login);
}

window.addEventListener('tu-offline-logout', concealPrivateCase);
// Remove private history before the browser takes a back/forward page snapshot.
window.addEventListener('pagehide', concealPrivateCase);
window.addEventListener('pageshow', (event) => {
    if (event.persisted && rootFor()) {
        concealPrivateCase();
        // A server-authorized response is required to restore a cached page.
        void refreshPage().catch(() => {});
    }
});

if (rootFor()) {
    document.body.classList.add('case-page-active');
    // Native constraints remain the fallback when JavaScript is unavailable.
    // Enhanced forms announce validation in the chosen application language.
    document.querySelectorAll(formSelector).forEach((form) => { form.noValidate = true; });
}
