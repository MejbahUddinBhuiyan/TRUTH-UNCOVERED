import { test, expect } from '@playwright/test';
import { readFileSync } from 'node:fs';
import path from 'node:path';

// The fixture and all state below belong to the guarded, disposable SQLite
// runtime created by offline-browser-server.mjs, never the development database.
import { resetIsolatedCache } from './reset-isolated-cache.js';

const fixture = () => JSON.parse(readFileSync(path.join(process.env.TU_E2E_RUNTIME, 'fixture.json'), 'utf8'));

test.beforeEach(() => {
    resetIsolatedCache();
});
test.beforeEach(async ({ page }, info) => {
    const diagnostics = [];
    page.on('response', async (response) => {
        const pathname = new URL(response.url()).pathname;
        if (!pathname.includes('/offline-api/drafts/')) return;
        const raw = await response.text().catch(() => 'Unavailable response body');
        let body;
        try { body = JSON.parse(raw); } catch { body = {}; }
        diagnostics.push({ path: pathname, status: response.status(), code: body.code || null, fields: Object.keys(body.errors || {}),
            version: body.data?.client_version, state: body.data?.status, complete: body.data?.sync_complete,
            uploaded: body.data?.attachments?.map((file) => Boolean(file.uploaded)), type: response.headers()['content-type'],
            // This suite runs only fictional responses in its guarded runtime.
            invalid_receipt_prefix: body.data ? undefined : raw.slice(0, 240) });
    });
    info._safeOfflineDiagnostics = diagnostics;
});
test.afterEach(async ({ page }, info) => {
    if (info.status !== info.expectedStatus) {
        const root = page.locator('[data-simple-offline]');
        info._safeOfflineDiagnostics.push({ clientCode: await root.count() ? await root.getAttribute('data-last-error').catch(() => null) : null });
        console.log('Safe offline diagnostics: '+JSON.stringify(info._safeOfflineDiagnostics));
        await info.attach('safe-offline-diagnostics', {
            body: JSON.stringify(info._safeOfflineDiagnostics), contentType: 'application/json',
        });
    }
});

async function serverState(page) {
    const response = await page.request.get('/__e2e/state', { headers: { 'X-E2E-Key': fixture().control } });
    expect(response.ok()).toBe(true);
    return response.json();
}

async function install(page) {
    const current = await (await page.request.get('/reports/offline-api/context')).json();
    const login = await page.request.post('/login', { headers: { Accept: 'application/json', 'X-CSRF-TOKEN': current.csrf_token },
        data: { email: fixture().accounts.citizen.email, password: fixture().password } });
    expect(login.ok(), 'HTTP status: ' + login.status()).toBe(true);
    await page.goto('/offline-report.html');
    await page.evaluate(async () => {
        await navigator.serviceWorker.register('/sw.js', { scope: '/', updateViaCache: 'none' });
        await navigator.serviceWorker.ready;
    });
    await page.reload();
    await expect.poll(() => page.evaluate(() => Boolean(navigator.serviceWorker.controller))).toBe(true);
    await expect(page.locator('[data-report-form]')).toBeVisible();
    await expect(page.locator('[data-simple-offline]')).toHaveAttribute('data-offline-ready', 'true', { timeout: 40_000 });
}

async function enter(page, password = fixture().password, email = fixture().accounts.citizen.email) {
    if (await page.locator('[data-report-form]').isVisible()) return;
    await page.locator('[data-email]').fill(email);
    if (await page.locator('[data-password]').isEnabled()) await page.locator('[data-password]').fill(password);
    await page.locator('[data-continue]').click();
    await expect(page.locator('[data-report-form]')).toBeVisible();
    await expect(page.locator('[data-password]')).toHaveValue('');
}

async function fillReport(page, title) {
    const form = page.locator('[data-report-form]');
    await form.locator('[name=category]').selectOption('Hazard');
    await form.locator('[name=title]').fill(title);
    await form.locator('[name=description]').fill('Fictional isolated browser test report describing a public safety hazard.');
    await form.locator('[name=incident_date]').fill('2026-01-01');
    await form.locator('[name=division]').selectOption('Dhaka');
    await form.locator('[name=district]').selectOption('Gazipur');
    await form.locator('[name=upazila_or_location]').fill('Fictional browser test location');
    await form.locator('[name=identity_preference]').selectOption('anonymous');
}

async function confirmSubmission(page) {
    await page.locator('[data-submit]').click();
    await page.locator('[data-dialog-confirm]').click();
}

async function persistenceSnapshot(page, databaseName) {
    return page.evaluate(async (name) => {
        const encode = (value) => {
            if (value instanceof ArrayBuffer) return { bytes: Array.from(new Uint8Array(value)) };
            if (ArrayBuffer.isView(value)) return { bytes: Array.from(new Uint8Array(value.buffer, value.byteOffset, value.byteLength)) };
            if (Array.isArray(value)) return value.map(encode);
            if (value && typeof value === 'object') return Object.fromEntries(Object.entries(value).map(([key, child]) => [key, encode(child)]));
            return value;
        };
        return new Promise((resolve, reject) => {
            const request = indexedDB.open(name);
            request.onerror = () => reject(request.error);
            request.onsuccess = () => {
                const db = request.result;
                const stores = Array.from(db.objectStoreNames);
                if (!stores.length) { db.close(); resolve({}); return; }
                const result = {};
                const tx = db.transaction(stores, 'readonly');
                for (const store of stores) {
                    const read = tx.objectStore(store).getAll();
                    read.onsuccess = () => { result[store] = encode(read.result); };
                }
                tx.oncomplete = () => { db.close(); resolve(result); };
                tx.onabort = () => { db.close(); reject(tx.error); };
            };
        });
    }, databaseName);
}

async function assertNoPersistedSecret(page, ...secrets) {
    const stored = await page.evaluate(async () => {
        const pieces = [JSON.stringify({ ...localStorage }), JSON.stringify({ ...sessionStorage })];
        const append = (value) => {
            if (value instanceof ArrayBuffer) pieces.push(new TextDecoder().decode(value));
            else if (ArrayBuffer.isView(value)) pieces.push(new TextDecoder().decode(value));
            else if (value && typeof value === 'object') Object.values(value).forEach(append);
            else pieces.push(String(value));
        };
        for (const { name } of await indexedDB.databases()) {
            await new Promise((resolve, reject) => {
                const request = indexedDB.open(name);
                request.onerror = () => reject(request.error);
                request.onsuccess = () => {
                    const db = request.result;
                    const names = Array.from(db.objectStoreNames);
                    if (!names.length) { db.close(); resolve(); return; }
                    const tx = db.transaction(names, 'readonly');
                    for (const store of names) {
                        const read = tx.objectStore(store).getAll();
                        read.onsuccess = () => append(read.result);
                    }
                    tx.oncomplete = () => { db.close(); resolve(); };
                    tx.onabort = () => { db.close(); reject(tx.error); };
                };
            });
        }
        for (const name of await caches.keys()) {
            const cache = await caches.open(name);
            for (const request of await cache.keys()) {
                pieces.push(request.url);
                pieces.push(await (await cache.match(request)).text());
            }
        }
        return pieces.join('\n');
    });
    for (const secret of secrets) expect(stored.includes(secret), 'Private text must not appear in persistent browser storage.').toBe(false);
}

test('offline draft and evidence survive reload, reopen after login, and preserve legacy data', async ({ page, context }) => {
    await install(page);
    const before = await serverState(page);
    await page.evaluate(async () => {
        const { createGuestVault } = await import('/build/offline/storage.js');
        const legacy = await createGuestVault('Fictional legacy recovery 2026', 'Fictional legacy recovery 2026');
        await legacy.save({ payload: { title: 'Fictional retained legacy report' }, files: [] });
        legacy.lock();
    });
    const legacyBefore = await persistenceSnapshot(page, 'truth-uncovered-offline');
    await context.setOffline(true);
    await page.setViewportSize({ width: 390, height: 844 });
    await page.locator('[data-lang=bn]').click();
    await expect(page.locator('html')).toHaveAttribute('lang', 'bn');
    await expect(page.locator('label[for=offline-email]')).not.toContainText('Email address');
    await page.locator('[data-lang=en]').click();
    await enter(page);
    await expect(page.locator('[data-account]')).toContainText(fixture().accounts.citizen.email);
    const title = 'Fictional encrypted persistent draft';
    await fillReport(page, title);
    await page.locator('[data-files]').setInputFiles(fixture().files.pdf);
    await page.locator('[data-save]').click();
    await expect(page.locator('[data-status]')).toContainText('Draft saved');
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await assertNoPersistedSecret(page, fixture().password, title, 'fictional.pdf', 'Fictional isolated browser test report');
    const saved = await persistenceSnapshot(page, 'truth-uncovered-simple-offline');
    expect(Object.keys(saved).length).toBeGreaterThan(0);
    expect(await persistenceSnapshot(page, 'truth-uncovered-offline')).toEqual(legacyBefore);
    await page.locator('[data-lang=bn]').click();
    await page.reload();
    await expect(page.locator('html')).toHaveAttribute('lang', 'bn');
    await page.locator('[data-lang=en]').click();
    await expect(page.locator('[data-report-form]')).toBeHidden();
    await expect(page.locator('[data-login-form]')).toBeVisible();
    await expect(page.locator('[data-password]')).toHaveValue('');
    await expect(page.locator('body')).not.toContainText(title);
    expect(await persistenceSnapshot(page, 'truth-uncovered-simple-offline')).toEqual(saved);
    expect(await persistenceSnapshot(page, 'truth-uncovered-offline')).toEqual(legacyBefore);
    await context.setOffline(false);
    await page.evaluate(() => window.dispatchEvent(new Event('online')));
    await enter(page);
    await expect.poll(async () => (await serverState(page)).reports.length).toBe(before.reports.length + 1);
    await expect.poll(async () => (await serverState(page)).reports.at(-1)?.evidence_count).toBe(1);
    const report = (await serverState(page)).reports.at(-1);
    expect(report.status).toBe('draft');
    expect(report.user_id).toBe(fixture().accounts.citizen.id);
    expect(report.evidence_count).toBe(1);
    expect(await persistenceSnapshot(page, 'truth-uncovered-offline')).toEqual(legacyBefore);
});

test('queued offline submission authenticates and uploads once after reconnection', async ({ page, context }) => {
    await install(page);
    const before = await serverState(page);
    await context.setOffline(true);
    await enter(page);
    await fillReport(page, 'Fictional queued automatic submission');
    await page.locator('[data-files]').setInputFiles(fixture().files.image);
    await confirmSubmission(page);
    await expect(page.locator('[data-status]')).toContainText('Report saved on this device');
    let lostAcknowledgement = false;
    await page.route('**/reports/offline-api/drafts/*/submit', async (route) => {
        if (lostAcknowledgement) { await route.continue(); return; }
        const response = await route.fetch();
        if (!response.ok()) { await route.fulfill({ response }); return; }
        lostAcknowledgement = true;
        // The server completed submission, but the browser loses its response.
        // Retrying the same UUID must recover the receipt instead of duplicating.
        await route.abort('connectionreset');
    });
    await context.setOffline(false);
    await page.evaluate(() => { window.dispatchEvent(new Event('online')); window.dispatchEvent(new Event('online')); });
    await expect(page.locator('[data-status]')).toContainText('Report submitted successfully', { timeout: 40_000 });
    const state = await serverState(page);
    expect(lostAcknowledgement).toBe(true);
    const reports = state.reports.filter((report) => report.user_id === fixture().accounts.citizen.id && report.status === 'submitted');
    expect(reports.length).toBe(before.reports.filter((report) => report.user_id === fixture().accounts.citizen.id && report.status === 'submitted').length + 1);
    expect(reports.at(-1).evidence_count).toBe(1);
    expect(state.public_summary_count).toBe(0);
    await assertNoPersistedSecret(page, fixture().password);
    await page.evaluate(() => { window.dispatchEvent(new Event('online')); window.dispatchEvent(new Event('online')); });
    await expect.poll(async () => (await serverState(page)).reports.length).toBe(state.reports.length);
});

test('failed authentication preserves the queued report and permits correct login retry', async ({ page, context }) => {
    await install(page);
    const before = await serverState(page);
    await context.setOffline(true);
    const password = 'Fictional invalid password 2026';
    await enter(page, password);
    const title = 'Fictional retained failed authentication report';
    await fillReport(page, title);
    await page.locator('[data-files]').setInputFiles(fixture().files.pdf);
    await confirmSubmission(page);
    await expect(page.locator('[data-status]')).toContainText('Report saved on this device');
    const pending = await persistenceSnapshot(page, 'truth-uncovered-simple-offline');
    // Expire the server session while retaining only the encrypted local draft.
    const current = await (await page.request.get('/reports/offline-api/context')).json();
    await page.request.post('/logout', { headers: { 'X-CSRF-TOKEN': current.csrf_token } });
    await context.setOffline(false);
    await page.evaluate(() => window.dispatchEvent(new Event('online')));
    await expect(page.locator('[data-status]')).toContainText('Login required', { timeout: 40_000 });
    await page.locator('[data-password]').fill(password);
    await page.locator('[data-continue]').click();
    await expect(page.locator('[data-status]')).toContainText('Please sign in with the correct');
    expect((await serverState(page)).reports.length).toBe(before.reports.length);
    const retained = await persistenceSnapshot(page, 'truth-uncovered-simple-offline');
    expect(retained.reports.map((record) => record.id)).toEqual(pending.reports.map((record) => record.id));
    expect(retained.reports.map((record) => record.attachments)).toEqual(pending.reports.map((record) => record.attachments));
    await assertNoPersistedSecret(page, password);
    await enter(page);
    await expect(page.locator('[data-status]')).toContainText('Report submitted successfully', { timeout: 40_000 });
    expect((await serverState(page)).reports.length).toBe(before.reports.length + 1);
});

test('a different authenticated citizen cannot receive a pending offline report', async ({ page, context }) => {
    await install(page);
    const before = await serverState(page);
    await context.setOffline(true);
    await enter(page);
    await fillReport(page, 'Fictional protected intended-owner report');
    await confirmSubmission(page);
    await expect(page.locator('[data-status]')).toContainText('Report saved on this device');
    // Authenticate the shared cookie jar as another citizen without navigating
    // away from the page that holds the pending report and temporary password.
    let current = await (await page.request.get('/reports/offline-api/context')).json();
    await page.request.post('/logout', { headers: { 'X-CSRF-TOKEN': current.csrf_token } });
    current = await (await page.request.get('/reports/offline-api/context')).json();
    const login = await page.request.post('/login', {
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': current.csrf_token },
        data: { email: fixture().accounts.other.email, password: fixture().password },
    });
    expect(login.ok(), 'HTTP status: ' + login.status()).toBe(true);
    await context.setOffline(false);
    await page.evaluate(() => window.dispatchEvent(new Event('online')));
    await expect(page.locator('[data-status]')).toContainText('Login required', { timeout: 40_000 });
    expect((await serverState(page)).reports.length).toBe(before.reports.length);
    await assertNoPersistedSecret(page, fixture().password);
});

test('partial-sync text edits preserve attachment identity and rejected submissions require confirmation again', async ({ page }) => {
    await install(page);
    const result = await page.evaluate(async () => {
        const { createWorkspace } = await import('/build/offline/simple-storage.js');
        const workspace = await createWorkspace('fictional-storage-regression@example.test');
        const file = new File(['Fictional browser-only evidence bytes'], 'retained.png', { type: 'image/png', lastModified: 1000 });
        const payload = { title: 'Fictional partial upload draft', identity_preference: 'anonymous' };
        let record = await workspace.save({ payload, files: [file] });
        const attachmentId = record.files[0].id;
        record = await workspace.update(record.id, record.revision, { serverVersion: 1, evidenceAccepted: true, attachmentsMutable: false });
        record = await workspace.save({ id: record.id, revision: record.revision, payload: { ...payload, title: 'Fictional corrected description' }, files: [file] });
        const unchangedId = record.files[0].id === attachmentId;
        const before = JSON.stringify(await workspace.get(record.id));
        let frozen = false;
        try {
            await workspace.save({ id: record.id, revision: record.revision, payload, files: [new File(['Changed fictional bytes'], 'replacement.png', { type: 'image/png' })] });
        } catch (error) { frozen = error.code === 'ATTACHMENTS_FROZEN'; }
        const unchangedRecord = JSON.stringify(await workspace.get(record.id)) === before;
        let rejected = await workspace.save({ payload, files: [], queued: true });
        rejected = await workspace.update(rejected.id, rejected.revision, { state: 'failed', lastError: { code: 'SYNC_FAILED', status: 422 } });
        rejected = await workspace.editRejected(rejected.id, rejected.revision);
        workspace.lock();
        let locked = false;
        try { await workspace.get(record.id); } catch (error) { locked = error.code === 'AUTH_REQUIRED'; }
        return { unchangedId, frozen, unchangedRecord, queued: rejected.queued, state: rejected.state, locked };
    });
    expect(result).toEqual({ unchangedId: true, frozen: true, unchangedRecord: true, queued: false, state: 'editing', locked: true });
});

test.describe('server reachability from an open online form', () => {
// Make the failed same-origin request observable at the network boundary;
// Playwright page routes cannot reliably intercept service-worker GET requests.
test.use({ serviceWorkers: 'block' });
test('an already open online report survives server failure while the network stays online', async ({ page }) => {
    const scriptErrors = [];
    page.on('pageerror', (error) => scriptErrors.push(error.message));
    await page.goto('/login');
    await page.locator('#email').fill(fixture().accounts.citizen.email);
    await page.locator('#password').fill(fixture().password);
    await page.locator('form[action$="/login"] button[type=submit]').click();
    await expect(page).toHaveURL(/\/dashboard$/);
    const ready = page.waitForResponse((response) => new URL(response.url()).pathname === '/reports/offline-api/context' && response.status() === 200);
    await page.goto('/reports/create');
    await ready;
    // Handler installation/context reachability precede asynchronous write-only
    // preparation. Simulate the outage only after its real server-issued proof
    // is durable; never-enrolled fallback is covered separately.
    await expect.poll(() => page.evaluate(async (email) => {
        const { deviceEnrollment } = await import('/build/offline/simple-storage.js');
        return (await deviceEnrollment(email))?.account_id;
    }, fixture().accounts.citizen.email)).toBe(fixture().accounts.citizen.account_id);
    const form = page.locator('#report-wizard form');
    expect(scriptErrors).toEqual([]);
    await expect(form).toHaveAttribute('data-offline-bridge-ready', 'true');
    expect(new URL(await form.getAttribute('action')).pathname).toBe('/reports');
    await expect(page.locator('[data-simple-offline-link]')).toHaveCount(1);
    const clientUuid = await form.locator('[name=client_draft_uuid]').inputValue();
    await form.locator('[name=category]').selectOption('Hazard');
    await form.locator('[name=title]').fill('Fictional report prepared before server failure');
    await form.locator('[name=description]').fill('Fictional isolated report prepared in the normal online form before the application server becomes unavailable.');
    await page.locator('#wizard-next').click();
    await form.locator('[name=incident_date]').fill('2026-01-01');
    await form.locator('[name=division]').selectOption('Dhaka');
    await form.locator('[name=district]').selectOption('Gazipur');
    await page.locator('#wizard-next').click();
    let failedContextRequests = 0;
    await page.route('**/reports/offline-api/context', (route) => { failedContextRequests++; return route.abort('connectionrefused'); });
    expect(await page.evaluate(() => navigator.onLine)).toBe(true);
    await page.evaluate(() => {
        document.querySelector('#report-wizard form').addEventListener('submit', (event) => {
            document.documentElement.dataset.bridgePrevented = String(event.defaultPrevented);
        });
    });
    await form.locator('[name=action][value=submit]').click();
    await expect(page.locator('html')).toHaveAttribute('data-bridge-prevented', 'true', { timeout: 3000 });
    await expect.poll(() => failedContextRequests).toBeGreaterThan(0);
    await page.locator('[data-dialog-confirm]').click();
    await expect(page.locator('.tu-toast')).toContainText('Report saved on this device');
    await expect(form.locator('[name=title]')).toBeDisabled();
    const pending = await persistenceSnapshot(page, 'truth-uncovered-simple-offline');
    expect(pending.reports.map((record) => record.id)).toContain(clientUuid);
    await page.unroute('**/reports/offline-api/context');
    await page.evaluate(() => window.dispatchEvent(new Event('online')));
    await expect(page).toHaveURL(/\/reports$/, { timeout: 40_000 });
    const reports = (await serverState(page)).reports.filter((report) => report.client_draft_uuid === clientUuid);
    expect(reports).toHaveLength(1);
    expect(reports[0].status).toBe('submitted');
});
});
