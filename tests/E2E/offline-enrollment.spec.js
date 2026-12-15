import { test, expect, chromium } from '@playwright/test';
import { readFileSync, mkdirSync } from 'node:fs';
import { randomBytes } from 'node:crypto';
import path from 'node:path';
import { resetIsolatedCache } from './reset-isolated-cache.js';

// Every account, key, database and persistent browser profile used here belongs
// to offline-browser-server.mjs's guarded disposable runtime.
const baseURL = 'http://127.0.0.1:1377';
const database = 'truth-uncovered-simple-offline';
const fixture = () => JSON.parse(readFileSync(path.join(process.env.TU_E2E_RUNTIME, 'fixture.json'), 'utf8'));

test.beforeEach(() => resetIsolatedCache());

async function state(page) {
    const response = await page.request.get(`${baseURL}/__e2e/state`, { headers: { 'X-E2E-Key': fixture().control } });
    expect(response.status(), 'Isolated state HTTP status').toBe(200);
    return response.json();
}

async function account(page, action = 'create', id) {
    const response = await page.request.post(`${baseURL}/__e2e/enrollment-account`, {
        headers: { 'X-E2E-Key': fixture().control }, data: { action, id },
    });
    expect(response.status(), `Isolated ${action} fixture HTTP status`).toBe(200);
    return response.json();
}

async function session(page) {
    const response = await page.request.get(`${baseURL}/reports/offline-api/context`);
    expect(response.status(), 'Session context HTTP status').toBe(200);
    return response.json();
}

async function loginRequest(page, owner) {
    let current = await session(page);
    if (current.role !== 'guest') {
        const logout = await page.request.post(`${baseURL}/logout`, { headers: { 'X-CSRF-TOKEN': current.csrf_token } });
        expect(logout.status(), 'Logout HTTP status').toBe(200);
        current = await session(page);
    }
    const response = await page.request.post(`${baseURL}/login`, {
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': current.csrf_token },
        data: { email: owner.email, password: fixture().password },
    });
    expect(response.status(), 'Normal credential login HTTP status').toBe(200);
    expect((await response.json()).authenticated).toBe(true);
}

async function snapshot(page) {
    return page.evaluate(async (name) => {
        const encode = (value) => {
            if (value instanceof ArrayBuffer) return Array.from(new Uint8Array(value));
            if (ArrayBuffer.isView(value)) return Array.from(new Uint8Array(value.buffer, value.byteOffset, value.byteLength));
            if (Array.isArray(value)) return value.map(encode);
            if (value && typeof value === 'object') return Object.fromEntries(Object.entries(value).map(([key, entry]) => [key, encode(entry)]));
            return value;
        };
        return new Promise((resolve, reject) => {
            const request = indexedDB.open(name);
            request.onerror = () => reject(request.error);
            request.onsuccess = () => {
                const db = request.result;
                const stores = ['reports', 'workspaces'].filter((store) => db.objectStoreNames.contains(store));
                if (!stores.length) { db.close(); resolve({ reports: [], workspaces: [] }); return; }
                const output = {};
                const transaction = db.transaction(stores, 'readonly');
                for (const store of stores) {
                    const read = transaction.objectStore(store).getAll();
                    read.onsuccess = () => { output[store] = encode(read.result); };
                }
                transaction.oncomplete = () => { db.close(); resolve(output); };
                transaction.onabort = () => { db.close(); reject(transaction.error); };
            };
        });
    }, database);
}

async function enrollment(page) {
    return page.evaluate(async () => (await import('/build/offline/simple-storage.js')).deviceEnrollment());
}

function diagnostics(page, info) {
    const responses = [];
    page.on('response', async (response) => {
        const pathname = new URL(response.url()).pathname;
        if (!pathname.startsWith('/reports/offline-api/') && pathname !== '/login') return;
        const data = await response.json().catch(() => ({}));
        responses.push({ path: pathname, status: response.status(), code: data.code || null, role: data.role,
            client_uuid: data.data?.client_uuid, complete: data.data?.sync_complete, state: data.data?.status,
            uploaded: data.data?.attachments?.map((entry) => Boolean(entry.uploaded)) });
    });
    return async () => {
        await info.attach('sanitized-enrollment-http-statuses', { body: JSON.stringify(responses), contentType: 'application/json' });
    };
}

async function visitEnrolled(page, owner, { worker = false } = {}) {
    // A normal online credential login and dashboard visit must be sufficient;
    // no previous report, vault or passphrase is created.
    await page.goto(`${baseURL}/login`);
    await page.locator('#email').fill(owner.email);
    await page.locator('#password').fill(fixture().password);
    const authenticated = page.waitForResponse((response) => new URL(response.url()).pathname === '/login' && response.request().method() === 'POST');
    await page.locator('form').filter({ has: page.locator('#password') }).getByRole('button', { name: /^login$/i }).click();
    expect((await authenticated).status(), 'Online form login HTTP status').toBe(302);
    await expect(page).toHaveURL(/\/dashboard/);
    await expect.poll(async () => (await enrollment(page))?.account_id).toBe(owner.account_id);
    expect((await state(page)).reports.filter((entry) => entry.user_id === owner.id)).toHaveLength(0);
    await page.goto(`${baseURL}/offline-report.html`);
    await expect(page.locator('[data-report-form]')).toBeVisible();
    await expect(page.locator('[data-simple-offline]')).toHaveAttribute('data-offline-ready', 'true');
    if (worker) {
        const worker = await page.evaluate(async () => {
            const registration = await navigator.serviceWorker.register('/sw.js', { scope: '/', updateViaCache: 'none' });
            const ready = await Promise.race([
                navigator.serviceWorker.ready.then(() => true),
                new Promise((resolve) => setTimeout(() => resolve(false), 15_000)),
            ]);
            return { ready, installing: registration.installing?.state, waiting: registration.waiting?.state,
                active: registration.active?.state, caches: await caches.keys() };
        });
        expect(worker, 'Public service worker must finish installation before an offline browser restart.').toMatchObject({ ready: true });
        await page.reload();
        await expect.poll(() => page.evaluate(() => Boolean(navigator.serviceWorker.controller))).toBe(true);
    }
    await page.goto(`${baseURL}/dashboard`);
    await page.locator('form[action$="/logout"]:visible button').first().click();
    await expect(page).toHaveURL(`${baseURL}/`);
    await page.goto(`${baseURL}/offline-report.html`);
    await expect(page.locator('[data-login-form]')).toBeVisible();
    expect((await session(page)).role).toBe('guest');
    expect((await enrollment(page)).account_id).toBe(owner.account_id);
}

async function offlineEntry(page, context, owner) {
    await context.setOffline(true);
    await page.evaluate(() => dispatchEvent(new Event('offline')));
    await page.locator('[data-email]').fill(owner.email);
    await page.locator('[data-continue]').click();
    await expect(page.locator('[data-report-form]')).toBeVisible();
}

async function write(page, title, { queued = true, evidence = true, expectedReports = 1 } = {}) {
    const form = page.locator('[data-report-form]');
    await form.locator('[name=category]').selectOption('Hazard');
    await form.locator('[name=title]').fill(title);
    await form.locator('[name=description]').fill('Fictional isolated enrollment regression report with encrypted evidence.');
    await form.locator('[name=incident_date]').fill('2026-01-01');
    await form.locator('[name=division]').selectOption('Dhaka');
    await form.locator('[name=district]').selectOption('Gazipur');
    await form.locator('[name=upazila_or_location]').fill('Fictional enrollment location');
    await form.locator('[name=identity_preference]').selectOption('anonymous');
    if (evidence) await page.locator('[data-files]').setInputFiles(fixture().files.pdf);
    await page.locator(queued ? '[data-submit]' : '[data-save]').click();
    if (queued) await page.locator('[data-dialog-confirm]').click();
    await expect(page.locator('[data-status]')).toContainText(queued ? 'Report saved on this device' : 'Draft saved');
    const encrypted = await snapshot(page);
    expect(encrypted.reports).toHaveLength(expectedReports);
    expect(encrypted.reports[0].attachments).toHaveLength(evidence ? 1 : 0);
    expect(JSON.stringify(encrypted)).not.toContain(title);
    expect(JSON.stringify(encrypted)).not.toContain('fictional.pdf');
    expect(JSON.stringify(encrypted)).not.toContain(fixture().password);
    await expect(page.locator('[data-pending-count]')).toHaveText(expectedReports === 1
        ? '1 offline report pending synchronization' : `${expectedReports} offline reports pending synchronization`);
    return encrypted;
}

async function reconnect(page, context) {
    await context.setOffline(false);
    await page.evaluate(() => dispatchEvent(new Event('online')));
    await expect(page.locator('[data-connection]')).toContainText('Connected to the server');
}

async function authenticateWorkspace(page, owner, password = fixture().password) {
    await expect(page.locator('[data-login-form]')).toBeVisible();
    await expect(page.locator('[data-password]')).toBeEnabled();
    await page.locator('[data-email]').fill(owner.email);
    await page.locator('[data-password]').fill(password);
    const response = page.waitForResponse((entry) => new URL(entry.url()).pathname === '/login' && entry.request().method() === 'POST');
    await page.locator('[data-continue]').click();
    const result = await response;
    expect(result.status(), 'Workspace credential login HTTP status').toBe(password === fixture().password ? 200 : 422);
    await expect(page.locator('[data-password]')).toHaveValue('');
}

async function assertAcknowledged(page, before, owner, encrypted, submitted) {
    await expect(page.locator('[data-status]')).toContainText(submitted ? 'Report submitted successfully' : 'Draft saved to your account', { timeout: 40_000 });
    const after = await state(page);
    expect(after.reports).toHaveLength(before.reports.length + 1);
    const reports = after.reports.filter((entry) => entry.user_id === owner.id);
    expect(reports).toHaveLength(1);
    expect(reports[0].client_draft_uuid).toBe(encrypted.reports[0].id);
    expect(reports[0].status).toBe(submitted ? 'submitted' : 'draft');
    expect(reports[0].evidence_count).toBe(encrypted.reports[0].attachments.length);
    expect(after.reports.reduce((sum, entry) => sum + entry.evidence_count, 0))
        .toBe(before.reports.reduce((sum, entry) => sum + entry.evidence_count, 0) + encrypted.reports[0].attachments.length);
    if (submitted) {
        expect(reports[0].reference).toMatch(/^TU-REP-/);
        await expect(page.locator('[data-status]')).toContainText(reports[0].reference);
    }
    expect((await snapshot(page)).reports).toHaveLength(0);
    await expect(page.locator('[data-pending-count]')).toHaveText('No pending offline reports');
    // Repeated foreground reconnects must recover the same receipt, never create
    // a new UUID, upload a second evidence item or submit a saved draft.
    await page.evaluate(() => { dispatchEvent(new Event('online')); dispatchEvent(new Event('online')); });
    const repeated = await state(page);
    expect(repeated.reports).toEqual(after.reports);
    return after;
}

test('enrollment after ordinary login survives logout and actual persistent browser closure before authentication', async ({}, info) => {
    test.setTimeout(120_000);
    // Keep the profile path short for Windows CacheStorage nested file names.
    const profile = path.join(process.env.TU_E2E_RUNTIME, 'p', `${info.project.name[0]}${randomBytes(3).toString('hex')}`);
    mkdirSync(profile, { recursive: true });
    const options = { headless: true, executablePath: info.project.use.launchOptions.executablePath, baseURL, viewport: { width: 1280, height: 900 } };
    let context = await chromium.launchPersistentContext(profile, options);
    let page = context.pages()[0] || await context.newPage();
    let attach = diagnostics(page, info);
    try {
        const owner = await account(page);
        const before = await state(page);
        await visitEnrolled(page, owner, { worker: true });
        await offlineEntry(page, context, owner);
        const encrypted = await write(page, 'Fictional persistent profile report');
        expect(encrypted.workspaces[0].accountId).toBe(owner.account_id);
        expect(encrypted.workspaces[0].wrappedKey).toBeTruthy();
        expect(encrypted.workspaces[0].enrollmentProof).toBeTruthy();
        await attach();
        const browser = context.browser();
        // This closes every window and terminates the launched browser, retaining
        // its real profile directory. It is deliberately not a reload/new page.
        await context.close();
        expect(browser?.isConnected()).toBe(false);
        context = await chromium.launchPersistentContext(profile, { ...options, offline: true });
        page = context.pages()[0] || await context.newPage();
        attach = diagnostics(page, info);
        await page.goto(`${baseURL}/offline-report.html`);
        await expect(page.locator('[data-login-form]')).toBeVisible();
        expect(await snapshot(page)).toEqual(encrypted);
        await expect(page.locator('body')).not.toContainText('Fictional persistent profile report');
        await reconnect(page, context);
        await authenticateWorkspace(page, owner, 'Fictional incorrect enrollment password');
        await expect(page.locator('[data-status]')).toContainText('password');
        expect(await snapshot(page)).toEqual(encrypted);
        expect((await state(page)).reports).toHaveLength(before.reports.length);
        await page.evaluate(async () => {
            const { notify } = await import('/build/offline/notifications.js');
            notify('Fictional unrelated retained notice', { kind: 'error', scope: 'unrelated-regression' });
            window.__newAuthToasts = 0;
            new MutationObserver((changes) => {
                for (const change of changes) for (const node of change.addedNodes) {
                    if (node.matches?.('.tu-toast--error') && !node.textContent.includes('unrelated retained notice')) window.__newAuthToasts++;
                }
            }).observe(document.body, { childList: true, subtree: true });
        });
        for (let attempt = 0; attempt < 3; attempt++) {
            const checked = page.waitForResponse((response) => new URL(response.url()).pathname === '/reports/offline-api/context');
            await page.evaluate(() => dispatchEvent(new Event('online')));
            expect((await checked).status()).toBe(200);
            await page.waitForTimeout(350);
        }
        expect(await page.evaluate(() => window.__newAuthToasts)).toBe(0);
        await authenticateWorkspace(page, owner);
        await assertAcknowledged(page, before, owner, encrypted, true);
        await expect(page.locator('.tu-toast--error')).toHaveCount(1);
        await expect(page.locator('.tu-toast--error')).toContainText('Fictional unrelated retained notice');
    } finally {
        await attach();
        await context.close();
    }
});

test('an enrolled offline saved draft synchronizes automatically after normal login without final submission', async ({ page, context }, info) => {
    const attach = diagnostics(page, info);
    const owner = await account(page);
    const before = await state(page);
    await visitEnrolled(page, owner);
    await offlineEntry(page, context, owner);
    const encrypted = await write(page, 'Fictional enrolled saved draft', { queued: false });
    await reconnect(page, context);
    await authenticateWorkspace(page, owner);
    await assertAcknowledged(page, before, owner, encrypted, false);
    await attach();
});

test('different-account recovery reveals no other-owner pending count and same-account login needs no extra authentication', async ({ page, context }, info) => {
    const attach = diagnostics(page, info);
    const owner = await account(page);
    const other = await account(page);
    const before = await state(page);
    await visitEnrolled(page, owner);
    await offlineEntry(page, context, owner);
    const encrypted = await write(page, 'Fictional durable owner-only pending report');
    await reconnect(page, context);
    await loginRequest(page, other);
    await page.goto(`${baseURL}/offline-report.html`);
    await expect(page.locator('[data-report-form]')).toBeVisible();
    await expect(page.locator('[data-pending-count]')).toHaveText('No pending offline reports');
    await expect(page.locator('body')).not.toContainText('Fictional durable owner-only pending report');
    await context.setOffline(true);
    const archived = await page.evaluate(async ({ ownerEmail, otherEmail }) => {
        const storage = await import('/build/offline/simple-storage.js');
        const owner = await storage.deviceEnrollment(ownerEmail);
        const other = await storage.deviceEnrollment(otherEmail);
        const preparation = await storage.createWorkspace(ownerEmail);
        const accountId = preparation.meta.accountId;
        preparation.lock();
        return { owner: owner?.account_id, other: other?.account_id, preparedFor: accountId };
    }, { ownerEmail: owner.email, otherEmail: other.email });
    expect(archived).toEqual({ owner: owner.account_id, other: other.account_id, preparedFor: owner.account_id });
    await context.setOffline(false);
    expect((await snapshot(page)).reports).toEqual(encrypted.reports);
    expect((await state(page)).reports).toHaveLength(before.reports.length);
    await page.goto(`${baseURL}/reports`);
    await expect(page.locator('[data-offline-pending-count]')).toHaveText('No pending offline reports');
    await loginRequest(page, owner);
    let additionalLoginRequests = 0;
    page.on('request', (request) => {
        if (request.method() === 'POST' && ['/login', '/reports/offline-api/reauthenticate'].includes(new URL(request.url()).pathname)) additionalLoginRequests++;
    });
    await page.goto(`${baseURL}/offline-report.html`);
    await assertAcknowledged(page, before, owner, encrypted, true);
    expect(additionalLoginRequests).toBe(0);
    await attach();
});

for (const action of ['revoke', 'replace']) {
    test(`${action === 'revoke' ? 'revoked enrollment' : 'deleted account and recreated email'} cannot recover or upload an earlier owner report`, async ({ page, context }, info) => {
        const attach = diagnostics(page, info);
        const owner = await account(page);
        const before = await state(page);
        await visitEnrolled(page, owner);
        await offlineEntry(page, context, owner);
        const encrypted = await write(page, `Fictional protected ${action} report`);
        await context.setOffline(false);
        const changed = await account(page, action, owner.id);
        if (action === 'replace') expect(changed.account_id).not.toBe(owner.account_id);
        if (action === 'revoke') {
            // Successful normal credentials must show revoked access, rather
            // than masquerading as a wrong password or retryable guest login.
            await reconnect(page, context);
            await authenticateWorkspace(page, changed);
            await expect(page.locator('[data-status]')).toContainText(/unavailable|revoked|no longer authorized/i);
        } else {
            await loginRequest(page, changed);
            await page.goto(`${baseURL}/offline-report.html`);
            await expect(page.locator('[data-pending-count]')).toHaveText('No pending offline reports');
        }
        await expect(page.locator('body')).not.toContainText(`Fictional protected ${action} report`);
        expect((await snapshot(page)).reports).toEqual(encrypted.reports);
        expect((await snapshot(page)).workspaces).toEqual(encrypted.workspaces);
        expect((await state(page)).reports).toHaveLength(before.reports.length);
        await attach();
    });
}

test('email changes preserve the durable enrolled owner and recover the same encrypted report', async ({ page, context }, info) => {
    const attach = diagnostics(page, info);
    const owner = await account(page);
    const before = await state(page);
    await visitEnrolled(page, owner);
    await offlineEntry(page, context, owner);
    const encrypted = await write(page, 'Fictional email-change durable report');
    await context.setOffline(false);
    const changed = await account(page, 'change-email', owner.id);
    expect(changed.account_id).toBe(owner.account_id);
    expect(changed.email).not.toBe(owner.email);
    await loginRequest(page, changed);
    await page.goto(`${baseURL}/offline-report.html`);
    await assertAcknowledged(page, before, changed, encrypted, true);
    await attach();
});

test('never-enrolled saved unbound ciphertext warns before closure and remains untouched after its live key is lost', async ({ page, context }, info) => {
    const attach = diagnostics(page, info);
    const owner = await account(page);
    const before = await state(page);
    await page.goto(`${baseURL}/offline-report.html`);
    await expect(page.locator('[data-continue]')).toBeEnabled();
    expect(await enrollment(page)).toBeNull();
    await offlineEntry(page, context, owner);
    await expect(page.locator('[data-provisional-warning]')).toBeVisible();
    await expect(page.locator('[data-provisional-warning]')).toContainText(/online|authenticated/i);
    const encrypted = await write(page, 'Fictional historical unrecoverable ciphertext');
    expect(encrypted.workspaces[0].accountId).toBeNull();
    expect(encrypted.workspaces[0].wrappedKey).toBeNull();
    expect(await page.evaluate(() => {
        const event = new Event('beforeunload', { cancelable: true });
        dispatchEvent(event);
        return event.defaultPrevented;
    })).toBe(true);
    await attach();
    // A new page has no old AES key, even after legitimate matching-email login.
    await page.close();
    await context.setOffline(false);
    const reopened = await context.newPage();
    const attachReopened = diagnostics(reopened, info);
    await loginRequest(reopened, owner);
    await reopened.goto(`${baseURL}/offline-report.html`);
    await expect(reopened.locator('[data-report-form]')).toBeVisible();
    expect(await snapshot(reopened)).toEqual(encrypted);
    expect((await state(reopened)).reports).toHaveLength(before.reports.length);
    await expect(reopened.locator('body')).not.toContainText('Fictional historical unrecoverable ciphertext');
    await attachReopened();
});

test('forgetting write-only device enrollment preserves pending encrypted records for later legitimate recovery', async ({ page, context }, info) => {
    const attach = diagnostics(page, info);
    try {
        const owner = await account(page);
        const before = await state(page);
        await visitEnrolled(page, owner);
        await offlineEntry(page, context, owner);
        const encrypted = await write(page, 'Fictional forget-device retained report');
        await expect(page.locator('[data-forget-enrollment]')).toBeVisible();
        await page.locator('[data-forget-enrollment]').click();
        await page.locator('[data-dialog-confirm]').click();
        await expect.poll(() => enrollment(page)).toBeNull();
        expect(await snapshot(page)).toEqual(encrypted);
        await context.setOffline(false);
        // Stop the old coordinator before the helper rotates the cookie jar's
        // session. Its background context request must not race this API login.
        await page.goto(`${baseURL}/__e2e/ready`);
        await loginRequest(page, owner);
        const verified = await session(page);
        expect(verified.role).toBe('citizen');
        expect(verified.account_id).toBe(owner.account_id);
        await page.goto(`${baseURL}/offline-report.html`);
        await assertAcknowledged(page, before, owner, encrypted, true);
    } finally {
        await attach();
    }
});

test('forgetting enrollment cannot extend an old workspace to create a recoverable new offline report', async ({ page, context }, info) => {
    const attach = diagnostics(page, info);
    const owner = await account(page);
    const before = await state(page);
    await visitEnrolled(page, owner);
    await offlineEntry(page, context, owner);
    const earlier = await write(page, 'Fictional encrypted report before forgetting');
    await page.locator('[data-forget-enrollment]').click();
    await page.locator('[data-dialog-confirm]').click();
    await expect.poll(() => enrollment(page)).toBeNull();
    await page.locator('[data-new]').click();
    const after = await write(page, 'Fictional new provisional report after forgetting', { expectedReports: 2 });
    expect(after.reports.find((entry) => entry.id === earlier.reports[0].id)).toEqual(earlier.reports[0]);
    const fresh = after.reports.find((entry) => entry.id !== earlier.reports[0].id);
    const unbound = after.workspaces.find((entry) => entry.id === fresh.workspaceId);
    expect(unbound.accountId).toBeNull();
    expect(unbound.wrappedKey).toBeNull();
    await expect(page.locator('[data-provisional-warning]')).toBeVisible();
    expect(await page.evaluate(() => {
        const event = new Event('beforeunload', { cancelable: true });
        dispatchEvent(event);
        return event.defaultPrevented;
    })).toBe(true);
    await context.setOffline(false);
    expect((await state(page)).reports).toHaveLength(before.reports.length);
    await attach();
});
