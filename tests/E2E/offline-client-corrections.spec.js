import { test, expect } from '@playwright/test';
import { readFileSync } from 'node:fs';
import path from 'node:path';

import { resetIsolatedCache } from './reset-isolated-cache.js';

const fixture = () => JSON.parse(readFileSync(path.join(process.env.TU_E2E_RUNTIME, 'fixture.json'), 'utf8'));

test.beforeEach(async ({ context }) => {
    resetIsolatedCache();
    await context.route('**/*', (route) => {
        const origin = new URL(route.request().url()).origin;
        return ['http://127.0.0.1:1377', 'http://127.0.0.1:5175'].includes(origin)
            ? route.continue() : route.abort();
    });
});

async function login(page, who = 'citizen') {
    let current = await (await page.request.get('/reports/offline-api/context')).json();
    if (current.role !== 'guest') {
        await page.request.post('/logout', { headers: { 'X-CSRF-TOKEN': current.csrf_token } });
        current = await (await page.request.get('/reports/offline-api/context')).json();
    }
    const response = await page.request.post('/login', { headers: { Accept: 'application/json', 'X-CSRF-TOKEN': current.csrf_token },
        data: { email: fixture().accounts[who].email, password: fixture().password } });
    expect(response.ok(), 'HTTP status: ' + response.status()).toBe(true);
}
async function shell(page) {
    await page.goto('/offline-report.html');
    await expect(page.locator('[data-continue]')).toBeEnabled();
}
async function enterOffline(page, context) {
    await context.setOffline(true);
    await page.evaluate(() => window.dispatchEvent(new Event('offline')));
    await page.locator('[data-email]').fill(fixture().accounts.citizen.email);
    await page.locator('[data-continue]').click();
    await expect(page.locator('[data-report-form]')).toBeVisible();
}
async function text(page, title) {
    await page.locator('[name=title]').fill(title);
    await page.locator('[name=description]').fill('Fictional regression description preserving private unsaved citizen input.');
}

test.describe('client corrections', () => {
    test.use({ serviceWorkers: 'block' });

    for (const fault of ['denied', 'stalled', 'unsupported']) {
        test(`credential guard remains closed with ${fault} IndexedDB`, async ({ page }) => {
            await page.addInitScript((kind) => {
                if (kind === 'unsupported') Object.defineProperty(window, 'indexedDB', { value: undefined });
                else Object.defineProperty(window, 'indexedDB', { value: { open() {
                    if (kind === 'denied') throw new DOMException('Denied fictional database', 'SecurityError');
                    return {};
                }, databases: () => new Promise(() => {}) } });
            }, fault);
            await shell(page);
            await expect(page.locator('[data-password]')).toBeEnabled();
            await page.locator('[data-email]').fill(fixture().accounts.citizen.email);
            await page.locator('[data-password]').fill('fictional-guard-sentinel');
            const requests = [];
            page.on('request', (request) => requests.push(request.url()));
            const before = page.url();
            await page.evaluate(() => {
                const form = document.querySelector('[data-login-form]');
                // Dispatch exercises the fail-closed guard even without the
                // ordinary listener, and native submit has no password name.
                form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
            });
            await expect(page).toHaveURL(before);
            expect(requests.every((url) => !url.includes('fictional-guard-sentinel'))).toBe(true);
            expect(await page.locator('[data-password]').getAttribute('name')).toBeNull();
            await expect(page.locator('[data-legacy], a[href*="offline-legacy.html"]')).toHaveCount(0);
        });
    }

    test('delayed legacy discovery never delays handler installation or exposes native password navigation', async ({ page }) => {
        await page.addInitScript(() => { indexedDB.databases = () => new Promise(() => {}); });
        await shell(page);
        await expect(page.locator('[data-password]')).toBeEnabled();
        await expect(page.locator('[data-legacy], a[href*="offline-legacy.html"]')).toHaveCount(0);
        await expect(page.locator('[data-login-form]')).toHaveAttribute('method', 'post');
    });

    test('reference initialization failure leaves no interactive credential controls', async ({ page }) => {
        await page.route('**/build/offline/reference.json', (route) => route.fulfill({ status: 503, body: '' }));
        await page.goto('/offline-report.html');
        await expect(page.locator('main')).toContainText('Connect and open');
        await expect(page.locator('input[type=password]:enabled')).toHaveCount(0);
    });

    test('delayed failed authentication preserves text and selected evidence for retry', async ({ page, context }) => {
        await shell(page);
        let release;
        const gate = new Promise((resolve) => { release = resolve; });
        await page.route('**/login', async (route) => { await gate; await route.fulfill({ status: 422, contentType: 'application/json', body: '{}' }); });
        await page.locator('[data-email]').fill(fixture().accounts.citizen.email);
        await page.locator('[data-password]').fill('fictional-invalid-authentication');
        const pending = page.waitForRequest((request) => new URL(request.url()).pathname === '/login');
        await page.locator('[data-continue]').click();
        await pending;
        await text(page, 'Fictional unsaved after authentication started');
        await page.locator('[data-files]').setInputFiles(fixture().files.pdf);
        release();
        await expect(page.locator('[data-status]')).toContainText('Login required');
        await expect(page.locator('[name=title]')).toHaveValue('Fictional unsaved after authentication started');
        expect(await page.locator('[data-files]').evaluate((input) => input.files.length)).toBe(1);
        await expect(page.locator('[data-password]')).toHaveValue('');
        await page.unroute('**/login');
        // A mistyped account during retry must not implicitly switch away from
        // the pending author's live input or File objects.
        await page.locator('[data-email]').fill('fictional-mistyped-account@example.test');
        await page.locator('[data-password]').fill('fictional-invalid-retry-password');
        await page.locator('[data-continue]').click();
        await expect(page.locator('[data-status]')).toContainText('Login required');
        await expect(page.locator('[name=title]')).toHaveValue('Fictional unsaved after authentication started');
        expect(await page.locator('[data-files]').evaluate((input) => input.files.length)).toBe(1);
        await expect(page.locator('[data-password]')).toHaveValue('');
        await page.locator('[data-email]').fill(fixture().accounts.citizen.email);
        await page.locator('[data-password]').fill(fixture().password);
        await page.locator('[data-continue]').click();
        await expect(page.locator('[data-verification]')).toContainText('Account verified');
        await expect(page.locator('[name=title]')).toHaveValue('Fictional unsaved after authentication started');
        await expect(page.locator('[data-file-list]')).toContainText('fictional.pdf');
    });

    test('different account revokes dirty editor immediately and preserves original owner input', async ({ page, context }) => {
        await login(page);
        await shell(page);
        await expect(page.locator('[data-report-form]')).toBeVisible();
        await text(page, 'Fictional owner-only unsaved text');
        await page.locator('[data-files]').setInputFiles(fixture().files.pdf);
        await login(page, 'other');
        await page.evaluate(() => window.dispatchEvent(new Event('online')));
        await expect(page.locator('[data-status]')).toContainText('Login required');
        await expect(page.locator('[data-editor]')).toBeHidden();
        await expect(page.locator('[name=title]')).toHaveValue('');
        await expect(page.locator('[data-password]')).toHaveValue('');
        await expect(page.locator('body')).not.toContainText('Fictional owner-only unsaved text');
        await login(page);
        await page.evaluate(() => window.dispatchEvent(new Event('online')));
        await expect(page.locator('[data-report-form]')).toBeVisible();
        await expect(page.locator('[name=title]')).toHaveValue('Fictional owner-only unsaved text');
        await expect(page.locator('[data-file-list]')).toContainText('fictional.pdf');
    });

    test('legacy account vault is rediscovered after logout and normal same-account login', async ({ page }) => {
        await login(page);
        await shell(page);
        const saved = await page.evaluate(async () => {
            const context = await (await fetch('/reports/offline-api/context')).json();
            const { unlockVault } = await import('/build/offline/storage.js');
            const vault = await unlockVault(context.owner, 'Fictional legacy passphrase 2026');
            const record = await vault.save({ payload: { title: 'Fictional retained account vault' }, files: [new File(['fictional preserved evidence'], 'legacy.pdf', { type: 'application/pdf' })] });
            vault.lock();
            await fetch('/logout', { method: 'POST', headers: { 'X-CSRF-TOKEN': context.csrf_token } });
            localStorage.removeItem('truth-uncovered-offline-owner');
            return { owner: context.owner, id: record.id };
        });
        await login(page);
        await page.addInitScript(() => { indexedDB.databases = () => Promise.reject(new Error('Optional enumeration denied')); });
        await page.goto('/offline-legacy.html');
        await expect(page.locator('[data-vault-choice]')).toHaveValue(saved.owner);
        await page.locator('[data-passphrase]').fill('Fictional legacy passphrase 2026');
        await page.locator('[data-unlock]').click();
        await expect(page.locator('body')).toContainText('Fictional retained account vault');
        await login(page, 'other');
        await page.reload();
        await expect(page.locator(`[data-vault-choice] option[value="${saved.owner}"]`)).toHaveCount(0);
    });

    test('waiting update and controller change retain input and pause synchronization until save and reload', async ({ page, context }) => {
        await login(page);
        await shell(page);
        await expect(page.locator('[data-report-form]')).toBeVisible();
        await text(page, 'Fictional update transition input');
        await page.locator('[data-files]').setInputFiles(fixture().files.pdf);
        await page.evaluate(() => {
            window.__activated = 0;
            window.dispatchEvent(new CustomEvent('truth-uncovered:update-available', { detail: { activate: () => window.__activated++ } }));
        });
        await expect(page.locator('[data-status]')).toContainText('Synchronization is paused');
        await expect(page.locator('[data-update-notice]')).toBeVisible();
        await expect(page.locator('[data-update-notice]')).toContainText('An app update is ready');
        expect(await page.evaluate(() => window.__activated)).toBe(0);
        const readiness = await page.evaluate(() => { const detail = {}; dispatchEvent(new CustomEvent('truth-uncovered:update-prepare', { detail })); return detail.ready; });
        expect(readiness).toBe(false);
        await expect(page.locator('[name=title]')).toHaveValue('Fictional update transition input');
        await page.locator('[data-update]').click();
        await expect.poll(() => page.evaluate(() => window.__activated)).toBe(1);
        // Saving and normal status updates must not hide the waiting update.
        await expect(page.locator('[data-status]')).toContainText('Draft saved');
        await expect(page.locator('[data-update-notice]')).toBeVisible();
        await page.locator('[data-lang=bn]').click();
        await expect(page.locator('[data-update-notice]')).toContainText('অ্যাপের হালনাগাদ প্রস্তুত');
        await expect(page.locator('[data-update]')).toBeVisible();
        await page.evaluate(() => dispatchEvent(new CustomEvent('truth-uncovered:update-required')));
        await expect(page.locator('[data-update]')).toBeVisible();
    });

    test('a provisional live draft requires this page to verify credentials despite an ambient same-email session', async ({ page, context }) => {
        await shell(page);
        await enterOffline(page, context);
        await text(page, 'Fictional provisional author confirmation');
        await page.locator('[data-save]').click();
        await expect(page.locator('[data-status]')).toContainText('Draft saved');
        await login(page);
        await context.setOffline(false);
        await page.evaluate(() => dispatchEvent(new Event('online')));
        await expect(page.locator('[data-login-form]')).toBeVisible();
        await expect(page.locator('[data-password]')).toBeEnabled();
        const before = await page.evaluate(async () => {
            const { workspaceHints } = await import('/build/offline/simple-storage.js');
            return (await workspaceHints(document.querySelector('[data-email]').value)).map((meta) => meta.accountId);
        });
        expect(before).toEqual([null]);
        await page.locator('[data-password]').fill(fixture().password);
        await page.locator('[data-continue]').click();
        await expect(page.locator('[data-status]')).toContainText('Draft saved to your account');
    });

    test('service worker requires readiness from every tab before activating an update', async () => {
        // Execute the actual worker message handler with a deterministic client
        // transport. This covers the cross-tab barrier without forcing reloads.
        const { runInNewContext } = await import('node:vm');
        const handlers = new Map();
        let activated = 0;
        let dirty = true;
        const self = { location: { origin: 'https://fictional.example.test' },
            addEventListener: (type, handler) => handlers.set(type, handler),
            skipWaiting: async () => { activated++; },
            clients: { matchAll: async () => ['clean', 'editor'].map((id) => ({ id,
                postMessage: (message) => handlers.get('message')({ source: { id, url: 'https://fictional.example.test/offline-report.html' },
                    data: { type: 'UPDATE_READY', token: message.token, ready: id === 'clean' || !dirty } }) })) } };
        runInNewContext(readFileSync('public/sw.js', 'utf8'), { self, URL, crypto: { randomUUID: () => 'fictional-update-token' }, setTimeout, clearTimeout });
        const request = () => new Promise((resolve, reject) => handlers.get('message')({ source: { url: 'https://fictional.example.test/offline-report.html' },
            data: { type: 'ACTIVATE_UPDATE' }, waitUntil: (work) => work.then(resolve, reject) }));
        await request();
        expect(activated).toBe(0);
        dirty = false;
        await request();
        expect(activated).toBe(1);
    });

    test('validation, focus and accessible shell labels follow English and Bangla', async ({ page, context }) => {
        await shell(page);
        await enterOffline(page, context);
        await expect(page.locator('[name=category]')).toBeFocused();
        await page.locator('[data-submit]').click();
        await expect(page.locator('[name=category]')).toBeFocused();
        await expect(page.locator('[name=category]')).toHaveAttribute('aria-invalid', 'true');
        await expect(page.locator('[name=category]')).toHaveAttribute('aria-describedby', 'offline-category-error');
        await expect(page.locator('#offline-category-error')).not.toBeEmpty();
        await page.locator('[data-lang=bn]').click();
        await expect(page).toHaveTitle('ঘটনার রিপোর্ট করুন | Truth Uncovered');
        await expect(page.locator('[data-aria=language]')).toHaveAttribute('aria-label', 'ভাষা');
        await page.locator('[data-switch-account]').click();
        await expect(page.locator('[data-email]')).toBeFocused();
        await expect(page.locator('[data-password]')).toBeDisabled();
    });
});

test.describe('online POST bridge corrections', () => {
    test.use({ serviceWorkers: 'block' });
    for (const preparation of ['never-enrolled', 'forgotten']) {
        test(`online bridge preserves input and refuses durable save on a ${preparation} device`, async ({ page }) => {
            const readState = async () => {
                const response = await page.request.get('/__e2e/state', { headers: { 'X-E2E-Key': fixture().control } });
                expect(response.status(), 'Isolated state HTTP status').toBe(200);
                return response.json();
            };
            const cachedEnrollment = () => page.evaluate(async () => (await import('/build/offline/simple-storage.js')).deviceEnrollment());
            const before = await readState();
            if (preparation === 'never-enrolled') {
                // A real normal login cannot make unavailable recovery setup
                // magically durable. This is a network failure, not auth data.
                await page.route('**/reports/offline-api/enrollment', (route) => route.fulfill({ status: 503, json: { code: 'RECOVERY_UNAVAILABLE' } }));
            }
            await login(page);
            if (preparation === 'forgotten') {
                await page.goto('/offline-report.html');
                await expect.poll(async () => (await cachedEnrollment())?.account_id).toBe(fixture().accounts.citizen.account_id);
                await page.locator('[data-forget-enrollment]').click();
                await page.locator('[data-dialog-confirm]').click();
                await expect.poll(cachedEnrollment).toBeNull();
            }
            await page.goto('/reports/create');
            const form = page.locator('#report-wizard form');
            await expect(form).toHaveAttribute('data-offline-bridge-ready', 'true');
            const title = `Fictional preserved ${preparation} bridge input`;
            await form.locator('[name=category]').selectOption('Hazard');
            await form.locator('[name=title]').fill(title);
            await form.locator('[name=description]').fill('Fictional report retained in the original online form when durable offline preparation has not been authorized.');
            await page.locator('#wizard-next').click();
            await form.locator('[name=incident_date]').fill('2026-01-01');
            await form.locator('[name=division]').selectOption('Dhaka');
            await form.locator('[name=district]').selectOption('Gazipur');
            await page.locator('#wizard-next').click();
            expect(await cachedEnrollment()).toBeNull();
            await page.route('**/reports/offline-api/context', (route) => route.abort('connectionrefused'));
            await form.locator('[name=action][value=submit]').click();
            await page.locator('[data-dialog-confirm]').click();
            await expect(page.locator('.tu-toast--error')).toContainText('Durable offline recovery also requires an authenticated online visit');
            await expect(form.locator('[name=title]')).toHaveValue(title);
            await expect(form.locator('[name=title]')).toBeEnabled();
            const pending = await page.evaluate(() => new Promise((resolve, reject) => {
                const request = indexedDB.open('truth-uncovered-simple-offline');
                request.onsuccess = () => {
                    const db = request.result;
                    const stores = ['reports', 'workspaces'];
                    const transaction = db.transaction(stores);
                    const counts = {};
                    for (const store of stores) {
                        const count = transaction.objectStore(store).count();
                        count.onsuccess = () => { counts[store] = count.result; };
                    }
                    transaction.oncomplete = () => { db.close(); resolve(counts); };
                    transaction.onabort = () => { db.close(); reject(transaction.error); };
                };
                request.onerror = () => reject(request.error);
            }));
            expect(pending).toEqual({ reports: 0, workspaces: 0 });
            expect((await readState()).reports).toEqual(before.reports);
        });
    }

    test('online form preserves a blocked update readiness decision', async ({ page }) => {
        await login(page);
        await page.goto('/reports/create');
        await expect(page.locator('#report-wizard form')).toHaveAttribute('data-offline-bridge-ready', 'true');
        await page.locator('[name=title]').fill('Fictional unsaved ordinary online form');
        const ready = await page.evaluate(() => {
            const detail = { ready: false };
            dispatchEvent(new CustomEvent('truth-uncovered:update-prepare', { detail }));
            return detail.ready;
        });
        expect(ready).toBe(false);
        await expect(page.locator('[name=title]')).toHaveValue('Fictional unsaved ordinary online form');
    });
    for (const mode of ['request-failed', 'response-lost']) {
        test(`online report input survives ${mode} after successful connectivity preflight`, async ({ page }) => {
            await login(page);
            await page.goto('/reports/create');
            const form = page.locator('#report-wizard form');
            await expect(form).toHaveAttribute('data-offline-bridge-ready', 'true');
            const uuid = await form.locator('[name=client_draft_uuid]').inputValue();
            await form.locator('[name=category]').selectOption('Hazard');
            await form.locator('[name=title]').fill(`Fictional online POST ${mode}`);
            await form.locator('[name=description]').fill('Fictional report preserving input across a failed report POST after the connectivity check succeeded.');
            await page.locator('#wizard-next').click();
            await form.locator('[name=incident_date]').fill('2026-01-01');
            await form.locator('[name=division]').selectOption('Dhaka');
            await form.locator('[name=district]').selectOption('Gazipur');
            await page.locator('#wizard-next').click();
            let intercepted = false;
            await page.route('**/reports', async (route) => {
                if (route.request().method() !== 'POST' || intercepted) { await route.continue(); return; }
                intercepted = true;
                if (mode === 'response-lost') expect((await route.fetch()).ok()).toBe(true);
                await route.abort('connectionreset');
            });
            await form.locator('[name=action][value=submit]').click();
            await page.locator('[data-dialog-confirm]').click();
            await expect(page).toHaveURL(/\/reports$/, { timeout: 40_000 });
            expect(intercepted).toBe(true);
            const state = await (await page.request.get('/__e2e/state', { headers: { 'X-E2E-Key': fixture().control } })).json();
            const matches = state.reports.filter((report) => report.client_draft_uuid === uuid);
            expect(matches).toHaveLength(1);
            expect(matches[0].status).toBe('submitted');
        });
    }
});
