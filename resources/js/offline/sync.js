import { accountOwner, fetchContext } from './session.js';

const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i;
const failure = (code, extra = {}) => Object.assign(new Error(code), { code, ...extra });
const hash = async (file) => Array.from(new Uint8Array(await crypto.subtle.digest('SHA-256', await file.arrayBuffer()))).map((byte) => byte.toString(16).padStart(2, '0')).join('');

export function retryDelay(attempt, retryAfter, now = Date.now(), random = Math.random) {
    const base = Math.min(120_000, 2000 * (2 ** Math.min(attempt, 6)));
    const jittered = Math.round(base * (0.8 + random() * 0.4));
    if (!retryAfter) return jittered;
    const seconds = Number(retryAfter);
    const requested = Number.isFinite(seconds) ? seconds * 1000 : Date.parse(retryAfter) - now;
    return Math.max(jittered, Number.isFinite(requested) ? requested : 0);
}

/** Foreground only: an unlocked key and freshly verified session are required for every write. */
export function createSyncEngine(vault, { fetcher = fetch, onChange = () => {}, onContext = () => {}, timeout = 20_000, now = Date.now } = {}) {
    const holder = crypto.randomUUID();
    const controller = new AbortController();
    const running = new Set();
    let stopped = false;
    let timer;
    const live = () => { if (stopped || controller.signal.aborted) throw failure('ABORTED'); };
    const changed = () => { if (!stopped) onChange(); };

    async function context() {
        live();
        const current = await fetchContext({ fetcher, signal: controller.signal });
        live();
        onContext(current);
        if (!current.reachable) throw failure('NETWORK_ERROR');
        if (current.role !== 'citizen' || !accountOwner(vault.owner) || current.owner !== vault.owner) throw failure('AUTH_REQUIRED', { status: current.owner ? 403 : 401 });
        return current;
    }

    async function request(path, { body, file, attachment, method = 'POST' } = {}) {
        const current = await context();
        const abort = new AbortController();
        const cancel = () => abort.abort();
        controller.signal.addEventListener('abort', cancel, { once: true });
        const expiry = setTimeout(cancel, timeout);
        const headers = { Accept: 'application/json', 'X-CSRF-TOKEN': current.csrf_token };
        let payload;
        if (file) {
            payload = new FormData();
            payload.set('owner', vault.owner);
            payload.set('client_version', String(attachment.version));
            payload.set('file', file, file.name);
        } else if (body) {
            headers['Content-Type'] = 'application/json';
            payload = JSON.stringify({ ...body, owner: vault.owner });
        }
        try {
            const response = await fetcher(`/reports/offline-api${path}`, { method, body: payload, headers, credentials: 'same-origin', cache: 'no-store', signal: abort.signal });
            live();
            let result;
            try { result = await response.json(); } catch { throw failure('INVALID_RESPONSE', { status: response.status }); }
            if (!response.ok) throw failure(response.status === 409 ? 'SYNC_CONFLICT' : [401, 403, 419].includes(response.status) ? 'AUTH_REQUIRED' : 'SYNC_FAILED', {
                status: response.status, server: result.data, retryAfter: response.headers.get('Retry-After'),
            });
            return result;
        } catch (reason) {
            if (stopped) throw failure('ABORTED');
            if (reason.code) throw reason;
            throw failure(abort.signal.aborted ? 'TIMEOUT' : 'NETWORK_ERROR');
        } finally {
            clearTimeout(expiry);
            controller.signal.removeEventListener('abort', cancel);
        }
    }

    function receipt(result, id, version) {
        const data = result?.data;
        if (!data || data.client_uuid !== id || data.client_version !== version || !UUID.test(data.report_uuid) || !Array.isArray(data.attachments) || typeof data.sync_complete !== 'boolean'
            || !['evidence_pending', 'synced', 'submitted'].includes(data.status)) throw failure('INVALID_RESPONSE');
        return data;
    }

    async function update(id, version, changes, revision) {
        live();
        const current = await vault.getMetadata(id);
        if (!current || current.version !== version) throw failure('VERSION_CONFLICT');
        if (current.sync?.lease?.holder && current.sync.lease.holder !== holder && current.sync.lease.expiresAt > now()) throw failure('SYNC_BUSY');
        const result = await vault.updateSync({ id, expectedVersion: version, expectedSyncRevision: revision ?? current.syncRevision, changes });
        changed();
        return result;
    }

    async function failJob(meta, reason, submitting = false) {
        if (stopped || reason.code === 'ABORTED') return;
        const attempts = (meta.sync?.attempts ?? 0) + 1;
        const retryable = !reason.status || reason.status === 408 || reason.status === 429 || reason.status >= 500;
        const state = submitting ? 'submission_pending' : reason.status === 409 ? 'conflict' : [401, 403, 419].includes(reason.status) ? 'authentication_required' : 'retry_required';
        try {
            await update(meta.id, meta.version, {
                state, attempts, retryable,
                nextRetryAt: !submitting && retryable && attempts < 5 ? now() + retryDelay(attempts - 1, reason.retryAfter, now()) : null,
                lastError: { code: reason.code || 'SYNC_FAILED', status: reason.status || 0 },
                ...(reason.status === 409 && reason.server ? { conflict: reason.server } : {}),
                lease: null,
            });
        } catch { /* A newer content revision or a locked vault must never be overwritten. */ }
    }

    async function withLease(id, action) {
        live();
        if (running.has(id)) throw failure('SYNC_BUSY');
        const perform = async () => {
            const meta = await vault.getMetadata(id);
            if (!meta) throw failure('DRAFT_NOT_FOUND');
            const lease = meta.sync?.lease;
            if (lease && lease.holder !== holder && lease.expiresAt > now()) throw failure('SYNC_BUSY');
            running.add(id);
            try {
                await update(id, meta.version, { lease: { holder, expiresAt: now() + 90_000 } }, meta.syncRevision);
                return await action(meta);
            } finally {
                running.delete(id);
                try {
                    const current = await vault.getMetadata(id);
                    if (current?.sync?.lease?.holder === holder) await update(id, meta.version, { lease: null }, current.syncRevision);
                } catch { /* Locked or edited elsewhere. */ }
            }
        };
        if (navigator.locks?.request) {
            return navigator.locks.request(`tu-offline:${vault.owner}:${id}`, { ifAvailable: true }, (lock) => {
                if (!lock) throw failure('SYNC_BUSY');
                return perform();
            });
        }
        return perform();
    }

    async function sync(id, { manual = true } = {}) {
        return withLease(id, async (meta) => {
            if (meta.sync?.submittedReceipt) return meta.sync.submittedReceipt;
            if (!meta.sync?.authorized || meta.sync.accountOwner !== vault.owner) throw failure('SYNC_NOT_AUTHORIZED');
            if (!manual && (!meta.sync.auto || meta.sync.state === 'conflict' || meta.sync.state === 'submission_pending')) return null;
            try {
                await context();
                const manifest = [];
                for (let index = 0; index < meta.files.length; index++) {
                    live();
                    const file = await vault.getFile(id, index);
                    const sha256 = await hash(file);
                    const old = meta.sync?.manifest?.find((entry) => entry.sha256 === sha256 && entry.name === file.name && !manifest.some((used) => used.id === entry.id));
                    manifest.push({ id: old?.id || crypto.randomUUID(), name: file.name, type: file.type, size: file.size, sha256, lastModified: file.lastModified });
                }
                await update(id, meta.version, { state: 'synchronizing', manifest, preparedVersion: meta.version, lastError: null, lease: { holder, expiresAt: now() + 90_000 } });
                let data = receipt(await request('/drafts/sync', { body: {
                    client_uuid: id, client_version: meta.version, expected_server_version: meta.sync?.serverVersion ?? null,
                    payload: meta.payload, attachments: manifest.map(({ lastModified, ...entry }) => entry), sync_authorized: true,
                } }), id, meta.version);
                await update(id, meta.version, { serverVersion: data.client_version, reportUuid: data.report_uuid });
                for (let index = 0; index < manifest.length; index++) {
                    live();
                    if (data.attachments.find((entry) => entry.id === manifest[index].id)?.uploaded) continue;
                    await update(id, meta.version, { lease: { holder, expiresAt: now() + 90_000 } });
                    const file = await vault.getFile(id, index);
                    data = receipt(await request(`/drafts/${id}/attachments/${manifest[index].id}`, { file, attachment: { version: meta.version } }), id, meta.version);
                }
                if (!data.sync_complete && data.status !== 'submitted') throw failure('INCOMPLETE_SYNC');
                await context();
                await update(id, meta.version, {
                    state: data.status === 'submitted' ? 'submitted' : 'synchronized', serverVersion: data.client_version,
                    syncedVersion: meta.version, reportUuid: data.report_uuid, attempts: 0, nextRetryAt: null,
                    lastError: null, conflict: null, lease: null,
                    ...(data.status === 'submitted' ? { submittedReceipt: data } : {}),
                });
                return data;
            } catch (reason) {
                await failJob(meta, reason);
                throw reason;
            }
        });
    }

    async function authorize(id, { automatic = false } = {}) {
        await context();
        const meta = await vault.getMetadata(id);
        if (!meta || meta.sync?.submittedReceipt) throw failure('SYNC_NOT_AUTHORIZED');
        await update(id, meta.version, { authorized: true, accountOwner: vault.owner, auto: automatic, state: 'pending', attempts: 0, nextRetryAt: null, lastError: null }, meta.syncRevision);
    }

    async function submit(id, { confirmed = false } = {}) {
        if (!confirmed) throw failure('CONFIRM_SUBMISSION');
        return withLease(id, async (meta) => {
            if (meta.sync?.submittedReceipt) return meta.sync.submittedReceipt;
            if (!meta.sync?.authorized || meta.sync.accountOwner !== vault.owner || meta.sync.syncedVersion !== meta.version || !['synchronized', 'submission_pending'].includes(meta.sync.state)) throw failure('SYNC_FIRST');
            try {
                await context();
                await update(id, meta.version, { state: 'submission_pending', submission: { version: meta.version } });
                const data = receipt(await request(`/drafts/${id}/submit`, { body: { client_version: meta.version, confirmed: true } }), id, meta.version);
                if (data.status !== 'submitted' || typeof data.reference !== 'string' || !data.reference) throw failure('INVALID_RESPONSE');
                await context();
                await update(id, meta.version, { state: 'submitted', submittedReceipt: data, lastError: null, nextRetryAt: null, lease: null });
                return data;
            } catch (reason) {
                await failJob(meta, reason, true);
                throw reason;
            }
        });
    }

    async function tick() {
        if (stopped || !accountOwner(vault.owner) || navigator.onLine === false || running.size) return;
        try {
            const drafts = await vault.list();
            for (const draft of drafts) {
                const job = draft.sync;
                if (!job?.authorized || !job.auto || job.accountOwner !== vault.owner || (job.attempts ?? 0) >= 5) continue;
                if (job.state === 'pending' || (job.state === 'synchronizing' && (!job.lease || job.lease.expiresAt <= now())) || (job.state === 'retry_required' && job.retryable && job.nextRetryAt <= now())) {
                    await sync(draft.id, { manual: false }).catch(() => {});
                    break;
                }
            }
        } catch { /* Locked vaults pause all foreground work. */ }
    }
    const online = () => { void tick(); };
    window.addEventListener('online', online);
    timer = setInterval(online, 2500);
    return Object.freeze({ authorize, sync, submit, context, tick,
        stop() { stopped = true; controller.abort(); clearInterval(timer); window.removeEventListener('online', online); },
        get busy() { return running.size > 0; },
    });
}
