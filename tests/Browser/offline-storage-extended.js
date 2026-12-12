import { createGuestVault, draftFingerprint, isGuestOwner, listGuestVaults, unlockVault, vaultExists } from '../../resources/js/offline/storage.js';
import { associateDrafts } from '../../resources/js/offline/association.js';

// Seed the old format before the production storage module first opens the DB.
// The harness runner uses a fresh isolated context; existing databases are never
// deleted or downgraded to make this migration test pass.
export async function prepareLegacyV1Fixture({ owner, passphrase }) {
    const db = await new Promise((resolve, reject) => {
        const request = indexedDB.open('truth-uncovered-offline');
        request.onupgradeneeded = () => {
            const database = request.result;
            database.createObjectStore('vaults', { keyPath: 'owner' });
            const drafts = database.createObjectStore('drafts', { keyPath: ['owner', 'id'] });
            drafts.createIndex('owner', 'owner');
        };
        request.onerror = () => reject(request.error);
        request.onsuccess = () => resolve(request.result);
    });
    const versionBefore = db.version;
    if (versionBefore !== 1) {
        db.close();
        return { versionBefore, requiresFreshContext: true };
    }
    try {
        const legacyOwner = `${owner}7999`;
        const id = crypto.randomUUID();
        const payload = { title: 'Fictional legacy v1 report', description: 'Synthetic migration fixture only.',
            category: 'Hazard', division: 'Dhaka', district: 'Gazipur', identity_preference: 'anonymous' };
        const bytes = Uint8Array.from(atob('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jf0YAAAAASUVORK5CYII='), (character) => character.charCodeAt(0));
        const file = new File([bytes], 'fictional-legacy.png', { type: 'image/png', lastModified: 123456789 });
        const salt = crypto.getRandomValues(new Uint8Array(16));
        const material = await crypto.subtle.importKey('raw', new TextEncoder().encode(passphrase), 'PBKDF2', false, ['deriveKey']);
        const key = await crypto.subtle.deriveKey({ name: 'PBKDF2', hash: 'SHA-256', salt, iterations: 600000 }, material,
            { name: 'AES-GCM', length: 256 }, false, ['encrypt', 'decrypt']);
        const context = (...parts) => new TextEncoder().encode(JSON.stringify(['truth-uncovered-offline', 1, ...parts]));
        const envelope = async (content, aad) => {
            const iv = crypto.getRandomValues(new Uint8Array(12));
            return { iv, ciphertext: await crypto.subtle.encrypt({ name: 'AES-GCM', iv, additionalData: aad }, key, content) };
        };
        const date = '2026-12-11T09:00:00.000Z';
        const details = { payload, createdAt: date, updatedAt: date,
            files: [{ name: file.name, type: file.type, size: file.size, lastModified: file.lastModified }] };
        const vaultRecord = { owner: legacyOwner, salt, verifier: await envelope(new TextEncoder().encode('TU-vault-v1'), context('vault', legacyOwner)) };
        const draftRecord = { owner: legacyOwner, id, version: 2,
            data: await envelope(new TextEncoder().encode(JSON.stringify(details)), context('draft', legacyOwner, id, 2)),
            attachments: [await envelope(await file.arrayBuffer(), context('file', legacyOwner, id, 2, 0))] };
        await new Promise((resolve, reject) => {
            const tx = db.transaction(['vaults', 'drafts'], 'readwrite');
            tx.objectStore('vaults').add(vaultRecord);
            tx.objectStore('drafts').add(draftRecord);
            tx.oncomplete = resolve;
            tx.onabort = () => reject(tx.error);
        });
        return { owner: legacyOwner, id, payload, file, vaultRecord, draftRecord, versionBefore };
    } finally { db.close(); }
}

// This module is called only by the isolated browser harness. It never opens a
// user's browser profile, uses a real citizen ID, or deletes an IndexedDB database.
export async function runExtendedStorageTests({ test, assert, rejects, owner, passphrase, legacyFixture }) {
    const opened = [];
    let guest;
    let secondGuest;
    let target;
    let secondTarget;
    let guestDraft;
    let queueDraft;
    const title = 'Fictional guest report — encrypted only';
    const payload = { title, description: 'Synthetic offline security fixture.', category: 'Hazard', division: 'Dhaka', district: 'Gazipur', identity_preference: 'anonymous' };
    const pngBytes = Uint8Array.from(atob('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jf0YAAAAASUVORK5CYII='), (character) => character.charCodeAt(0));
    const files = [new File([pngBytes], 'fictional-guest.png', { type: 'image/png', lastModified: 123456789 }),
        new File(['%PDF-1.4\nSynthetic test bytes only.'], 'fictional-guest.pdf', { type: 'application/pdf', lastModified: 123456790 })];

    function raw(storeName, key, transform) {
        return new Promise((resolve, reject) => {
            const request = indexedDB.open('truth-uncovered-offline');
            request.onerror = () => reject(request.error);
            request.onsuccess = () => {
                const db = request.result;
                const tx = db.transaction(storeName, transform ? 'readwrite' : 'readonly');
                let value;
                const store = tx.objectStore(storeName);
                const read = store.get(key);
                read.onsuccess = () => {
                    value = read.result;
                    if (transform) {
                        value = transform(value);
                        store.put(value);
                    }
                };
                tx.oncomplete = () => { db.close(); resolve(value); };
                tx.onabort = () => { db.close(); reject(tx.error); };
            };
        });
    }

    try {
        await test('Guest creation requires a strong matching passphrase and a random namespace', async () => {
            await rejects(() => createGuestVault('short', 'short'), 'INVALID_PASSPHRASE');
            await rejects(() => createGuestVault('a'.repeat(20), 'a'.repeat(20)), 'WEAK_PASSPHRASE');
            await rejects(() => createGuestVault(passphrase, `${passphrase}-different`), 'PASSPHRASE_MISMATCH');
            await rejects(() => unlockVault('guest:shared', passphrase), 'INVALID_OWNER');
            const preferences = localStorage.length;
            guest = await createGuestVault(passphrase, passphrase);
            secondGuest = await createGuestVault(passphrase, passphrase);
            opened.push(guest, secondGuest);
            assert(isGuestOwner(guest.owner) && isGuestOwner(secondGuest.owner));
            assert(guest.owner !== secondGuest.owner);
            assert(localStorage.length === preferences, 'Storage must not persist account context or keys in localStorage.');
        });

        await test('Guest vault discovery returns opaque identifiers only', async () => {
            const owners = await listGuestVaults();
            assert(owners.includes(guest.owner) && owners.includes(secondGuest.owner));
            assert(owners.every((value) => typeof value === 'string' && isGuestOwner(value)));
            assert(!owners.includes(owner));
        });

        await test('Existing-only unlock never silently creates or overwrites a vault', async () => {
            const absent = `guest:${crypto.randomUUID()}`;
            await rejects(() => unlockVault(absent, passphrase, { create: false }), 'VAULT_NOT_FOUND');
            assert(await vaultExists(absent) === false);
            await rejects(() => unlockVault(guest.owner, `${passphrase}-wrong`, { create: false }), 'UNLOCK_FAILED');
            assert(await vaultExists(guest.owner));
        });

        await test('Guest drafts preserve UUID, content version and exact attachment bytes across reload', async () => {
            guestDraft = await guest.save({ payload, files });
            guestDraft = await guest.save({ id: guestDraft.id, expectedVersion: 1, payload: { ...payload, title: `${title} — v2` }, files });
            const guestOwner = guest.owner;
            guest.lock();
            guest = await unlockVault(guestOwner, passphrase, { create: false });
            opened.push(guest);
            const recovered = await guest.get(guestDraft.id);
            assert(recovered.version === 2 && recovered.id === guestDraft.id);
            assert(recovered.payload.title === `${title} — v2`);
            assert(recovered.files.length === 2 && recovered.files[0].name === files[0].name);
            assert(await recovered.files[0].text() === await files[0].text());
            assert(await recovered.files[1].text() === await files[1].text());
        });

        await test('Guest and numeric account vaults cannot read each other’s drafts', async () => {
            target = await unlockVault(`${owner}7001`, passphrase);
            secondTarget = await unlockVault(`${owner}7002`, passphrase);
            opened.push(target, secondTarget);
            assert(await secondGuest.get(guestDraft.id) === null);
            assert(await target.get(guestDraft.id) === null);
            assert((await target.list()).length === 0);
            await rejects(() => guest.updateSync({ id: guestDraft.id, expectedVersion: 2, changes: { authorized: true } }), 'ACCOUNT_REQUIRED');
        });

        await test('Sync authorization and queue metadata are encrypted without changing the content revision', async () => {
            queueDraft = await target.save({ payload, files: [files[0]] });
            const manifest = [{ id: crypto.randomUUID(), name: files[0].name, size: files[0].size, type: files[0].type, sha256: 'a'.repeat(64), lastModified: files[0].lastModified }];
            const queued = await target.updateSync({ id: queueDraft.id, expectedVersion: 1, expectedSyncRevision: 0,
                changes: { state: 'pending', authorized: true, auto: true, accountOwner: target.owner, serverVersion: 3, syncedVersion: 1,
                    manifest, conflict: { payload: { title: 'PRIVATE-QUEUE-FIXTURE' } } } });
            assert(queued.version === 1 && queued.syncRevision === 1);
            const record = await raw('drafts', [target.owner, queueDraft.id]);
            assert(record.syncData.ciphertext instanceof ArrayBuffer);
            assert(!Object.hasOwn(record, 'sync') && !Object.hasOwn(record, 'payload'));
            const text = JSON.stringify(record) + new TextDecoder().decode(record.syncData.ciphertext);
            assert(!text.includes('PRIVATE-QUEUE-FIXTURE') && !text.includes(files[0].name));
            await rejects(() => target.updateSync({ id: queueDraft.id, expectedVersion: 1, changes: { accessToken: 'never persist credentials' } }), 'INVALID_SYNC');
        });

        await test('Encrypted queue metadata survives vault locking and reopening', async () => {
            const targetOwner = target.owner;
            target.lock();
            target = await unlockVault(targetOwner, passphrase, { create: false });
            opened.push(target);
            const metadata = await target.getMetadata(queueDraft.id);
            assert(metadata.version === 1 && metadata.syncRevision === 1);
            assert(metadata.sync.state === 'pending' && metadata.sync.authorized && metadata.sync.auto);
            assert(metadata.sync.serverVersion === 3 && metadata.sync.manifest[0].name === files[0].name);
            assert(!(metadata.files[0] instanceof File));
        });

        await test('Stale sync metadata cannot overwrite a newer queue update', async () => {
            await rejects(() => target.updateSync({ id: queueDraft.id, expectedVersion: 1, expectedSyncRevision: 0, changes: { state: 'local_only' } }), 'SYNC_CONFLICT');
            const metadata = await target.getMetadata(queueDraft.id);
            assert(metadata.syncRevision === 1 && metadata.sync.state === 'pending');
        });

        await test('Concurrent queue updates across two unlocked tabs commit exactly once', async () => {
            const second = await unlockVault(target.owner, passphrase, { create: false });
            opened.push(second);
            const current = await target.getMetadata(queueDraft.id);
            const update = (attempts) => ({ id: queueDraft.id, expectedVersion: current.version,
                expectedSyncRevision: current.syncRevision, changes: { attempts } });
            const results = await Promise.allSettled([target.updateSync(update(1)), second.updateSync(update(2))]);
            assert(results.filter((value) => value.status === 'fulfilled').length === 1);
            assert(results.find((value) => value.status === 'rejected').reason.code === 'SYNC_CONFLICT');
            const fresh = await target.getMetadata(queueDraft.id);
            assert(fresh.version === 1 && fresh.syncRevision === current.syncRevision + 1);
            second.lock();
        });

        await test('Content edits preserve sync consent and manifest and create a pending revision', async () => {
            queueDraft = await target.save({ id: queueDraft.id, expectedVersion: 1, payload: { ...payload, title: 'Fictional updated queue report' }, files: [files[0]] });
            const metadata = await target.getMetadata(queueDraft.id);
            assert(metadata.version === 2 && metadata.sync.authorized && metadata.sync.auto);
            assert(metadata.sync.state === 'pending' && metadata.sync.serverVersion === 3);
            assert(metadata.sync.manifest.length === 1 && metadata.sync.manifest[0].name === files[0].name);
        });

        await test('A content save racing a receipt update cannot silently lose either committed state', async () => {
            const current = await target.getMetadata(queueDraft.id);
            const results = await Promise.allSettled([
                target.save({ id: queueDraft.id, expectedVersion: current.version, payload, files: [files[0]] }),
                target.updateSync({ id: queueDraft.id, expectedVersion: current.version, expectedSyncRevision: current.syncRevision,
                    changes: { state: 'retry_required', attempts: 9, lastError: { code: 'NETWORK', status: 0 } } }),
            ]);
            assert(results.filter((value) => value.status === 'fulfilled').length === 1);
            assert(['SYNC_CONFLICT', 'VERSION_CONFLICT'].includes(results.find((value) => value.status === 'rejected').reason.code));
            const fresh = await target.getMetadata(queueDraft.id);
            if (results[0].status === 'fulfilled') assert(fresh.version === current.version + 1);
            else assert(fresh.version === current.version && fresh.sync.attempts === 9);
        });

        await test('Confirmed submitted receipts block editing and cannot be reset by sync metadata', async () => {
            const current = await target.getMetadata(queueDraft.id);
            await target.updateSync({ id: current.id, expectedVersion: current.version, expectedSyncRevision: current.syncRevision,
                changes: { state: 'submitted', submittedReceipt: { report_uuid: crypto.randomUUID(), reference: 'TU-FICTIONAL-001' } } });
            await rejects(() => target.save({ id: current.id, expectedVersion: current.version, payload, files: [files[0]] }), 'SUBMITTED_DRAFT');
            await rejects(() => target.updateSync({ id: current.id, expectedVersion: current.version, changes: { state: 'pending', submittedReceipt: null } }), 'SUBMITTED_DRAFT');
            await target.remove(current.id, current.version);
            assert(await target.get(current.id) === null, 'Local cleanup is separate from any server deletion.');
        });

        await test('Guest association requires explicit consent and the confirmed destination identity', async () => {
            await rejects(() => associateDrafts(guest, target, [guestDraft.id], { confirmedOwner: target.owner }), 'CONSENT_REQUIRED');
            await rejects(() => associateDrafts(guest, target, [guestDraft.id], { confirmedOwner: secondTarget.owner, consent: true }), 'ACCOUNT_MISMATCH');
            assert(await target.get(guestDraft.id) === null);
            assert((await guest.get(guestDraft.id)).version === 2);
        });

        await test('Consent-based association preserves identifiers, version and bytes and retains the guest source', async () => {
            const source = await guest.get(guestDraft.id);
            const results = await associateDrafts(guest, target, [source.id], { confirmedOwner: target.owner, consent: true });
            assert(results.length === 1 && results[0].status === 'associated');
            const destination = await target.get(source.id);
            assert(await draftFingerprint(destination) === await draftFingerprint(source));
            assert(destination.sync.authorized === false && destination.sync.auto === false);
            assert(destination.sync.accountOwner === target.owner);
            const retained = await guest.get(source.id);
            assert(retained.version === 2 && retained.sync.associatedTo === target.owner);
        });

        await test('Repeated association is idempotent without another copy or source revision', async () => {
            const before = await guest.getMetadata(guestDraft.id);
            const results = await associateDrafts(guest, target, [guestDraft.id], { confirmedOwner: target.owner, consent: true });
            assert(results[0].status === 'already_associated');
            assert((await guest.getMetadata(guestDraft.id)).syncRevision === before.syncRevision);
            assert((await target.list()).filter((draft) => draft.id === guestDraft.id).length === 1);
        });

        await test('Interrupted association recovers after destination persistence without losing the source', async () => {
            const saved = await guest.save({ payload: { ...payload, title: 'Fictional interrupted transfer' }, files: [files[0]] });
            const interrupted = { owner: guest.owner, get locked() { return guest.locked; }, get: guest.get,
                async updateSync() { throw Object.assign(new Error('STORAGE_ERROR'), { code: 'STORAGE_ERROR' }); } };
            const failed = await associateDrafts(interrupted, target, [saved.id], { confirmedOwner: target.owner, consent: true });
            assert(failed[0].status === 'failed');
            assert((await target.get(saved.id)).version === 1 && !(await guest.get(saved.id)).sync.associatedTo);
            const recovered = await associateDrafts(guest, target, [saved.id], { confirmedOwner: target.owner, consent: true });
            assert(recovered[0].status === 'already_associated');
            assert((await guest.getMetadata(saved.id)).sync.associatedTo === target.owner);
        });

        await test('Association refuses a conflicting destination and prevents cross-account reassignment', async () => {
            await secondGuest.save({ id: guestDraft.id, expectedVersion: 0, payload: { ...payload, title: 'Different fictional content' }, files: [] });
            const conflict = await associateDrafts(secondGuest, target, [guestDraft.id], { confirmedOwner: target.owner, consent: true });
            assert(conflict[0].status === 'conflict');
            assert((await target.get(guestDraft.id)).payload.title === `${title} — v2`);
            const retarget = await associateDrafts(guest, secondTarget, [guestDraft.id], { confirmedOwner: secondTarget.owner, consent: true });
            assert(retarget[0].status === 'conflict' && await secondTarget.get(guestDraft.id) === null);
            const retained = await guest.getMetadata(guestDraft.id);
            await rejects(() => guest.updateSync({ id: retained.id, expectedVersion: retained.version,
                changes: { associatedTo: secondTarget.owner } }), 'ASSOCIATION_CONFLICT');
        });

        await test('Selective file reads do not decrypt a different malformed attachment', async () => {
            const saved = await secondGuest.save({ payload, files });
            const original = await raw('drafts', [secondGuest.owner, saved.id]);
            try {
                await raw('drafts', [secondGuest.owner, saved.id], (record) => {
                    new Uint8Array(record.attachments[1].ciphertext)[0] ^= 1;
                    return record;
                });
                assert((await secondGuest.getMetadata(saved.id)).files.length === 2);
                assert(await (await secondGuest.getFile(saved.id, 0, { expectedVersion: 1 })).text() === await files[0].text());
                await rejects(() => secondGuest.getFile(saved.id, 1), 'CORRUPT_DRAFT');
                await rejects(() => secondGuest.get(saved.id), 'CORRUPT_DRAFT');
            } finally { await raw('drafts', [secondGuest.owner, saved.id], () => original); }
        });

        await test('Queue tampering or removing its required envelope is detected without deleting saved data', async () => {
            const saved = await secondGuest.save({ payload, files: [] });
            const original = await raw('drafts', [secondGuest.owner, saved.id]);
            try {
                await raw('drafts', [secondGuest.owner, saved.id], (record) => {
                    new Uint8Array(record.syncData.ciphertext)[0] ^= 1;
                    return record;
                });
                await rejects(() => secondGuest.getMetadata(saved.id), 'CORRUPT_DRAFT');
                await raw('drafts', [secondGuest.owner, saved.id], () => structuredClone(original));
                await raw('drafts', [secondGuest.owner, saved.id], (record) => {
                    delete record.syncData;
                    delete record.syncRevision;
                    return record;
                });
                await rejects(() => secondGuest.getMetadata(saved.id), 'CORRUPT_DRAFT');
            } finally { await raw('drafts', [secondGuest.owner, saved.id], () => original); }
            assert((await secondGuest.get(saved.id)).payload.title === title);
        });

        await test('Additive schema v1-to-v2 migration preserves legacy ciphertext, UUID, version and PNG bytes', async () => {
            assert(legacyFixture && !legacyFixture.requiresFreshContext && legacyFixture.versionBefore === 1,
                'Migration proof requires a fresh isolated browser context; no database is deleted or downgraded.');
            const { owner: legacyOwner, id, draftRecord, vaultRecord, file, payload: oldPayload } = legacyFixture;
            const legacy = await unlockVault(legacyOwner, passphrase, { create: false });
            opened.push(legacy);
            const recovered = await legacy.get(id);
            assert(recovered.version === 2 && recovered.files.length === 1);
            assert(recovered.payload.title === oldPayload.title && await recovered.files[0].text() === await file.text());
            assert(recovered.sync.state === 'local_only' && recovered.syncRevision === 0);
            const unchanged = await raw('drafts', [legacyOwner, id]);
            assert(!unchanged.syncData && !unchanged.syncRevision);
            assert(new Uint8Array(unchanged.data.ciphertext).every((byte, index) => byte === new Uint8Array(draftRecord.data.ciphertext)[index]));
            assert(new Uint8Array(unchanged.attachments[0].ciphertext).every((byte, index) => byte === new Uint8Array(draftRecord.attachments[0].ciphertext)[index]));
            const unchangedVault = await raw('vaults', legacyOwner);
            assert(new Uint8Array(unchangedVault.verifier.ciphertext).every((byte, index) => byte === new Uint8Array(vaultRecord.verifier.ciphertext)[index]));
            await legacy.updateSync({ id, expectedVersion: 2, changes: { state: 'pending', authorized: true, accountOwner: legacyOwner } });
            const upgraded = await legacy.get(id);
            assert(upgraded.version === 2 && upgraded.syncRevision === 1 && await upgraded.files[0].text() === await file.text());
        });

        await test('Old schema-version clients cannot reopen v2 and drop synchronization receipts', async () => {
            const failure = await new Promise((resolve, reject) => {
                const request = indexedDB.open('truth-uncovered-offline', 1);
                request.onerror = (event) => { event.preventDefault(); resolve(request.error); };
                request.onsuccess = () => { request.result.close(); reject(new Error('Old client unexpectedly opened schema v2.')); };
            });
            assert(failure.name === 'VersionError');
        });
    } finally {
        for (const vault of opened) vault?.lock();
    }
}
