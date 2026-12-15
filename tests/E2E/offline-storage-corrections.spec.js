import { test, expect } from '@playwright/test';

// All browser state is fictional and lives in a fresh Playwright context on the
// isolated Vite harness origin. No development account, key or database is used.
const origin = 'http://127.0.0.1:5175';
const account = { reachable: true, role: 'citizen', owner: '987654321', account_id: 'a1234567-1234-4123-8123-123456789abc', email: 'fictional-corrections@example.test', csrf_token: 'fictional-csrf' };
const reportUuid = 'b1234567-1234-4123-8123-123456789abc';

async function shell(page) {
    await page.route('**/tests/Browser/corrections.html', (route) => route.fulfill({ contentType: 'text/html', body: '<!doctype html><title>Fictional correction fixture</title>' }));
    await page.goto(`${origin}/tests/Browser/corrections.html`);
}

async function setup(page, context) {
    await shell(page);
    const publicKey = await page.evaluate(async () => {
        const pair = await crypto.subtle.generateKey({ name: 'RSA-OAEP', modulusLength: 2048, publicExponent: new Uint8Array([1, 0, 1]), hash: 'SHA-1' }, true, ['encrypt', 'decrypt']);
        window.fixturePrivateKey = pair.privateKey;
        const der = new Uint8Array(await crypto.subtle.exportKey('spki', pair.publicKey));
        return `-----BEGIN PUBLIC KEY-----\n${btoa(String.fromCharCode(...der))}\n-----END PUBLIC KEY-----\n`;
    });
    await context.route('**/reports/offline-api/context', (route) => route.fulfill({ json: account }));
    await context.route('**/reports/offline-api/public-key', (route) => route.fulfill({ json: { public_key: publicKey, key_id: 'a'.repeat(64), issued_at: new Date().toISOString(), expires_at: new Date(Date.now() + 86400000).toISOString() } }));
    await page.evaluate(async (current) => {
        window.storageModule = await import('/resources/js/offline/simple-storage.js');
        window.syncModule = await import('/resources/js/offline/simple-sync.js');
        window.workspace = await storageModule.createWorkspace(current.email, current);
        window.syncErrors = [];
        window.engine = syncModule.createSimpleSync({ onError: (error) => syncErrors.push(error.code) });
    }, account);
}

function acknowledgment(input, overrides = {}) {
    return { client_uuid: input.client_uuid, client_version: input.client_version, report_uuid: reportUuid,
        attachments: input.attachments.map((entry) => ({ ...entry, uploaded: false })), sync_complete: input.attachments.length === 0,
        evidence_accepted: false, attachments_mutable: true, status: input.attachments.length ? 'evidence_pending' : 'synced', ...overrides };
}

test('two tabs preserve newer content during a delayed synchronization acknowledgement and reuse its report UUID', async ({ page, context }) => {
    await setup(page, context);
    const created = await page.evaluate(async () => {
        const record = await workspace.save({ payload: { title: 'Fictional initial revision' } });
        const secret = JSON.parse(new TextDecoder().decode(await crypto.subtle.decrypt('RSA-OAEP', fixturePrivateKey, storageModule.unbase64(workspace.meta.wrappedKey)))).secret;
        return { record, meta: workspace.meta, secret };
    });
    const editor = await context.newPage();
    await shell(editor);
    await editor.evaluate(async ({ meta, secret, current }) => {
        const store = await import('/resources/js/offline/simple-storage.js');
        window.workspace = await store.reopenWorkspace(meta, secret, current.email, current);
    }, { meta: created.meta, secret: created.secret, current: account });
    let release;
    let started;
    const received = new Promise((resolve) => { started = resolve; });
    const delayed = new Promise((resolve) => { release = resolve; });
    const requests = [];
    await context.route('**/reports/offline-api/drafts/sync', async (route) => {
        const input = route.request().postDataJSON();
        requests.push(input);
        if (requests.length === 1) { started(); await delayed; }
        await route.fulfill({ json: { data: acknowledgment(input) } });
    });
    const syncing = page.evaluate(() => engine.run(workspace));
    await received;
    await editor.evaluate(async (id) => {
        const previous = await workspace.get(id);
        await workspace.beginEdit(id, previous.revision);
        await workspace.save({ id, revision: previous.revision, payload: { title: 'Fictional newer revision' } });
    }, created.record.id);
    release();
    await syncing;
    const preserved = await editor.evaluate((id) => workspace.get(id), created.record.id);
    expect(preserved.payload.title).toBe('Fictional newer revision');
    expect(preserved.version).toBe(2);
    expect(preserved.serverVersion).toBe(1);
    await page.evaluate(() => engine.run(workspace));
    expect(requests).toHaveLength(2);
    expect(new Set(requests.map((input) => input.client_uuid)).size).toBe(1);
    expect(requests[1].expected_server_version).toBe(1);
    expect(requests[1].payload.title).toBe('Fictional newer revision');
    expect(await editor.evaluate((id) => workspace.get(id), created.record.id)).toBeNull();
});

test('metadata acknowledgement permits rejected first evidence replacement and requires confirmation again', async ({ page, context }) => {
    await setup(page, context);
    let server;
    let uploads = 0;
    let submissions = 0;
    await context.route('**/reports/offline-api/drafts/sync', (route) => {
        server = acknowledgment(route.request().postDataJSON());
        return route.fulfill({ json: { data: server } });
    });
    await context.route('**/reports/offline-api/drafts/*/state', (route) => route.fulfill({ json: { data: server } }));
    await context.route('**/reports/offline-api/drafts/*/attachments/*', (route) => {
        uploads++;
        if (uploads === 1) return route.fulfill({ status: 422, json: { errors: { file: ['Fictional invalid evidence.'] } } });
        server = { ...server, attachments: server.attachments.map((entry) => ({ ...entry, uploaded: true })), evidence_accepted: true, attachments_mutable: false, sync_complete: true, status: 'synced' };
        return route.fulfill({ json: { data: server } });
    });
    await context.route('**/reports/offline-api/drafts/*/submit', (route) => {
        submissions++;
        server = { ...server, status: 'submitted', reference: 'TU-FICTIONAL-REPAIR' };
        return route.fulfill({ json: { data: server } });
    });
    const id = await page.evaluate(async () => {
        const record = await workspace.save({ payload: { title: 'Fictional evidence repair' }, files: [new File(['bad fictional bytes'], 'fictional.png', { type: 'image/png' })], queued: true });
        await engine.run(workspace);
        return record.id;
    });
    const rejectedId = server.attachments[0].id;
    expect(submissions).toBe(0);
    const cleared = await page.evaluate(async ({ id, authoritative }) => {
        const record = await workspace.get(id);
        const editable = await workspace.editRejected(id, record.revision, authoritative);
        const repaired = await workspace.save({ id, revision: editable.revision, payload: editable.payload,
            files: [new File(['repaired fictional bytes'], 'fictional-repair.png', { type: 'image/png' })] });
        return { queued: editable.queued, repairedQueued: repaired.queued, revision: repaired.revision };
    }, { id, authoritative: server });
    expect(cleared.queued).toBe(false);
    expect(cleared.repairedQueued).toBe(false);
    // An ordinary save stays a draft; the citizen explicitly confirms again.
    await page.evaluate(async (id) => {
        const record = await workspace.get(id);
        const files = await Promise.all(record.files.map((entry) => workspace.file(id, entry.id)));
        await workspace.save({ id, revision: record.revision, payload: record.payload, files, queued: true });
        await engine.run(workspace);
    }, id);
    expect(server.attachments[0].id).not.toBe(rejectedId);
    expect(uploads).toBe(2);
    expect(submissions).toBe(1);
    expect(await page.evaluate((id) => workspace.get(id), id)).toBeNull();
});

test('one corrupted encrypted record remains preserved while a healthy report synchronizes', async ({ page, context }) => {
    await setup(page, context);
    const synchronized = [];
    await context.route('**/reports/offline-api/drafts/sync', (route) => {
        const input = route.request().postDataJSON();
        synchronized.push(input.client_uuid);
        return route.fulfill({ json: { data: acknowledgment(input) } });
    });
    const result = await page.evaluate(async () => {
        const damaged = await workspace.save({ payload: { title: 'Fictional damaged record' } });
        const healthy = await workspace.save({ payload: { title: 'Fictional healthy record' } });
        await new Promise((resolve, reject) => {
            const request = indexedDB.open('truth-uncovered-simple-offline');
            request.onsuccess = () => {
                const db = request.result;
                const tx = db.transaction('reports', 'readwrite');
                const store = tx.objectStore('reports');
                const read = store.get(damaged.id);
                read.onsuccess = () => { new Uint8Array(read.result.data.ciphertext)[0] ^= 1; store.put(read.result); };
                tx.oncomplete = () => { db.close(); resolve(); };
                tx.onabort = () => { db.close(); reject(tx.error); };
            };
        });
        await engine.run(workspace);
        const remaining = await workspace.list();
        return { damaged: damaged.id, healthy: healthy.id, remaining: remaining.map(({ id, corrupt }) => ({ id, corrupt })), errors: syncErrors };
    });
    expect(synchronized).toEqual([result.healthy]);
    expect(result.remaining).toEqual([{ id: result.damaged, corrupt: true }]);
    expect(result.errors).toContain('CORRUPT_DRAFT');
});

test('version conflicts preserve local content and create an editable rebase instead of an invalid retry loop', async ({ page, context }) => {
    await setup(page, context);
    let requests = 0;
    await context.route('**/reports/offline-api/drafts/sync', (route) => {
        requests++;
        const input = route.request().postDataJSON();
        return route.fulfill({ status: 409, json: { code: 'VERSION_CONFLICT', data: acknowledgment({ ...input, client_version: 3 }) } });
    });
    const result = await page.evaluate(async () => {
        const record = await workspace.save({ payload: { title: 'Fictional retained conflict' }, queued: true });
        await engine.run(workspace);
        await engine.run(workspace, { retry: true });
        return workspace.get(record.id);
    });
    expect(requests).toBe(1);
    expect(result.payload.title).toBe('Fictional retained conflict');
    expect(result.serverVersion).toBe(3);
    expect(result.version).toBe(4);
    expect(result.state).toBe('editing');
    expect(result.queued).toBe(false);
});

test('denied and stalled IndexedDB initialization reject safely within a bounded deadline', async ({ page }) => {
    await shell(page);
    const denied = await page.evaluate(async () => {
        Object.defineProperty(globalThis, 'indexedDB', { configurable: true, value: { open() { throw new DOMException('Fictional denied storage', 'SecurityError'); } } });
        const store = await import('/resources/js/offline/simple-storage.js');
        return store.preparePublicKey().then(() => 'unexpected success', (error) => error.code);
    });
    expect(denied).toBe('STORAGE_ERROR');
    await page.clock.install();
    await page.evaluate(() => {
        Object.defineProperty(globalThis, 'indexedDB', { configurable: true, value: { open() { return {}; } } });
        window.stalled = import('/resources/js/offline/simple-storage.js').then((store) => store.preparePublicKey()).then(() => 'unexpected success', (error) => error.code);
    });
    await page.clock.fastForward(8100);
    expect(await page.evaluate(() => stalled)).toBe('STORAGE_ERROR');
});

test('provisional workspaces bind only from their live key after authentication and recovery follows durable identity', async ({ page, context }) => {
    await setup(page, context);
    const result = await page.evaluate(async (current) => {
        const provisional = await storageModule.createWorkspace(current.email);
        const saved = await provisional.save({ payload: { title: 'Fictional provisional ownership' } });
        const beforeBinding = { ...provisional.meta };
        const rejection = (action) => action().then(() => 'unexpected success', (error) => error.code);
        const afterReload = await rejection(() => storageModule.reopenWorkspace(beforeBinding, '', current.email, current));
        const otherEmail = await rejection(() => provisional.bindAccount({ ...current, email: 'another-fictional@example.test' }));
        await provisional.bindAccount(current);
        const envelope = JSON.parse(new TextDecoder().decode(await crypto.subtle.decrypt('RSA-OAEP', fixturePrivateKey, storageModule.unbase64(provisional.meta.wrappedKey))));
        const reusedEmail = await rejection(() => storageModule.reopenWorkspace(provisional.meta, envelope.secret, current.email,
            { ...current, account_id: 'c1234567-1234-4123-8123-123456789abc' }));
        const changed = { ...current, email: 'changed-fictional@example.test' };
        const reopened = await storageModule.reopenWorkspace(provisional.meta, envelope.secret, changed.email, changed);
        const recoveredTitle = (await reopened.get(saved.id)).payload.title;
        const hints = await storageModule.workspaceHints(changed.email, changed);
        const oldEnvelope = await rejection(() => storageModule.reopenWorkspace({ ...provisional.meta, schemaVersion: 1 }, envelope.secret, changed.email, changed));
        provisional.lock();
        reopened.lock();
        return { provisionalVersion: beforeBinding.schemaVersion, initialAccount: beforeBinding.accountId, initialEnvelope: beforeBinding.wrappedKey,
            afterReload, otherEmail, reusedEmail, recoveredTitle, foundByDurableIdentity: hints.some((entry) => entry.id === saved.workspaceId), oldEnvelope,
            boundVersion: envelope.version, boundAccount: envelope.account_id };
    }, account);
    expect(result).toEqual({ provisionalVersion: 2, initialAccount: null, initialEnvelope: null,
        afterReload: 'AUTH_REQUIRED', otherEmail: 'AUTH_REQUIRED', reusedEmail: 'AUTH_REQUIRED', recoveredTitle: 'Fictional provisional ownership',
        foundByDurableIdentity: true, oldEnvelope: 'AUTH_REQUIRED', boundVersion: 2, boundAccount: account.account_id });
});

test('expired cached public keys fail closed without removing provisional encrypted reports', async ({ page, context }) => {
    await setup(page, context);
    await context.route('**/reports/offline-api/public-key', (route) => route.fulfill({ status: 503, json: { code: 'RECOVERY_UNAVAILABLE' } }));
    const result = await page.evaluate(async (current) => {
        const provisional = await storageModule.createWorkspace(current.email);
        const saved = await provisional.save({ payload: { title: 'Fictional preserved stale-key draft' } });
        await new Promise((resolve, reject) => {
            const request = indexedDB.open('truth-uncovered-simple-offline');
            request.onsuccess = () => {
                const db = request.result;
                const tx = db.transaction('config', 'readwrite');
                const store = tx.objectStore('config');
                const cached = store.get('public-key');
                cached.onsuccess = () => { store.put({ ...cached.result, expires_at: '2000-01-01T00:00:00Z' }); };
                tx.oncomplete = () => { db.close(); resolve(); };
                tx.onabort = () => { db.close(); reject(tx.error); };
            };
        });
        const failure = await provisional.bindAccount(current).then(() => 'unexpected success', (error) => error.code);
        return { failure, accountId: provisional.meta.accountId, title: (await provisional.get(saved.id)).payload.title };
    }, account);
    expect(result).toEqual({ failure: 'SETUP_REQUIRED', accountId: null, title: 'Fictional preserved stale-key draft' });
});

test('a lost upload response checks authoritative evidence state and retries its stable identifier once', async ({ page, context }) => {
    await setup(page, context);
    let server;
    let uploads = 0;
    let states = 0;
    await context.route('**/reports/offline-api/drafts/sync', (route) => {
        server ||= acknowledgment(route.request().postDataJSON());
        return route.fulfill({ json: { data: server } });
    });
    await context.route('**/reports/offline-api/drafts/*/attachments/*', (route) => {
        uploads++;
        server = { ...server, attachments: server.attachments.map((entry) => ({ ...entry, uploaded: true })), evidence_accepted: true,
            attachments_mutable: false, sync_complete: true, status: 'synced' };
        return route.abort('failed');
    });
    await context.route('**/reports/offline-api/drafts/*/state', (route) => {
        states++;
        return route.fulfill({ json: { data: server } });
    });
    const retained = await page.evaluate(async () => {
        const record = await workspace.save({ payload: { title: 'Fictional lost upload response' }, files: [new File(['fictional bytes'], 'fictional.pdf', { type: 'application/pdf' })] });
        await engine.run(workspace).catch(() => {});
        const uncertain = await workspace.get(record.id);
        await engine.run(workspace, { retry: true });
        return { evidenceAccepted: uncertain.evidenceAccepted, mutable: uncertain.attachmentsMutable, remaining: await workspace.get(record.id) };
    });
    expect(uploads).toBe(1);
    expect(states).toBe(1);
    expect(retained).toEqual({ evidenceAccepted: true, mutable: false, remaining: null });
});

test('a lost final submission response immediately acknowledges the authoritative submitted receipt', async ({ page, context }) => {
    await setup(page, context);
    let server;
    let submissions = 0;
    let states = 0;
    let syncs = 0;
    await context.route('**/reports/offline-api/drafts/sync', (route) => {
        syncs++;
        server = acknowledgment(route.request().postDataJSON());
        return route.fulfill({ json: { data: server } });
    });
    await context.route('**/reports/offline-api/drafts/*/submit', (route) => {
        submissions++;
        server = { ...server, status: 'submitted', reference: 'TU-FICTIONAL-LOST-RECEIPT' };
        return route.abort('connectionreset');
    });
    await context.route('**/reports/offline-api/drafts/*/state', (route) => {
        states++;
        return route.fulfill({ json: { data: server } });
    });
    const result = await page.evaluate(async () => {
        const acknowledgements = [];
        const errors = [];
        const engine = syncModule.createSimpleSync({ onAcknowledged: (event) => acknowledgements.push(event.receipt.reference), onError: (error) => errors.push(error.code) });
        const record = await workspace.save({ payload: { title: 'Fictional lost submission response' }, queued: true });
        await engine.run(workspace);
        await engine.run(workspace);
        return { acknowledgements, errors, remaining: await workspace.get(record.id) };
    });
    expect(result).toEqual({ acknowledgements: ['TU-FICTIONAL-LOST-RECEIPT'], errors: [], remaining: null });
    expect(submissions).toBe(1);
    expect(states).toBe(1);
    expect(syncs).toBe(1);
});
