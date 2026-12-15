import { fetchContext } from './session.js';
import { failure, normalizeEmail, withReportLease } from './simple-storage.js';
import { retryDelay } from './sync.js';

const UUID = /^[0-9a-f-]{36}$/i;
export function matchingCitizen(context, email, accountId = null) {
    return Boolean(context.reachable && context.role === 'citizen' && context.owner && context.account_id && context.offline_status !== 'revoked'
        && (accountId ? context.account_id === accountId : normalizeEmail(context.email) === normalizeEmail(email)));
}

/** Uses the same session, CSRF token, ownership checks and report lifecycle as online. */
export async function authenticatedRequest(path, email, { body, file, accountId, signal, timeout = 25_000 } = {}) {
    const current = await fetchContext({ signal });
    if (!current.reachable) throw failure('NETWORK_ERROR');
    if (!matchingCitizen(current, email, accountId)) throw failure('AUTH_REQUIRED');
    // Durable identity is mandatory for simplified requests, including recovery.
    const identity = accountId || current.account_id;
    if (!identity) throw failure('AUTH_REQUIRED');
    const controller = new AbortController();
    const abort = () => controller.abort();
    signal?.addEventListener('abort', abort, { once: true });
    if (signal?.aborted) controller.abort();
    const timer = setTimeout(abort, timeout);
    const headers = { Accept: 'application/json', 'X-CSRF-TOKEN': current.csrf_token };
    let payload;
    if (file) {
        payload = new FormData();
        payload.set('owner', current.owner);
        payload.set('intended_email', normalizeEmail(email));
        payload.set('account_id', identity);
        payload.set('client_version', String(body.client_version));
        payload.set('file', file, file.name);
    } else {
        headers['Content-Type'] = 'application/json';
        payload = JSON.stringify({ ...body, owner: current.owner, intended_email: normalizeEmail(email), account_id: identity });
    }
    try {
        const response = await fetch(`/reports/offline-api${path}`, { method: 'POST', body: payload, headers, credentials: 'same-origin', cache: 'no-store', signal: controller.signal });
        let data;
        try { data = await response.json(); } catch { throw failure('INVALID_RESPONSE', { status: response.status }); }
        if (!response.ok) throw failure([401, 403, 419].includes(response.status) ? 'AUTH_REQUIRED' : 'SYNC_FAILED', {
            status: response.status, retryAfter: response.headers.get('Retry-After'), validation: data.errors,
            serverCode: data.code, serverData: response.status === 409 ? data.data : null,
        });
        return data;
    } catch (error) {
        if (error.code) throw error;
        throw failure(controller.signal.aborted ? 'TIMEOUT' : 'NETWORK_ERROR');
    } finally { clearTimeout(timer); signal?.removeEventListener('abort', abort); }
}

function receipt(result, record) {
    const data = result?.data;
    if (!data || data.client_uuid !== record.id || data.client_version !== record.version || !UUID.test(data.report_uuid)
        || !Array.isArray(data.attachments) || typeof data.sync_complete !== 'boolean' || !['synced', 'evidence_pending', 'submitted'].includes(data.status)) throw failure('INVALID_RESPONSE');
    return data;
}

export function createSimpleSync({ onStatus = () => {}, onAcknowledged = () => {}, onError = () => {} } = {}) {
    let stopped = false;
    const controller = new AbortController();
    const live = () => { if (stopped) throw failure('ABORTED'); };
    return {
        stop() { stopped = true; controller.abort(); },
        async run(workspace, { retry = false } = {}) {
            if (!workspace.meta.accountId) throw failure('AUTH_REQUIRED');
            for (const hint of await workspace.list()) {
                live();
                const reportError = (error) => onError(Object.assign(error, { reportId: hint.id }));
                if (hint.corrupt) { reportError(failure('CORRUPT_DRAFT')); continue; }
                // The job lease serializes network jobs. Short content locks inside the
                // workspace coordinate writes while allowing an editor to save during IO.
                await withReportLease(`sync:${hint.id}`, async () => {
                    let record;
                    try { record = await workspace.get(hint.id); }
                    catch (error) { reportError(error); return; }
                    if (!record || record.state === 'editing' || await workspace.isEditing(hint.id)
                        || (!retry && (record.state === 'failed' || record.nextRetryAt > Date.now()))) return;
                    const sentVersion = record.version;
                    const update = async (changes) => { live(); record = await workspace.update(record.id, record.revision, changes); };
                    const request = (path, body, file) => { live(); return authenticatedRequest(path, workspace.email, { body, file, accountId: workspace.meta.accountId, signal: controller.signal }); };
                    const reconcile = async (data) => {
                        live();
                        record = await workspace.reconcileServer(hint.id, sentVersion, data);
                        return record && record.version === sentVersion && record.state !== 'editing' && !await workspace.isEditing(hint.id);
                    };
                    const acknowledge = async (data) => {
                        live();
                        if (record.queued && (data.status !== 'submitted' || typeof data.reference !== 'string' || !data.reference)) throw failure('INVALID_RESPONSE');
                        const current = await fetchContext({ signal: controller.signal });
                        if (!matchingCitizen(current, workspace.email, workspace.meta.accountId)) throw failure('AUTH_REQUIRED');
                        // Recheck after IO, then use the shared content lock and CAS
                        // for both persisted receipt and exact-revision cleanup.
                        const latest = await workspace.get(hint.id);
                        if (!latest || latest.version !== sentVersion || latest.state === 'editing' || await workspace.isEditing(hint.id)) return false;
                        record = latest;
                        await update({ receipt: data, state: 'acknowledged', lastError: null });
                        live();
                        await workspace.acknowledge(record.id, record.revision);
                        onAcknowledged({ id: record.id, queued: record.queued, receipt: data });
                        return true;
                    };
                    try {
                        onStatus('synchronizing');
                        let data;
                        if (record.receipt) {
                            // A previous acknowledged response was saved before local cleanup failed.
                            data = record.receipt;
                        } else {
                            data = receipt(await request('/drafts/sync', {
                                client_uuid: record.id, client_version: record.version, expected_server_version: record.serverVersion,
                                payload: record.payload, attachments: record.files.map(({ lastModified, ...entry }) => entry), sync_authorized: true,
                            }), record);
                            if (!await reconcile(data)) return;
                            for (const attachment of record.files) {
                                live();
                                if (data.attachments.some((entry) => entry.id === attachment.id && entry.uploaded)) continue;
                                data = receipt(await request(`/drafts/${record.id}/attachments/${attachment.id}`, { client_version: record.version }, await workspace.file(record.id, attachment.id)), record);
                                if (!await reconcile(data)) return;
                            }
                            if (!data.sync_complete && data.status !== 'submitted') throw failure('INVALID_RESPONSE');
                            if (record.queued && data.status !== 'submitted') data = receipt(await request(`/drafts/${record.id}/submit`, { client_version: record.version, confirmed: true }), record);
                        }
                        await acknowledge(data);
                    } catch (error) {
                        if (stopped || error.code === 'ABORTED') return;
                        let auth = error.code === 'AUTH_REQUIRED';
                        const transient = !error.status || [408, 429].includes(error.status) || error.status >= 500;
                        const attempts = (record.attempts || 0) + 1;
                        try {
                            if (error.status === 409 && error.serverData && ['VERSION_CONFLICT', 'CONTENT_CONFLICT', 'ALREADY_SUBMITTED'].includes(error.serverCode)) {
                                await workspace.reconcileServer(hint.id, sentVersion, error.serverData, { conflict: true });
                                reportError(failure('VERSION_CONFLICT', { status: 409 }));
                                return;
                            }
                            // A failed/lost upload may have committed: consult the server
                            // before permitting manifest changes or retrying its stable ID.
                            if (record.serverVersion && (error.status === 422 || !error.status)) {
                                try {
                                    const authoritative = await request(`/drafts/${record.id}/state`, {});
                                    const currentReceipt = receipt(authoritative, record);
                                    if (!await reconcile(currentReceipt)) return;
                                    // A lost final POST response is already a durable
                                    // submission, not another pending retry interval.
                                    if (currentReceipt.status === 'submitted' && typeof currentReceipt.reference === 'string' && currentReceipt.reference) {
                                        await acknowledge(currentReceipt);
                                        return;
                                    }
                                } catch (stateError) {
                                    if (stopped || stateError.code === 'ABORTED') return;
                                    if (stateError.code === 'AUTH_REQUIRED') { error = stateError; auth = true; }
                                    // Otherwise keep ciphertext and conservative freeze state.
                                }
                            }
                            const latest = await workspace.get(hint.id);
                            if (!latest || latest.version !== sentVersion || latest.state === 'editing' || await workspace.isEditing(hint.id)) return;
                            record = latest;
                            await update({ state: auth ? 'authentication_required' : transient && attempts < 5 ? 'pending' : 'failed', attempts,
                                nextRetryAt: auth ? 0 : transient && attempts < 5 ? Date.now() + retryDelay(attempts - 1, error.retryAfter) : 0,
                                lastError: { code: error.code || 'SYNC_FAILED', status: error.status || 0 } });
                        } catch { /* A newer revision, locked key or storage error never discards saved data. */ }
                        reportError(error);
                        if (auth || error.code === 'NETWORK_ERROR') throw error;
                    }
                }, { wait: false });
            }
        },
    };
}
