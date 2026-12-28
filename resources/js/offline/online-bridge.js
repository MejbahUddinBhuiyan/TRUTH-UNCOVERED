import { fetchContext } from './session.js';
import { createWorkspace, failure } from './simple-storage.js';
import { confirmDialog } from './dialogs.js';
import { notify } from './notifications.js';
import { t } from './simple-i18n.js';

/** Keep input on the page until the ordinary report POST is acknowledged. */
export function installOnlineBridge({ getEmail, getContext, getGeneration, onSaved }) {
    const form = document.querySelector('#report-wizard form');
    // Controls named "action" shadow HTMLFormElement.action in browsers.
    if (!form || !document.querySelector('[data-simple-offline-link]') || new URL(form.getAttribute('action'), location.href).pathname.replace(/\/$/, '') !== '/reports') return;
    form.dataset.offlineBridgeReady = 'true';
    let pending = false;
    let saved = false;
    const locale = document.documentElement.lang;
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (pending || saved) return;
        pending = true;
        const epoch = getGeneration();
        const intendedEmail = getEmail();
        const isCurrent = () => epoch === getGeneration() && intendedEmail === getEmail();
        let workspace;
        let adopted = false;
        const action = event.submitter?.value === 'submit' ? 'submit' : 'draft';
        try {
            const current = await fetchContext();
            if (!isCurrent()) return;
            if (current.reachable) {
                if (current.role !== 'citizen' || current.email?.toLowerCase() !== intendedEmail ||
                    (getContext()?.account_id && getContext().account_id !== current.account_id)) throw failure('AUTH_REQUIRED');
                const data = new FormData(form);
                data.set('action', action);
                try {
                    const response = await fetch(form.getAttribute('action'), { method: 'POST', body: data,
                        credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' }, signal: AbortSignal.timeout(20_000) });
                    if (!isCurrent()) return;
                    if (response.ok && response.redirected && /^\/reports\/[^/]+\/(edit|confirmation)$/.test(new URL(response.url).pathname)) {
                        location.assign(response.url);
                        return;
                    }
                    if (response.status === 422) {
                        const result = await response.json();
                        const first = Object.keys(result.errors || {})[0];
                        const field = first ? form.elements.namedItem(first) : null;
                        if (field) {
                            field.setAttribute('aria-invalid', 'true');
                            field.setCustomValidity(result.errors[first].join(' '));
                            field.addEventListener('input', () => { field.setCustomValidity(''); field.removeAttribute('aria-invalid'); }, { once: true });
                            field.reportValidity();
                        }
                        notify(t(locale, 'invalid_report'), { language: locale, kind: 'error' });
                        return;
                    }
                    if ([401, 403, 419].includes(response.status) || new URL(response.url).pathname === '/login') throw failure('AUTH_REQUIRED');
                    if (response.ok) { notify(t(locale, 'invalid_report'), { language: locale, kind: 'error' }); return; }
                } catch (error) { if (error.code === 'AUTH_REQUIRED') throw error; }
                // The POST response may be lost after commit. The same client
                // UUID lets automatic synchronization retrieve that receipt.
            }
            if (!getEmail()) throw failure('AUTH_REQUIRED');
            if (action === 'submit' && !await confirmDialog({ title: t(locale, 'submission_title'), message: t(locale, 'submission_confirm'), confirm: t(locale, 'confirm_submit'), cancel: t(locale, 'cancel') })) return;
            if (!isCurrent()) return;
            const data = new FormData(form);
            const fields = ['title', 'description', 'category', 'bribe_amount', 'incident_date', 'incident_time', 'division', 'district', 'upazila_or_location', 'latitude', 'longitude', 'institution_id', 'institution_name', 'identity_preference'];
            // This online form has no provisional-key recovery UI. Keep its
            // original input if durable offline preparation was never authorized.
            workspace = await createWorkspace(intendedEmail, current.reachable && current.role === 'citizen' ? current : null, { requireBound: true });
            if (!isCurrent()) return;
            const record = await workspace.save({ id: data.get('client_draft_uuid') || undefined,
                payload: Object.fromEntries(fields.map((name) => [name, String(data.get(name) || '')])), queued: action === 'submit' });
            if (!isCurrent()) return;
            saved = true;
            form.querySelectorAll('input,select,textarea,button').forEach((control) => { control.disabled = true; });
            notify(t(locale, action === 'submit' ? 'local_saved' : 'draft_saved'), { language: locale });
            onSaved(workspace, record);
            adopted = true;
        } catch (error) {
            notify(t(locale, error.code === 'AUTH_REQUIRED' ? 'login_required' : error.code === 'SETUP_REQUIRED' ? 'setup_required' : 'storage_failed'), { language: locale, kind: 'error' });
        } finally { if (!adopted) workspace?.lock(); pending = false; }
    });
}
