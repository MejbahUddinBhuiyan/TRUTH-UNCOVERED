import { test, expect } from '@playwright/test';
import { readFileSync } from 'node:fs';
import path from 'node:path';
import { resetIsolatedCache } from './reset-isolated-cache.js';

// All data and browser storage belong to the existing isolated E2E server.
const fixture = () => JSON.parse(readFileSync(path.join(process.env.TU_E2E_RUNTIME, 'fixture.json'), 'utf8'));
test.use({ serviceWorkers: 'block' });
test.beforeEach(() => resetIsolatedCache());

async function current(page) {
    return (await page.request.get('/reports/offline-api/context')).json();
}

async function login(page) {
    const session = await current(page);
    const response = await page.request.post('/login', {
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': session.csrf_token },
        data: { email: fixture().accounts.citizen.email, password: fixture().password },
    });
    expect(response.ok(), 'Normal isolated credential login').toBe(true);
}

async function shell(page) {
    await page.goto('/offline-report.html');
    await expect(page.locator('[data-continue]')).toBeEnabled();
}

async function state(page) {
    const response = await page.request.get('/__e2e/state', { headers: { 'X-E2E-Key': fixture().control } });
    expect(response.status()).toBe(200);
    return response.json();
}

async function snapshot(page) {
    return page.evaluate(() => new Promise((resolve, reject) => {
        const encode = (value) => {
            if (value instanceof ArrayBuffer) return Array.from(new Uint8Array(value));
            if (ArrayBuffer.isView(value)) return Array.from(new Uint8Array(value.buffer, value.byteOffset, value.byteLength));
            if (Array.isArray(value)) return value.map(encode);
            if (value && typeof value === 'object') return Object.fromEntries(Object.entries(value).map(([key, entry]) => [key, encode(entry)]));
            return value;
        };
        const request = indexedDB.open('truth-uncovered-simple-offline');
        request.onerror = () => reject(request.error);
        request.onsuccess = () => {
            const db = request.result;
            const transaction = db.transaction(['reports', 'workspaces']);
            const output = {};
            for (const store of ['reports', 'workspaces']) {
                const read = transaction.objectStore(store).getAll();
                read.onsuccess = () => { output[store] = encode(read.result); };
            }
            transaction.oncomplete = () => { db.close(); resolve(output); };
            transaction.onabort = () => { db.close(); reject(transaction.error); };
        };
    }));
}

async function translation(page, locale, key) {
    return page.evaluate(async ({ locale, key }) => (await import('/build/offline/simple-i18n.js')).t(locale, key), { locale, key });
}

function payload(title) {
    return { title, description: 'Fictional isolated final cleanup regression report.', category: 'Hazard', incident_date: '2026-01-01',
        division: 'Dhaka', district: 'Gazipur', upazila_or_location: 'Fictional regression location', identity_preference: 'anonymous' };
}

async function seedBound(page, titles) {
    return page.evaluate(async (reports) => {
        const session = await (await fetch('/reports/offline-api/context')).json();
        const { createWorkspace } = await import('/build/offline/simple-storage.js');
        const saved = [];
        for (const payload of reports) {
            const workspace = await createWorkspace(session.email, { ...session, reachable: true });
            const record = await workspace.save({ payload });
            saved.push({ workspaceId: workspace.meta.id, reportId: record.id });
            workspace.lock();
        }
        return saved;
    }, titles.map(payload));
}

test('normal citizen pages omit legacy recovery while direct legacy recovery remains available', async ({ page }) => {
    await login(page);
    for (const url of ['/dashboard', '/reports', '/reports/create', '/offline-report.html']) {
        await page.goto(url);
        await expect(page.locator('a[href*="offline-legacy.html"], [data-legacy]')).toHaveCount(0);
        await expect(page.getByText('Offline Reporting Vault', { exact: true })).toHaveCount(0);
        await expect(page.getByText('Recover earlier saved drafts', { exact: true })).toHaveCount(0);
    }
    await page.locator('[data-lang=bn]').click();
    await expect(page.locator('a[href*="offline-legacy.html"], [data-legacy]')).toHaveCount(0);
    await expect(page.getByText('আগের সংরক্ষিত খসড়া উদ্ধার করুন', { exact: true })).toHaveCount(0);
    await page.goto('/offline-legacy.html');
    await expect(page.locator('[data-passphrase]')).toBeVisible();
    await expect(page.locator('[data-unlock]')).toBeVisible();
});

for (const [locale, empty, one, many] of [
    ['en', 'No pending offline reports', '1 offline report pending synchronization', '2 offline reports pending synchronization'],
    ['bn', 'কোনো অফলাইন রিপোর্ট সমন্বয়ের অপেক্ষায় নেই', '১টি অফলাইন রিপোর্ট সমন্বয়ের অপেক্ষায় আছে', '২টি অফলাইন রিপোর্ট সমন্বয়ের অপেক্ষায় আছে'],
]) {
    test(`${locale} synchronization summary describes zero, one and multiple pending reports`, async ({ page }) => {
        await login(page);
        await shell(page);
        await expect(page.locator('[data-report-form]')).toBeVisible();
        await page.locator(`[data-lang=${locale}]`).click();
        await expect(page.locator('[data-pending-count]')).toHaveText(empty);
        await page.route('**/reports/offline-api/context', (route) => route.abort('connectionrefused'));
        await page.evaluate(() => dispatchEvent(new Event('offline')));
        for (const [index, expected] of [[1, one], [2, many]]) {
            if (index === 2) await page.locator('[data-new]').click();
            await page.locator('[name=title]').fill(`Fictional ${locale} pending report ${index}`);
            await page.locator('[data-save]').click();
            await expect(page.locator('[data-pending-count]')).toHaveText(expected);
        }
        expect((await snapshot(page)).reports).toHaveLength(2);
    });
}

test('lost historical keys receive a separate localized notice and do not block a healthy new report', async ({ page }) => {
    await shell(page);
    await page.evaluate(async (email) => {
        const { createWorkspace } = await import('/build/offline/simple-storage.js');
        const workspace = await createWorkspace(email);
        await workspace.save({ payload: { title: 'Fictional preserved historical ciphertext' } });
        workspace.lock();
    }, fixture().accounts.citizen.email);
    const encrypted = await snapshot(page);
    await login(page);
    await page.reload();
    await expect(page.locator('[data-report-form]')).toBeVisible();
    const warning = page.locator('[data-recovery-notice]');
    await expect(warning).toHaveText(await translation(page, 'en', 'historical_unrecoverable'));
    await expect(warning).toContainText('Signing in cannot recover that lost key');
    await expect(page.locator('[data-status]')).not.toContainText('could not be reopened');
    for (const locale of ['bn', 'en']) {
        await page.locator(`[data-lang=${locale}]`).click();
        await expect(warning).toHaveText(await translation(page, locale, 'historical_unrecoverable'));
    }
    expect(await snapshot(page)).toEqual(encrypted);
    const before = await state(page);
    const form = page.locator('[data-report-form]');
    for (const [name, value] of Object.entries(payload('Fictional healthy report beside historical ciphertext'))) {
        const control = form.locator(`[name=${name}]`);
        if (await control.evaluate((node) => node.tagName === 'SELECT')) await control.selectOption(value);
        else await control.fill(value);
    }
    await page.locator('[data-files]').setInputFiles(fixture().files.pdf);
    await page.locator('[data-submit]').click();
    await page.locator('[data-dialog-confirm]').click();
    await expect(page.locator('[data-status]')).toContainText('Report submitted successfully');
    const after = await state(page);
    expect(after.reports).toHaveLength(before.reports.length + 1);
    expect(after.reports.at(-1).evidence_count).toBe(1);
    const remaining = await snapshot(page);
    expect(remaining.reports).toEqual(encrypted.reports);
    expect(remaining.workspaces.filter((entry) => encrypted.workspaces.some((old) => old.id === entry.id))).toEqual(encrypted.workspaces);
    await expect(warning).toHaveText(await translation(page, 'en', 'historical_unrecoverable'));
    await page.goto('/dashboard');
    await expect(page.locator('[data-recovery-notice]')).toHaveText(await translation(page, 'en', 'historical_unrecoverable'));
    await expect(page.locator('[data-offline-pending-count]')).toHaveText('No pending offline reports');
});

test('temporary recovery failure stays separate from healthy synchronization and retries without another login', async ({ page }) => {
    await login(page);
    await shell(page);
    await expect(page.locator('[data-report-form]')).toBeVisible();
    const [blocked, healthy] = await seedBound(page, ['Fictional temporarily unavailable recovery', 'Fictional healthy recovery neighbor']);
    const encrypted = await snapshot(page);
    await page.route('**/reports/offline-api/recover-key', (route) => route.request().postDataJSON().workspace_id === blocked.workspaceId
        ? route.fulfill({ status: 503, json: { code: 'RECOVERY_UNAVAILABLE' } }) : route.continue());
    await page.reload();
    await expect(page.locator('[data-recovery-notice]')).toHaveText(await translation(page, 'en', 'recovery_failed'));
    await expect(page.locator('[data-recovery-notice]')).not.toContainText(/sign in|password|lost key/i);
    await expect.poll(async () => (await state(page)).reports.some((report) => report.client_draft_uuid === healthy.reportId)).toBe(true);
    await expect(page.locator('[data-status]')).toContainText('Draft saved to your account');
    expect((await snapshot(page)).reports).toEqual(encrypted.reports.filter((report) => report.id === blocked.reportId));
    await page.locator('[data-lang=bn]').click();
    await expect(page.locator('[data-recovery-notice]')).toHaveText(await translation(page, 'bn', 'recovery_failed'));
    await page.locator('[data-lang=en]').click();
    await page.unroute('**/reports/offline-api/recover-key');
    let logins = 0;
    page.on('request', (request) => { if (request.method() === 'POST' && /\/(login|reauthenticate)$/.test(new URL(request.url()).pathname)) logins++; });
    await page.locator('[data-retry]').click();
    await expect.poll(async () => (await state(page)).reports.some((report) => report.client_draft_uuid === blocked.reportId)).toBe(true);
    await expect(page.locator('[data-recovery-notice]')).toBeHidden();
    expect(logins).toBe(0);
    // Recovery and the server commit precede the authenticated response and
    // exact-revision local acknowledgment. Wait for that cleanup to finish.
    await expect.poll(async () => (await snapshot(page)).reports.length).toBe(0);
    expect((await snapshot(page)).reports).toHaveLength(0);
});

test('a genuine recovery authentication failure uses the login status and preserves encrypted reports', async ({ page }) => {
    await login(page);
    await shell(page);
    await expect(page.locator('[data-report-form]')).toBeVisible();
    await seedBound(page, ['Fictional authentication protected recovery']);
    const encrypted = await snapshot(page);
    await page.route('**/reports/offline-api/recover-key', (route) => route.fulfill({ status: 401, json: { code: 'AUTH_REQUIRED' } }));
    await page.reload();
    await expect(page.locator('[data-status]')).toContainText('Login required');
    await expect(page.locator('[data-login-form]')).toBeVisible();
    await expect(page.locator('[data-recovery-notice]')).toBeHidden();
    expect(await snapshot(page)).toEqual(encrypted);
    await page.unroute('**/reports/offline-api/recover-key');
    await page.locator('[data-retry]').click();
    await expect(page.locator('[data-status]')).toContainText('Draft saved to your account');
});

test('malformed bound metadata is not mislabeled as a historical lost unbound key', async ({ page }) => {
    await login(page);
    await shell(page);
    await expect(page.locator('[data-report-form]')).toBeVisible();
    const [saved] = await seedBound(page, ['Fictional malformed bound recovery metadata']);
    // Damage only a fictional isolated fixture's envelope metadata; the original
    // report ciphertext remains intact and no production browser is accessed.
    await page.evaluate((id) => new Promise((resolve, reject) => {
        const request = indexedDB.open('truth-uncovered-simple-offline');
        request.onsuccess = () => {
            const db = request.result;
            const transaction = db.transaction('workspaces', 'readwrite');
            const store = transaction.objectStore('workspaces');
            const read = store.get(id);
            read.onsuccess = () => { store.put({ ...read.result, wrappedKey: null }); };
            transaction.oncomplete = () => { db.close(); resolve(); };
            transaction.onabort = () => { db.close(); reject(transaction.error); };
        };
        request.onerror = () => reject(request.error);
    }), saved.workspaceId);
    const encrypted = await snapshot(page);
    await page.reload();
    await expect(page.locator('[data-recovery-notice]')).toHaveText(await translation(page, 'en', 'recovery_failed'));
    await expect(page.locator('[data-recovery-notice]')).not.toContainText(/saved without an account|lost key|signing in/i);
    await expect(page.locator('[data-report-form]')).toBeVisible();
    expect(await snapshot(page)).toEqual(encrypted);
});
