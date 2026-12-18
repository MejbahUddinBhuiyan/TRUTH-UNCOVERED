// A separate additive database: legacy passphrase-encrypted stores are never changed.
const DATABASE = 'truth-uncovered-simple-offline';
const encoder = new TextEncoder();
const decoder = new TextDecoder('utf-8', { fatal: true });
const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i;
const FIELDS = ['title', 'description', 'category', 'bribe_amount', 'incident_date', 'incident_time', 'division', 'district', 'upazila_or_location', 'institution_id', 'institution_name', 'identity_preference'];
const MiB = 1024 * 1024;
const STORAGE_TIMEOUT = 8000;
const ACCOUNT_ID = /^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i;
const LIMITS = { 'image/jpeg': 10 * MiB, 'image/png': 10 * MiB, 'image/webp': 10 * MiB, 'application/pdf': 20 * MiB, 'video/mp4': 32 * MiB, 'video/webm': 32 * MiB, 'video/quicktime': 32 * MiB };
export const failure = (code, extra = {}) => Object.assign(new Error(code), { code, ...extra });
export const normalizeEmail = (value) => String(value || '').trim().toLowerCase();
export const base64 = (value) => {
    let result = '';
    const bytes = new Uint8Array(value);
    for (let offset = 0; offset < bytes.length; offset += 8192) result += String.fromCharCode(...bytes.subarray(offset, offset + 8192));
    return btoa(result);
};
export const unbase64 = (value) => Uint8Array.from(atob(value), (character) => character.charCodeAt(0));
export const digest = async (bytes) => Array.from(new Uint8Array(await crypto.subtle.digest('SHA-256', bytes)), (byte) => byte.toString(16).padStart(2, '0')).join('');

function open() {
    if (!isSecureContext || !globalThis.crypto?.subtle || !globalThis.indexedDB) throw failure('UNSUPPORTED_BROWSER');
    return new Promise((resolve, reject) => {
        let request;
        let settled = false;
        const finish = (error, db) => {
            if (settled) { db?.close(); return; }
            settled = true;
            clearTimeout(timer);
            if (error) reject(error); else resolve(db);
        };
        const timer = setTimeout(() => finish(failure('STORAGE_ERROR')), STORAGE_TIMEOUT);
        try { request = indexedDB.open(DATABASE, 1); }
        catch { finish(failure('STORAGE_ERROR')); return; }
        request.onupgradeneeded = () => {
            for (const name of ['config', 'workspaces', 'reports', 'leases']) request.result.createObjectStore(name, { keyPath: 'id' });
        };
        request.onsuccess = () => {
            request.result.onversionchange = () => request.result.close();
            finish(null, request.result);
        };
        request.onerror = () => finish(failure('STORAGE_ERROR'));
        request.onblocked = () => finish(failure('DATABASE_BLOCKED'));
    });
}

async function transaction(name, mode, action) {
    const db = await open();
    try {
        return await new Promise((resolve, reject) => {
            const tx = db.transaction(name, mode);
            let result;
            let reason;
            let settled = false;
            const finish = (error) => {
                if (settled) return;
                settled = true;
                clearTimeout(timer);
                if (error) reject(error); else resolve(result);
            };
            const timer = setTimeout(() => {
                reason = failure('STORAGE_ERROR');
                try { tx.abort(); } catch { /* An inactive transaction may not emit abort. */ }
                finish(reason);
            }, STORAGE_TIMEOUT);
            tx.oncomplete = () => finish();
            tx.onabort = tx.onerror = () => finish(reason || failure('STORAGE_ERROR'));
            const fail = (error) => { reason = error; try { tx.abort(); } catch { finish(error); } };
            try { action(tx.objectStore(name), (value) => { result = value; }, fail); }
            catch (error) { fail(error); }
        });
    } finally { db.close(); }
}
const read = (name, id) => transaction(name, 'readonly', (store, done) => { const request = store.get(id); request.onsuccess = () => done(request.result); });
const all = (name) => transaction(name, 'readonly', (store, done) => { const request = store.getAll(); request.onsuccess = () => done(request.result); });
const put = (name, value) => transaction(name, 'readwrite', (store) => store.put(value));

function usableEnrollment(value) {
    const issued = Date.parse(value?.issued_at);
    const expires = Date.parse(value?.expires_at);
    return value?.envelope_version === 3 && ACCOUNT_ID.test(value.account_id)
        && typeof value.enrollment_proof === 'string' && value.enrollment_proof.length <= 4096
        && typeof value.public_key === 'string' && /^[a-f0-9]{64}$/.test(value.key_id)
        && /^[a-f0-9]{64}$/.test(value.emailHash) && Number.isFinite(issued) && issued <= Date.now() + 60_000
        && Number.isFinite(expires) && expires > Date.now() && expires > issued;
}

/** This public, write-only capability never supplies a session or a decryption key. */
export async function deviceEnrollment(email = null) {
    const emailHash = email === null ? null : await digest(encoder.encode(normalizeEmail(email)));
    const values = (await all('config')).filter((value) => value.id === 'device-enrollment' || String(value.id).startsWith('device-enrollment:'));
    values.sort((a, b) => Number(b.id === 'device-enrollment') - Number(a.id === 'device-enrollment'));
    return values.find((value) => usableEnrollment(value) && (emailHash === null || value.emailHash === emailHash)) || null;
}

export async function forgetDeviceEnrollment({ accountId = null, disable = true } = {}) {
    await transaction('config', 'readwrite', (store) => {
        const request = store.openCursor();
        request.onsuccess = () => {
            const cursor = request.result;
            if (!cursor) return;
            if ((cursor.key === 'device-enrollment' || String(cursor.key).startsWith('device-enrollment:'))
                && (!accountId || cursor.value.account_id === accountId)) cursor.delete();
            cursor.continue();
        };
        if (disable) store.put({ id: 'enrollment-disabled', value: true });
    });
}

/** Only the authenticated, CSRF-protected server endpoint can issue enrollment. */
export async function enrollDevice(account, { explicit = false } = {}) {
    if (!account?.reachable || account.role !== 'citizen' || !ACCOUNT_ID.test(account.account_id)
        || account.offline_status === 'revoked') throw failure('AUTH_REQUIRED');
    if (!explicit && (await read('config', 'enrollment-disabled'))?.value) return null;
    const cached = await deviceEnrollment(account.email);
    if (!explicit && cached?.account_id === account.account_id) return cached;
    const response = await fetch('/reports/offline-api/enrollment', {
        method: 'POST', credentials: 'same-origin', cache: 'no-store', signal: AbortSignal.timeout(20_000),
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': account.csrf_token },
    });
    if (!response.ok) throw failure([401, 403, 409, 419].includes(response.status) ? 'AUTH_REQUIRED' : 'SETUP_REQUIRED');
    const result = await response.json();
    const value = Object.fromEntries(['account_id', 'enrollment_proof', 'public_key', 'key_id', 'issued_at', 'expires_at', 'envelope_version']
        .map((field) => [field, result[field]]));
    value.emailHash = await digest(encoder.encode(normalizeEmail(account.email)));
    if (!usableEnrollment(value) || value.account_id !== account.account_id) throw failure('INVALID_RESPONSE');
    await importPublicKey(value.public_key);
    if (!explicit && (await read('config', 'enrollment-disabled'))?.value) return null;
    await transaction('config', 'readwrite', (store) => {
        // Retain prior accounts' write-only preparation without exposing their
        // records or replacing their identity when another account signs in.
        const previous = store.get('device-enrollment');
        previous.onsuccess = () => {
            if (previous.result?.account_id && previous.result.account_id !== value.account_id && previous.result.emailHash !== value.emailHash) {
                store.put({ ...previous.result, id: `device-enrollment:${previous.result.account_id}` });
            }
            store.delete(`device-enrollment:${value.account_id}`);
            store.put({ ...value, id: 'device-enrollment' });
        };
        const stale = store.openCursor();
        stale.onsuccess = () => {
            const cursor = stale.result;
            if (!cursor) return;
            if (String(cursor.key).startsWith('device-enrollment:') && cursor.value.emailHash === value.emailHash
                && cursor.value.account_id !== value.account_id) cursor.delete();
            cursor.continue();
        };
        store.delete('enrollment-disabled');
    });
    return value;
}

/** Count ciphertext only for the verified account; never enumerate another owner's records. */
export async function pendingCount(account) {
    if (!account?.reachable || account.role !== 'citizen' || !ACCOUNT_ID.test(account.account_id)) return null;
    const ids = new Set((await all('workspaces')).filter((entry) => entry.accountId === account.account_id).map((entry) => entry.id));
    return (await all('reports')).filter((record) => ids.has(record.workspaceId)).length;
}

/** Only a public encryption key is persisted. No content key or password is stored. */
export async function preparePublicKey() {
    const cached = await read('config', 'public-key');
    if (freshPublicKey(cached)) {
        try { await importPublicKey(cached.public_key); return cached; }
        catch { /* Replace only unusable public configuration after an online check. */ }
    }
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), 20_000);
    try {
        const response = await fetch('/reports/offline-api/public-key', { cache: 'no-store', credentials: 'omit', headers: { Accept: 'application/json' }, signal: controller.signal });
        if (!response.ok) throw failure('SETUP_REQUIRED');
        const value = await response.json();
        if (!freshPublicKey(value)) throw failure('SETUP_REQUIRED');
        await importPublicKey(value.public_key);
        await put('config', { id: 'public-key', ...value });
        return value;
    } finally { clearTimeout(timer); }
}

function freshPublicKey(value) {
    const expires = Date.parse(value?.expires_at);
    return typeof value?.public_key === 'string' && /^[a-f0-9]{64}$/.test(value.key_id)
        && Number.isFinite(expires) && expires > Date.now() && expires <= Date.now() + 25 * 60 * 60 * 1000;
}

async function importPublicKey(pem) {
    const der = unbase64(pem.replace(/-----[^-]+-----/g, '').replace(/\s/g, ''));
    // PHP 8.2 OpenSSL OAEP uses SHA-1. RSA4096 leaves room for the bound email.
    return crypto.subtle.importKey('spki', der, { name: 'RSA-OAEP', hash: 'SHA-1' }, false, ['encrypt']);
}

export async function workspaceHints(email, account = null) {
    const emailHash = await digest(encoder.encode(normalizeEmail(email)));
    return (await all('workspaces')).filter((entry) => entry && (account?.account_id && entry.accountId === account.account_id
        || entry.emailHash === emailHash && (!entry.accountId || entry.accountId === account?.account_id)));
}

export async function createWorkspace(email, account = null, { requireBound = false } = {}) {
    email = normalizeEmail(email);
    if (!email || email.length > 254) throw failure('INVALID_PAYLOAD');
    const id = crypto.randomUUID();
    const raw = crypto.getRandomValues(new Uint8Array(32));
    try {
        const key = await crypto.subtle.importKey('raw', raw, 'AES-GCM', false, ['encrypt', 'decrypt']);
        const meta = { id, schemaVersion: 2, accountId: null, emailHash: await digest(encoder.encode(email)), keyId: null, wrappedKey: null };
        const enrollment = await deviceEnrollment(email);
        if (account) {
            await sealIdentity(meta, raw, email, account, enrollment?.account_id === account.account_id ? enrollment : null);
        } else if (enrollment) {
            await sealEnrollment(meta, raw, enrollment);
        }
        if (requireBound && !meta.accountId) throw failure('SETUP_REQUIRED');
        await put('workspaces', meta);
        return handle(meta, key, email, meta.accountId ? null : raw.slice());
    } finally { raw.fill(0); }
}

async function sealEnrollment(meta, raw, enrollment) {
    const envelope = encoder.encode(JSON.stringify({ version: 3, workspace_id: meta.id, account_id: enrollment.account_id,
        secret: base64(raw), enrollment_hash: await digest(encoder.encode(enrollment.enrollment_proof)) }));
    const wrapped = await crypto.subtle.encrypt('RSA-OAEP', await importPublicKey(enrollment.public_key), envelope);
    Object.assign(meta, { accountId: enrollment.account_id, keyId: enrollment.key_id, wrappedKey: base64(wrapped), enrollmentProof: enrollment.enrollment_proof });
}

async function sealIdentity(meta, raw, email, account, enrollment = null) {
    if (!account?.reachable || account.role !== 'citizen' || !ACCOUNT_ID.test(account.account_id)
        || normalizeEmail(account.email) !== email) throw failure('AUTH_REQUIRED');
    if (enrollment) { await sealEnrollment(meta, raw, enrollment); return; }
    const publicKey = await preparePublicKey();
    const envelope = encoder.encode(JSON.stringify({ version: 2, workspace_id: meta.id, account_id: account.account_id, secret: base64(raw) }));
    const wrapped = await crypto.subtle.encrypt('RSA-OAEP', await importPublicKey(publicKey.public_key), envelope);
    Object.assign(meta, { accountId: account.account_id, keyId: publicKey.key_id, wrappedKey: base64(wrapped) });
}

export async function reopenWorkspace(meta, secret, email, account) {
    if (!UUID.test(meta.id) || meta.schemaVersion !== 2 || !ACCOUNT_ID.test(meta.accountId)
        || meta.accountId !== account?.account_id) throw failure('AUTH_REQUIRED');
    const raw = unbase64(secret);
    if (raw.length !== 32) throw failure('INVALID_RESPONSE');
    try { return handle(meta, await crypto.subtle.importKey('raw', raw, 'AES-GCM', false, ['encrypt', 'decrypt']), normalizeEmail(email)); }
    finally { raw.fill(0); }
}

function context(...parts) { return encoder.encode(JSON.stringify([DATABASE, 1, ...parts])); }
async function encrypt(key, bytes, aad) {
    const iv = crypto.getRandomValues(new Uint8Array(12));
    return { iv, ciphertext: await crypto.subtle.encrypt({ name: 'AES-GCM', iv, additionalData: aad }, key, bytes) };
}
async function decrypt(key, data, aad) {
    try { return await crypto.subtle.decrypt({ name: 'AES-GCM', iv: data.iv, additionalData: aad }, key, data.ciphertext); }
    catch { throw failure('CORRUPT_DRAFT'); }
}

function validate(payload, files) {
    if (!payload || !Array.isArray(files) || files.length > 20) throw failure('INVALID_PAYLOAD');
    let total = 0;
    for (const [key, value] of Object.entries(payload)) {
        if (key === 'bribe_amount' && value === null) continue;
        if (!FIELDS.includes(key) || typeof value !== 'string' || value.length > 10_000) throw failure('INVALID_PAYLOAD');
    }
    for (const file of files) {
        if (!(file instanceof File) || !Object.hasOwn(LIMITS, file.type)) throw failure('INVALID_FILE_TYPE');
        if (!file.size || file.size > LIMITS[file.type] || file.name.length > 160) throw failure('INVALID_FILE_SIZE');
        total += file.size;
    }
    if (total > 32 * MiB) throw failure('ATTACHMENT_LIMIT');
    if (!files.length && !Object.entries(payload).some(([field, value]) => !['identity_preference', 'incident_time'].includes(field) && typeof value === 'string' && value.trim())) throw failure('EMPTY_DRAFT');
}

function handle(meta, initialKey, email, provisionalSecret = null) {
    let key = initialKey;
    const editing = new Map();
    const editorId = crypto.randomUUID();
    const requireKey = () => { if (!key) throw failure('AUTH_REQUIRED'); return key; };
    async function decode(record) {
        requireKey();
        let value;
        try {
            value = JSON.parse(decoder.decode(await decrypt(requireKey(), record.data, context(meta.id, record.id, record.revision))));
            if (!value || typeof value.payload !== 'object' || !Array.isArray(value.files) || !Number.isInteger(value.version)) throw failure('CORRUPT_DRAFT');
        } catch (error) { if (error.code === 'AUTH_REQUIRED') throw error; throw failure('CORRUPT_DRAFT'); }
        requireKey();
        return { ...value, id: record.id, revision: record.revision, workspaceId: meta.id };
    }
    async function replace(id, revision, value, attachments) {
        const activeKey = requireKey();
        const data = await encrypt(activeKey, encoder.encode(JSON.stringify(value)), context(meta.id, id, revision + 1));
        requireKey();
        await transaction('reports', 'readwrite', (store, done, fail) => {
            const request = store.get(id);
            request.onsuccess = () => {
                if ((request.result?.revision ?? 0) !== revision || (request.result && request.result.workspaceId !== meta.id)) return fail(failure('VERSION_CONFLICT'));
                if (key !== activeKey) return fail(failure('AUTH_REQUIRED'));
                store.put({ id, workspaceId: meta.id, revision: revision + 1, data, attachments: attachments ?? request.result.attachments });
                done(true);
            };
        });
        return { ...value, id, revision: revision + 1, workspaceId: meta.id };
    }
    const api = {
        meta, email,
        lock() {
            key = null; provisionalSecret?.fill(0); provisionalSecret = null;
            for (const id of editing.keys()) void api.endEdit(id).catch(() => {});
        },
        async bindAccount(account) {
            requireKey();
            if (meta.accountId) {
                if (meta.accountId !== account?.account_id) throw failure('AUTH_REQUIRED');
                return;
            }
            // Older email-only envelopes are never silently upgraded or reassigned.
            if (meta.schemaVersion !== 2 || !provisionalSecret) throw failure('AUTH_REQUIRED');
            const next = { ...meta };
            await sealIdentity(next, provisionalSecret, email, account);
            requireKey();
            await put('workspaces', next);
            requireKey();
            Object.assign(meta, next);
            provisionalSecret.fill(0);
            provisionalSecret = null;
        },
        async list() {
            requireKey();
            const result = [];
            for (const record of await all('reports')) if (record?.workspaceId === meta.id) {
                try { result.push(await decode(record)); }
                catch (error) {
                    if (error.code !== 'CORRUPT_DRAFT') throw error;
                    // Keep the original ciphertext intact and expose only a safe placeholder.
                    result.push({ id: record.id, revision: record.revision, workspaceId: meta.id, corrupt: true,
                        payload: {}, files: [], state: 'corrupt', updatedAt: '', lastError: { code: 'CORRUPT_DRAFT' } });
                }
            }
            return result.sort((a, b) => String(b.updatedAt).localeCompare(String(a.updatedAt)));
        },
        async get(id) {
            const record = await read('reports', id);
            return record?.workspaceId === meta.id ? decode(record) : null;
        },
        async file(id, fileId) {
            const record = await read('reports', id);
            if (record?.workspaceId !== meta.id) throw failure('CORRUPT_DRAFT');
            const details = await decode(record);
            const info = details.files.find((entry) => entry.id === fileId);
            const attachment = record.attachments.find((entry) => entry.id === fileId);
            if (!info || !attachment) throw failure('CORRUPT_DRAFT');
            const bytes = await decrypt(requireKey(), attachment.data, context(meta.id, id, fileId));
            requireKey();
            return new File([bytes], info.name, { type: info.type, lastModified: info.lastModified });
        },
        async save({ id = crypto.randomUUID(), revision = 0, payload, files = [], queued = false }) {
            return withReportLease(id, async () => {
                validate(payload, files);
                const previous = revision ? await api.get(id) : null;
                if (revision && (!previous || previous.revision !== revision)) throw failure('VERSION_CONFLICT');
                if (previous?.queued || previous?.receipt) throw failure('VERSION_CONFLICT');
                const attachments = [];
                const manifest = [];
                for (const file of files) {
                    const bytes = await file.arrayBuffer();
                    const sha256 = await digest(bytes);
                    const old = previous?.files.find((entry) => entry.sha256 === sha256 && entry.name === file.name && entry.type === file.type && entry.size === file.size && !manifest.some((used) => used.id === entry.id));
                    const fileId = old?.id || crypto.randomUUID();
                    manifest.push({ id: fileId, name: file.name, type: file.type, size: file.size, sha256, lastModified: file.lastModified });
                    attachments.push({ id: fileId, data: await encrypt(requireKey(), bytes, context(meta.id, id, fileId)) });
                }
                if (previous?.serverVersion && previous.attachmentsMutable !== true
                    && (manifest.length !== previous.files.length || manifest.some((entry, index) => entry.id !== previous.files[index].id))) throw failure('ATTACHMENTS_FROZEN');
                const time = new Date().toISOString();
                const saved = await replace(id, revision, { payload: Object.fromEntries(FIELDS.filter((field) => Object.hasOwn(payload, field)).map((field) => [field, payload[field]])),
                    files: manifest, queued: Boolean(queued), version: (previous?.version ?? 0) + 1, serverVersion: previous?.serverVersion ?? null,
                    evidenceAccepted: previous?.evidenceAccepted ?? false, attachmentsMutable: previous?.attachmentsMutable ?? true,
                    state: 'pending', attempts: 0, nextRetryAt: 0, createdAt: previous?.createdAt || time, updatedAt: time }, attachments);
                // The content transaction is already durable. Lease cleanup failure
                // must not turn a successful save into a second newly-created draft.
                await api.endEdit(id).catch(() => {});
                return saved;
            });
        },
        async update(id, revision, changes) {
            return withReportLease(id, async () => {
                const current = await api.get(id);
                if (!current || current.revision !== revision) throw failure('VERSION_CONFLICT');
                // Internal sync metadata only; caller cannot change report ownership/content.
                const allowed = ['state', 'attempts', 'nextRetryAt', 'serverVersion', 'receipt', 'lastError', 'evidenceAccepted', 'attachmentsMutable'];
                if (Object.keys(changes).some((field) => !allowed.includes(field))) throw failure('INVALID_PAYLOAD');
                if (changes.receipt && await api.isEditing(id)) throw failure('VERSION_CONFLICT');
                const { id: ignored, revision: ignoredRevision, workspaceId: ignoredWorkspace, ...value } = current;
                return replace(id, revision, { ...value, ...changes });
            });
        },
        async beginEdit(id, revision) {
            return withReportLease(id, async () => {
                const current = await api.get(id);
                if (!current || current.revision !== revision || current.queued || current.receipt) throw failure('VERSION_CONFLICT');
                const renew = () => put('leases', { id: `edit:${id}:${editorId}`, holder: editorId, expiresAt: Date.now() + 90_000 });
                await renew();
                if (!editing.has(id)) editing.set(id, setInterval(() => { if (key) void renew().catch(() => {}); }, 25_000));
                return current;
            });
        },
        async isEditing(id) {
            return (await all('leases')).some((lease) => lease.id.startsWith(`edit:${id}:`) && lease.expiresAt > Date.now());
        },
        async endEdit(id) {
            clearInterval(editing.get(id));
            editing.delete(id);
            await transaction('leases', 'readwrite', (store) => {
                store.delete(`edit:${id}:${editorId}`);
            });
        },
        async editRejected(id, revision, authoritative = null) {
            return withReportLease(id, async () => {
                const current = await api.get(id);
                if (!current || current.revision !== revision || current.state !== 'failed' || current.lastError?.status !== 422 || current.receipt) throw failure('VERSION_CONFLICT');
                if (current.serverVersion && (!authoritative || authoritative.client_uuid !== id
                    || authoritative.client_version !== current.serverVersion || authoritative.status === 'submitted')) throw failure('VERSION_CONFLICT');
                const { id: ignored, revision: ignoredRevision, workspaceId: ignoredWorkspace, ...value } = current;
                // A validation rejection may be corrected; confirmation must be given again.
                return replace(id, revision, { ...value, queued: false, state: 'editing', nextRetryAt: 0,
                    evidenceAccepted: authoritative?.evidence_accepted ?? current.evidenceAccepted ?? false,
                    attachmentsMutable: authoritative?.attachments_mutable ?? !current.serverVersion });
            });
        },
        async reconcileServer(id, sentVersion, data, { conflict = false } = {}) {
            return withReportLease(id, async () => {
                const current = await api.get(id);
                if (!current) return null;
                if (data?.client_uuid !== id || !Number.isInteger(data.client_version) || !Array.isArray(data.attachments)) throw failure('INVALID_RESPONSE');
                const { id: ignored, revision: ignoredRevision, workspaceId: ignoredWorkspace, ...value } = current;
                const newer = current.version !== sentVersion;
                const submitted = data.status === 'submitted';
                const changes = { serverVersion: data.client_version, evidenceAccepted: data.evidence_accepted === true || data.attachments.some((item) => item.uploaded),
                    attachmentsMutable: data.attachments_mutable === true };
                if (conflict) {
                    // Keep local changes, rebase only protocol metadata, and require fresh confirmation.
                    Object.assign(changes, { version: Math.max(current.version, data.client_version) + 1, queued: false,
                        state: 'editing', lastError: { code: submitted ? 'ALREADY_SUBMITTED' : 'VERSION_CONFLICT', status: 409 }, nextRetryAt: 0 });
                } else if (newer) {
                    // An acknowledgement for v1 cannot acknowledge or replace locally saved v2.
                    Object.assign(changes, { receipt: null, state: current.state === 'editing' ? 'editing' : 'pending' });
                }
                return replace(id, current.revision, { ...value, ...changes });
            });
        },
        async acknowledge(id, revision) {
            return withReportLease(id, async () => {
                requireKey();
                if (await api.isEditing(id)) throw failure('VERSION_CONFLICT');
                await transaction('reports', 'readwrite', (store, done, fail) => {
                    const request = store.get(id);
                    request.onsuccess = () => {
                        if (request.result?.workspaceId !== meta.id || request.result.revision !== revision) return fail(failure('VERSION_CONFLICT'));
                        if (!key) return fail(failure('AUTH_REQUIRED'));
                        store.delete(id);
                        done(true);
                    };
                });
            });
        },
    };
    return Object.freeze(api);
}

/** Atomic IndexedDB lease also covers browsers without Web Locks. */
export async function withReportLease(id, action, { wait = true } = {}) {
    const holder = crypto.randomUUID();
    const claim = () => transaction('leases', 'readwrite', (store, done) => {
        const request = store.get(id);
        request.onsuccess = () => {
            const lease = request.result;
            if (lease && lease.holder !== holder && lease.expiresAt > Date.now()) return done(false);
            store.put({ id, holder, expiresAt: Date.now() + 90_000 });
            done(true);
        };
    });
    const perform = async () => {
        const deadline = Date.now() + STORAGE_TIMEOUT;
        while (!await claim()) {
            if (!wait) return;
            if (Date.now() >= deadline) throw failure('VERSION_CONFLICT');
            await new Promise((resolve) => setTimeout(resolve, 100));
        }
        const renewal = setInterval(() => { void claim().catch(() => {}); }, 25_000);
        try { return await action(); }
        finally {
            clearInterval(renewal);
            await transaction('leases', 'readwrite', (store) => {
                const request = store.get(id);
                request.onsuccess = () => { if (request.result?.holder === holder) store.delete(id); };
            }).catch(() => {});
        }
    };
    if (navigator.locks?.request) return navigator.locks.request(`tu-simple:${id}`, wait ? {} : { ifAvailable: true }, (lock) => lock ? perform() : undefined);
    return perform();
}

export async function hasLegacyData() {
    // indexedDB.databases is optional: never create/open the legacy database just to inspect.
    if (!globalThis.indexedDB?.databases) return false;
    let databases;
    let timer;
    try {
        databases = await Promise.race([indexedDB.databases(), new Promise((resolve) => { timer = setTimeout(() => resolve([]), 1000); })]);
    } catch { return false; }
    finally { clearTimeout(timer); }
    if (!Array.isArray(databases) || !databases.some((entry) => entry.name === 'truth-uncovered-offline')) return false;
    return new Promise((resolve) => {
        let settled = false;
        const finish = (value) => { if (!settled) { settled = true; clearTimeout(timer); resolve(value); } };
        const timer = setTimeout(() => finish(false), 1000);
        let request;
        try { request = indexedDB.open('truth-uncovered-offline'); }
        catch { finish(false); return; }
        request.onerror = request.onblocked = () => finish(false);
        request.onupgradeneeded = () => { request.transaction.abort(); finish(false); };
        request.onsuccess = () => {
            const db = request.result;
            if (settled || !db.objectStoreNames.contains('vaults')) { db.close(); finish(false); return; }
            const tx = db.transaction('vaults');
            const count = tx.objectStore('vaults').count();
            count.onsuccess = () => { db.close(); finish(count.result > 0); };
            count.onerror = () => { db.close(); finish(false); };
        };
    });
}
