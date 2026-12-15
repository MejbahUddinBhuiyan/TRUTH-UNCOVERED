// The schema and cryptographic format have independent versions. Existing v1
// ciphertext must continue to use the exact same authenticated context.
const DB_NAME = 'truth-uncovered-offline';
const DB_VERSION = 2;
const CRYPTO_VERSION = 1;
const ITERATIONS = 600_000;
const encoder = new TextEncoder();
const decoder = new TextDecoder('utf-8', { fatal: true });
const MiB = 1024 * 1024;
const MAX_TOTAL = 32 * MiB;
const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i;
const ACCOUNT = /^[1-9]\d{0,63}$/;
const transactions = new WeakMap();
const FILE_LIMITS = {
    'image/jpeg': 10 * MiB,
    'image/png': 10 * MiB,
    'image/webp': 10 * MiB,
    'application/pdf': 20 * MiB,
    'video/mp4': 32 * MiB,
    'video/webm': 32 * MiB,
    'video/quicktime': 32 * MiB,
};
const FIELDS = [
    'title', 'description', 'category', 'incident_date', 'incident_time',
    'division', 'district', 'upazila_or_location', 'institution_id',
    'institution_name', 'identity_preference',
];
const SYNC_STATES = new Set(['local_only', 'pending', 'synchronizing', 'synchronized',
    'retry_required', 'conflict', 'authentication_required', 'submission_pending', 'submitted']);

function error(code) {
    return Object.assign(new Error(code), { code });
}

export function isGuestOwner(owner) {
    return typeof owner === 'string' && owner.startsWith('guest:') && UUID.test(owner.slice(6));
}

function validOwner(owner) {
    return typeof owner === 'string' && (ACCOUNT.test(owner) || isGuestOwner(owner));
}

function supported() {
    if (!globalThis.isSecureContext || !globalThis.indexedDB || !globalThis.crypto?.subtle) {
        throw error('UNSUPPORTED_BROWSER');
    }
}

function validPassphrase(passphrase) {
    if (typeof passphrase !== 'string' || passphrase.length < 12 || passphrase.length > 256) {
        throw error('INVALID_PASSPHRASE');
    }
}

function openDatabase() {
    supported();
    return new Promise((resolve, reject) => {
        const request = indexedDB.open(DB_NAME, DB_VERSION);
        let cancelled = false;
        let migrationError;
        const timeout = setTimeout(() => { cancelled = true; reject(error('DATABASE_BLOCKED')); }, 6000);
        request.onupgradeneeded = () => {
            const db = request.result;
            // Add only missing stores. Never delete a user's database or records.
            try {
                if (!db.objectStoreNames.contains('vaults')) {
                    db.createObjectStore('vaults', { keyPath: 'owner' });
                }
                const drafts = db.objectStoreNames.contains('drafts')
                    ? request.transaction.objectStore('drafts')
                    : db.createObjectStore('drafts', { keyPath: ['owner', 'id'] });
                if (request.transaction.objectStore('vaults').keyPath !== 'owner'
                    || JSON.stringify(drafts.keyPath) !== JSON.stringify(['owner', 'id'])) {
                    throw error('DATABASE_SCHEMA');
                }
                if (!drafts.indexNames.contains('owner')) drafts.createIndex('owner', 'owner');
            } catch {
                migrationError = error('DATABASE_SCHEMA');
                request.transaction.abort();
            }
        };
        request.onsuccess = () => {
            clearTimeout(timeout);
            const db = request.result;
            if (cancelled) { db.close(); return; }
            transactions.set(db, new Set());
            db.onversionchange = () => db.close();
            resolve(db);
        };
        request.onerror = () => { clearTimeout(timeout); reject(migrationError || request.error); };
        request.onblocked = () => { clearTimeout(timeout); cancelled = true; reject(error('DATABASE_BLOCKED')); };
    });
}

function transaction(db, name, mode, action) {
    return new Promise((resolve, reject) => {
        const tx = db.transaction(name, mode);
        const active = transactions.get(db);
        active?.add(tx);
        let result;
        let failure;
        const fail = (reason) => {
            failure = reason;
            try { tx.abort(); } catch { /* A completed transaction cannot be aborted. */ }
        };
        tx.oncomplete = () => { active?.delete(tx); resolve(result); };
        tx.onabort = () => {
            active?.delete(tx);
            reject(failure || tx.error || error('STORAGE_ERROR'));
        };
        try {
            action(tx.objectStore(name), (value) => { result = value; }, fail);
        } catch (reason) {
            fail(reason);
        }
    });
}

function read(db, store, key) {
    return transaction(db, store, 'readonly', (table, done) => {
        const request = table.get(key);
        request.onsuccess = () => done(request.result);
    });
}

async function deriveKey(passphrase, salt) {
    const material = await crypto.subtle.importKey('raw', encoder.encode(passphrase), 'PBKDF2', false, ['deriveKey']);
    return crypto.subtle.deriveKey(
        { name: 'PBKDF2', hash: 'SHA-256', salt, iterations: ITERATIONS },
        material, { name: 'AES-GCM', length: 256 }, false, ['encrypt', 'decrypt'],
    );
}

function aad(...parts) {
    return encoder.encode(JSON.stringify([DB_NAME, CRYPTO_VERSION, ...parts]));
}

async function encrypt(key, bytes, context) {
    const iv = crypto.getRandomValues(new Uint8Array(12));
    const ciphertext = await crypto.subtle.encrypt({ name: 'AES-GCM', iv, additionalData: context }, key, bytes);
    return { iv, ciphertext };
}

async function decrypt(key, envelope, context) {
    if (!envelope || !(envelope.iv instanceof Uint8Array) || envelope.iv.byteLength !== 12
        || !(envelope.ciphertext instanceof ArrayBuffer)) {
        throw error('CORRUPT_DRAFT');
    }
    return crypto.subtle.decrypt({ name: 'AES-GCM', iv: envelope.iv, additionalData: context }, key, envelope.ciphertext);
}

function cleanPayload(payload) {
    if (!payload || typeof payload !== 'object' || Array.isArray(payload)) throw error('INVALID_PAYLOAD');
    const result = {};
    for (const field of FIELDS) {
        if (!Object.hasOwn(payload, field)) continue;
        const value = payload[field];
        if (typeof value !== 'string' || value.length > 10_000) throw error('INVALID_PAYLOAD');
        result[field] = value;
    }
    return result;
}

function validateFiles(files) {
    if (!Array.isArray(files) || files.length > 20) throw error('ATTACHMENT_LIMIT');
    let total = 0;
    for (const file of files) {
        if (!(file instanceof File) || !Object.hasOwn(FILE_LIMITS, file.type)) throw error('INVALID_FILE_TYPE');
        if (file.size === 0 || file.size > FILE_LIMITS[file.type]) throw error('INVALID_FILE_SIZE');
        total += file.size;
    }
    if (total > MAX_TOTAL) throw error('ATTACHMENT_LIMIT');
}

function validVersion(version, minimum = 0) {
    if (!Number.isSafeInteger(version) || version < minimum || version >= Number.MAX_SAFE_INTEGER) {
        throw error('INVALID_VERSION');
    }
}

function validId(id) {
    if (typeof id !== 'string' || !UUID.test(id)) throw error('INVALID_ID');
}

function syncRevision(record) {
    const revision = record?.syncRevision ?? 0;
    validVersion(revision);
    return revision;
}

function defaultSync() {
    return { state: 'local_only', authorized: false, auto: false, attempts: 0, nextRetryAt: null };
}

// Queue fields are encrypted, JSON-only, and may never carry browser credentials
// or encryption material. No unencrypted report payload is put into a queue store.
function cleanSync(value) {
    const forbidden = /^(?:passphrase|password|password_confirmation|csrf|csrfToken|_token|accessToken|refreshToken|authToken|token|encryptionKey|cryptoKey|secretKey|session|cookie|authorizationHeader)$/i;
    function visit(item, depth = 0) {
        if (depth > 16) throw error('INVALID_SYNC');
        if (item === null || typeof item === 'boolean' || typeof item === 'string') return;
        if (typeof item === 'number' && Number.isFinite(item)) return;
        if (!item || typeof item !== 'object' || (!Array.isArray(item) && Object.getPrototypeOf(item) !== Object.prototype)) {
            throw error('INVALID_SYNC');
        }
        for (const [key, child] of Object.entries(item)) {
            if (forbidden.test(key) || ['__proto__', 'constructor', 'prototype'].includes(key)) throw error('INVALID_SYNC');
            visit(child, depth + 1);
        }
    }
    if (!value || typeof value !== 'object' || Array.isArray(value)) throw error('INVALID_SYNC');
    if (value.state !== undefined && !SYNC_STATES.has(value.state)) throw error('INVALID_SYNC');
    visit(value);
    const text = JSON.stringify(value);
    if (encoder.encode(text).byteLength > 48 * MiB) throw error('INVALID_SYNC');
    return JSON.parse(text);
}

function change(db, owner, id, expectedVersion, replacement, expectedSyncRevision) {
    return transaction(db, 'drafts', 'readwrite', (store, done, fail) => {
        const request = store.get([owner, id]);
        request.onsuccess = () => {
            try {
                const current = request.result;
                if ((current?.version ?? 0) !== expectedVersion) return fail(error('VERSION_CONFLICT'));
                if (expectedSyncRevision !== undefined && syncRevision(current) !== expectedSyncRevision) {
                    return fail(error('SYNC_CONFLICT'));
                }
                if (replacement) store.put(replacement);
                else store.delete([owner, id]);
                done(true);
            } catch (reason) {
                fail(reason);
            }
        };
    });
}

export async function vaultExists(ownerId) {
    const owner = String(ownerId);
    if (!validOwner(owner)) throw error('INVALID_OWNER');
    const db = await openDatabase();
    try { return Boolean(await read(db, 'vaults', owner)); }
    finally { db.close(); }
}

export async function listGuestVaults() {
    const db = await openDatabase();
    try {
        const owners = await transaction(db, 'vaults', 'readonly', (store, done) => {
            const request = store.getAllKeys();
            request.onsuccess = () => done(request.result);
        });
        return owners.filter(isGuestOwner).sort();
    } finally { db.close(); }
}

export async function createGuestVault(passphrase, confirmation) {
    validPassphrase(passphrase);
    if (new Set(passphrase).size < 4) throw error('WEAK_PASSPHRASE');
    if (passphrase !== confirmation) throw error('PASSPHRASE_MISMATCH');
    supported();
    return unlockVault(`guest:${crypto.randomUUID()}`, passphrase);
}

export async function draftFingerprint(draft) {
    validId(draft.id);
    validVersion(draft.version, 1);
    if (!Number.isFinite(Date.parse(draft.createdAt)) || !Number.isFinite(Date.parse(draft.updatedAt))) {
        throw error('INVALID_PAYLOAD');
    }
    const payload = cleanPayload(draft.payload);
    validateFiles(draft.files);
    const files = [];
    for (const file of draft.files) {
        const digest = new Uint8Array(await crypto.subtle.digest('SHA-256', await file.arrayBuffer()));
        files.push({ name: file.name, type: file.type, size: file.size, lastModified: file.lastModified,
            sha256: Array.from(digest, (byte) => byte.toString(16).padStart(2, '0')).join('') });
    }
    const bytes = encoder.encode(JSON.stringify({ id: draft.id, version: draft.version, payload,
        createdAt: draft.createdAt, updatedAt: draft.updatedAt, files }));
    return Array.from(new Uint8Array(await crypto.subtle.digest('SHA-256', bytes)), (byte) => byte.toString(16).padStart(2, '0')).join('');
}

export async function unlockVault(ownerId, passphrase, { create = true } = {}) {
    const owner = String(ownerId);
    if (!validOwner(owner)) throw error('INVALID_OWNER');
    validPassphrase(passphrase);
    const db = await openDatabase();
    try {
        let vault = await read(db, 'vaults', owner);
        const context = aad('vault', owner);
        if (!vault) {
            if (!create) throw error('VAULT_NOT_FOUND');
            const salt = crypto.getRandomValues(new Uint8Array(16));
            const candidateKey = await deriveKey(passphrase, salt);
            const verifier = await encrypt(candidateKey, encoder.encode('TU-vault-v1'), context);
            try {
                await transaction(db, 'vaults', 'readwrite', (store) => store.add({ owner, salt, verifier }));
            } catch (reason) {
                if (reason.name !== 'ConstraintError') throw reason;
            }
            vault = await read(db, 'vaults', owner);
        }
        let key;
        try {
            if (!(vault.salt instanceof Uint8Array) || vault.salt.byteLength !== 16) throw error('UNLOCK_FAILED');
            key = await deriveKey(passphrase, vault.salt);
            if (decoder.decode(await decrypt(key, vault.verifier, context)) !== 'TU-vault-v1') throw error('UNLOCK_FAILED');
        } catch { throw error('UNLOCK_FAILED'); }

        function requireKey() {
            if (!key) throw error('VAULT_LOCKED');
            return key;
        }

        async function metadata(record, activeKey) {
            try {
                validId(record.id);
                validVersion(record.version, 1);
                const details = JSON.parse(decoder.decode(await decrypt(activeKey, record.data, aad('draft', owner, record.id, record.version))));
                if (!details || typeof details !== 'object' || !Array.isArray(details.files) || !Array.isArray(record.attachments)
                    || details.files.length !== record.attachments.length || details.files.length > 20
                    || !Number.isFinite(Date.parse(details.createdAt)) || !Number.isFinite(Date.parse(details.updatedAt))) {
                    throw error('CORRUPT_DRAFT');
                }
                if (details.syncFormat !== undefined && details.syncFormat !== 1) throw error('CORRUPT_DRAFT');
                if (details.syncFormat === 1 && (!record.syncData || !Object.hasOwn(record, 'syncRevision'))) {
                    throw error('CORRUPT_DRAFT');
                }
                details.payload = cleanPayload(details.payload);
                for (const info of details.files) {
                    if (!info || typeof info.name !== 'string' || typeof info.type !== 'string' || !Object.hasOwn(FILE_LIMITS, info.type)
                        || !Number.isSafeInteger(info.size) || info.size < 1 || info.size > FILE_LIMITS[info.type]
                        || !Number.isFinite(info.lastModified)) throw error('CORRUPT_DRAFT');
                }
                let sync = defaultSync();
                const revision = syncRevision(record);
                if (record.syncData) {
                    sync = cleanSync(JSON.parse(decoder.decode(await decrypt(activeKey, record.syncData, aad('sync', owner, record.id, record.version, revision)))));
                }
                return { payload: details.payload, createdAt: details.createdAt, updatedAt: details.updatedAt,
                    files: details.files, sync, syncRevision: revision };
            } catch (reason) {
                if (reason.code === 'VAULT_LOCKED') throw reason;
                throw error('CORRUPT_DRAFT');
            }
        }

        async function fileFor(record, details, index, activeKey) {
            if (!Number.isInteger(index) || index < 0 || index >= details.files.length) throw error('INVALID_FILE_INDEX');
            const info = details.files[index];
            try {
                const bytes = await decrypt(activeKey, record.attachments[index], aad('file', owner, record.id, record.version, index));
                if (bytes.byteLength !== info.size) throw error('CORRUPT_DRAFT');
                return new File([bytes], info.name, { type: info.type, lastModified: info.lastModified });
            } catch { throw error('CORRUPT_DRAFT'); }
        }

        async function recordAndMetadata(id) {
            const activeKey = requireKey();
            validId(id);
            const record = await read(db, 'drafts', [owner, id]);
            if (!record) return null;
            const details = await metadata(record, activeKey);
            requireKey();
            return { record, details, activeKey };
        }

        async function completeDraft(id) {
            const found = await recordAndMetadata(id);
            if (!found) return null;
            const { record, details, activeKey } = found;
            const files = [];
            for (let index = 0; index < details.files.length; index++) {
                files.push(await fileFor(record, details, index, activeKey));
            }
            requireKey();
            return { id, version: record.version, ...details, files };
        }

        async function encryptedRecord({ id, version, payload, files, createdAt, updatedAt, sync, revision }, activeKey) {
            const details = { payload, createdAt, updatedAt, syncFormat: 1,
                files: files.map((file) => ({ name: file.name, type: file.type, size: file.size, lastModified: file.lastModified })) };
            const data = await encrypt(activeKey, encoder.encode(JSON.stringify(details)), aad('draft', owner, id, version));
            const attachments = [];
            for (const [index, file] of files.entries()) {
                attachments.push(await encrypt(activeKey, await file.arrayBuffer(), aad('file', owner, id, version, index)));
            }
            const syncData = await encrypt(activeKey, encoder.encode(JSON.stringify(cleanSync(sync))), aad('sync', owner, id, version, revision));
            requireKey();
            return { owner, id, version, data, attachments, syncRevision: revision, syncData };
        }

        return Object.freeze({
            owner,
            get locked() { return !key; },
            lock() {
                key = null;
                for (const tx of transactions.get(db) ?? []) {
                    try { tx.abort(); } catch { /* It may already have committed. */ }
                }
                db.close();
            },
            async save({ id, expectedVersion = 0, payload, files = [] }) {
                const activeKey = requireKey();
                validVersion(expectedVersion);
                if (id === undefined) {
                    if (expectedVersion !== 0) throw error('INVALID_VERSION');
                    id = crypto.randomUUID();
                } else validId(id);
                const clean = cleanPayload(payload);
                validateFiles(files);
                const old = await read(db, 'drafts', [owner, id]);
                if ((old?.version ?? 0) !== expectedVersion) throw error('VERSION_CONFLICT');
                const previous = old ? await metadata(old, activeKey) : null;
                if (previous?.sync.state === 'submitted' || previous?.sync.submittedReceipt) throw error('SUBMITTED_DRAFT');
                const version = expectedVersion + 1;
                const now = new Date().toISOString();
                const sync = previous ? { ...previous.sync } : defaultSync();
                sync.state = sync.authorized ? 'pending' : 'local_only';
                sync.attempts = 0;
                sync.nextRetryAt = null;
                delete sync.lastError;
                const observed = syncRevision(old);
                const revision = old ? observed + 1 : 0;
                validVersion(revision);
                const record = await encryptedRecord({ id, version, payload: clean, files,
                    createdAt: previous?.createdAt ?? now, updatedAt: now, sync, revision }, activeKey);
                await change(db, owner, id, expectedVersion, record, observed);
                return { id, version };
            },
            async list() {
                const activeKey = requireKey();
                const records = await transaction(db, 'drafts', 'readonly', (store, done) => {
                    const request = store.index('owner').getAll(owner);
                    request.onsuccess = () => done(request.result);
                });
                const result = [];
                for (const record of records) {
                    result.push({ id: record.id, version: record.version, ...await metadata(record, activeKey) });
                }
                requireKey();
                return result.sort((a, b) => b.updatedAt.localeCompare(a.updatedAt));
            },
            get: completeDraft,
            async getMetadata(id) {
                const found = await recordAndMetadata(id);
                return found ? { id, version: found.record.version, ...found.details } : null;
            },
            async getFile(id, index, { expectedVersion } = {}) {
                const found = await recordAndMetadata(id);
                if (!found) return null;
                if (expectedVersion !== undefined && found.record.version !== expectedVersion) throw error('VERSION_CONFLICT');
                const file = await fileFor(found.record, found.details, index, found.activeKey);
                requireKey();
                return file;
            },
            async updateSync({ id, expectedVersion, expectedSyncRevision, changes }) {
                validVersion(expectedVersion, 1);
                const found = await recordAndMetadata(id);
                if (!found || found.record.version !== expectedVersion) throw error('VERSION_CONFLICT');
                const observed = found.details.syncRevision;
                if (expectedSyncRevision !== undefined && expectedSyncRevision !== observed) throw error('SYNC_CONFLICT');
                const update = cleanSync(changes);
                const current = found.details.sync;
                if (current.associatedTo && Object.hasOwn(update, 'associatedTo') && update.associatedTo !== current.associatedTo) {
                    throw error('ASSOCIATION_CONFLICT');
                }
                if (isGuestOwner(owner) && update.authorized === true) throw error('ACCOUNT_REQUIRED');
                if (update.accountOwner !== undefined && update.accountOwner !== owner) throw error('ACCOUNT_MISMATCH');
                const sync = cleanSync({ ...current, ...update });
                if ((current.state === 'submitted' || current.submittedReceipt)
                    && (sync.state !== 'submitted' || JSON.stringify(sync.submittedReceipt) !== JSON.stringify(current.submittedReceipt))) {
                    throw error('SUBMITTED_DRAFT');
                }
                const revision = observed + 1;
                validVersion(revision);
                const syncData = await encrypt(found.activeKey, encoder.encode(JSON.stringify(sync)), aad('sync', owner, id, expectedVersion, revision));
                // Bind queue presence inside authenticated report metadata, including
                // on the first explicit synchronization of a legacy v1 record.
                const data = await encrypt(found.activeKey, encoder.encode(JSON.stringify({
                    payload: found.details.payload, createdAt: found.details.createdAt,
                    updatedAt: found.details.updatedAt, files: found.details.files, syncFormat: 1,
                })), aad('draft', owner, id, expectedVersion));
                requireKey();
                await change(db, owner, id, expectedVersion, { ...found.record, data, syncRevision: revision, syncData }, observed);
                return { id, version: expectedVersion, sync, syncRevision: revision };
            },
            async remove(id, expectedVersion) {
                requireKey();
                validId(id);
                validVersion(expectedVersion, 1);
                // This removes encrypted local data only, never a server report.
                await change(db, owner, id, expectedVersion, null);
            },
            async importDraft(draft, { sourceOwner } = {}) {
                const activeKey = requireKey();
                if (!validOwner(sourceOwner) || sourceOwner === owner) throw error('INVALID_OWNER');
                const expectedFingerprint = await draftFingerprint(draft);
                const existing = await completeDraft(draft.id);
                if (existing) {
                    if (await draftFingerprint(existing) !== expectedFingerprint) throw error('ASSOCIATION_CONFLICT');
                    return { id: draft.id, version: draft.version, imported: false };
                }
                const sync = { ...defaultSync(), associatedFrom: sourceOwner, associatedAt: new Date().toISOString(),
                    ...(ACCOUNT.test(owner) ? { accountOwner: owner } : {}) };
                const record = await encryptedRecord({ id: draft.id, version: draft.version, payload: cleanPayload(draft.payload),
                    files: draft.files, createdAt: draft.createdAt, updatedAt: draft.updatedAt, sync, revision: 0 }, activeKey);
                try {
                    await change(db, owner, draft.id, 0, record, 0);
                } catch (reason) {
                    if (!['VERSION_CONFLICT', 'SYNC_CONFLICT'].includes(reason.code)) throw reason;
                    const raced = await completeDraft(draft.id);
                    if (!raced || await draftFingerprint(raced) !== expectedFingerprint) throw error('ASSOCIATION_CONFLICT');
                    return { id: draft.id, version: draft.version, imported: false };
                }
                const persisted = await completeDraft(draft.id);
                if (!persisted || await draftFingerprint(persisted) !== expectedFingerprint) throw error('ASSOCIATION_FAILED');
                return { id: draft.id, version: draft.version, imported: true };
            },
        });
    } catch (reason) {
        db.close();
        throw reason;
    }
}
