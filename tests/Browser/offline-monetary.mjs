import test, { after } from 'node:test';
import assert from 'node:assert/strict';
import { generateKeyPairSync, privateDecrypt, constants, randomUUID } from 'node:crypto';
import { existsSync, readFileSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { chromium, expect } from '@playwright/test';

const root = fileURLToPath(new URL('../../', import.meta.url));
const origin = 'http://localhost';
// Independent citizen-facing contract: never derive these expectations from
// reference.json or the translation key rendered by the view under test.
const monetaryDisclosure = {
    en: 'Your individual amount will never be displayed publicly. It may be included in aggregate statistics only after separate authorization and privacy checks.',
    bn: 'আপনার দেওয়া টাকার পরিমাণ আলাদাভাবে কখনো প্রকাশ করা হবে না। পৃথক অনুমোদন ও গোপনীয়তা যাচাইয়ের পর এটি সামগ্রিক পরিসংখ্যানে অন্তর্ভুক্ত হতে পারে।',
};
const outdatedMonetaryClaim = {
    en: 'This amount remains private and is not used in public statistics.',
    bn: 'এই পরিমাণ ব্যক্তিগত থাকবে এবং প্রকাশ্য পরিসংখ্যানে ব্যবহার করা হবে না।',
};
const browserPaths = {
    chrome: 'C:/Program Files/Google/Chrome/Application/chrome.exe',
    edge: 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',
};
const executablePath = process.env.TU_TEST_BROWSER
    ? browserPaths[process.env.TU_TEST_BROWSER]
    : Object.values(browserPaths).find(existsSync);
assert.ok(executablePath && existsSync(executablePath), 'The requested Chrome or Edge browser must be installed.');
// Fixture-only key and fresh browser contexts; never open a real browser profile.
const keys = generateKeyPairSync('rsa', { modulusLength: 2048, publicKeyEncoding: { type: 'spki', format: 'pem' }, privateKeyEncoding: { type: 'pkcs8', format: 'pem' } });
const account = { role: 'citizen', owner: '7', account_id: randomUUID(), email: 'monetary@example.test', csrf_token: 'fixture-csrf', offline_status: 'active', reachable: true };
const browser = await chromium.launch({ executablePath, headless: true });
after(() => browser.close());

async function fixture() {
    const context = await browser.newContext({ serviceWorkers: 'block' });
    context.setDefaultTimeout(5000);
    const state = { mode: 'ok', requests: [], reports: new Map() };
    await context.route('**/*', async (route) => {
        const url = new URL(route.request().url());
        if (url.origin !== origin) return route.abort();
        if (url.pathname === '/') return route.fulfill({ contentType: 'text/html', body: '<!doctype html><html lang="en"><body><main id="app"></main></body></html>' });
        if (/^\/build\/offline\/[a-z0-9-]+\.(js|json)$/.test(url.pathname)) return route.fulfill({
            contentType: url.pathname.endsWith('.json') ? 'application/json' : 'text/javascript',
            body: readFileSync(path.join(root, 'public', url.pathname)),
        });
        if (url.pathname === '/reports/offline-api/context') return route.fulfill({ json: account });
        if (url.pathname === '/reports/offline-api/public-key') return route.fulfill({ json: { public_key: keys.publicKey, key_id: 'a'.repeat(64), expires_at: new Date(Date.now() + 3600_000).toISOString() } });
        if (url.pathname === '/reports') return route.abort('failed');
        if (url.pathname === '/reports/offline-api/drafts/sync') {
            const body = route.request().postDataJSON();
            state.requests.push({ body, headers: route.request().headers() });
            if (state.mode === 'fail') return route.fulfill({ status: 503, json: { code: 'TEMPORARY_FAILURE' } });
            if (!state.reports.has(body.client_uuid)) state.reports.set(body.client_uuid, {
                client_uuid: body.client_uuid, client_version: body.client_version, report_uuid: randomUUID(),
                status: 'synced', reference: null, attachments: [], sync_complete: true,
                attachments_mutable: true, evidence_accepted: false, payload: body.payload,
            });
            if (state.mode === 'lost') return route.abort('failed');
            return route.fulfill({ json: { data: state.reports.get(body.client_uuid) } });
        }
        const submit = /^\/reports\/offline-api\/drafts\/([^/]+)\/submit$/.exec(url.pathname);
        if (submit) {
            const data = state.reports.get(submit[1]);
            data.status = 'submitted';
            data.reference = `TU-MONEY-${state.reports.size}`;
            if (state.mode === 'delay-submit') {
                state.submissionReached = true;
                await new Promise((resolve) => { state.releaseSubmission = resolve; });
            }
            return route.fulfill({ json: { data } });
        }
        return route.abort();
    });
    const page = await context.newPage();
    await page.goto(origin);
    await page.evaluate(async (current) => {
        window.current = current;
        window.storage = await import('/build/offline/simple-storage.js');
        window.workspace = await storage.createWorkspace(current.email, current, { requireBound: true });
    }, account);
    return { page, context, state };
}

test('encrypted monetary drafts reopen without changing keys; null, zero and older omitted fields survive', async () => {
    const { page, context } = await fixture();
    try {
        const saved = await page.evaluate(async () => {
            const records = [];
            for (const monetary of [{ bribe_amount: '58123.45' }, { bribe_amount: null }, { bribe_amount: '0.00' }, {}]) records.push(await workspace.save({ payload: { title: 'Fictional private monetary draft', category: 'Bribery', ...monetary } }));
            const raw = await new Promise((resolve, reject) => {
                const open = indexedDB.open('truth-uncovered-simple-offline');
                open.onerror = () => reject(open.error);
                open.onsuccess = () => {
                    const db = open.result;
                    const read = db.transaction('reports').objectStore('reports').get(records[0].id);
                    read.onsuccess = () => { db.close(); resolve(read.result); };
                };
            });
            const encryptedOnly = !Object.hasOwn(raw, 'payload') && raw.data.ciphertext instanceof ArrayBuffer;
            const ciphertext = storage.base64(raw.data.ciphertext);
            const result = { meta: workspace.meta, ids: records.map((record) => record.id), encryptedOnly, ciphertext };
            workspace.lock();
            return result;
        });
        assert.equal(saved.encryptedOnly, true);
        assert.ok(!saved.ciphertext.includes('58123.45'));
        const envelope = JSON.parse(privateDecrypt({ key: keys.privateKey, padding: constants.RSA_PKCS1_OAEP_PADDING, oaepHash: 'sha1' }, Buffer.from(saved.meta.wrappedKey, 'base64')));
        await page.reload();
        const reopened = await page.evaluate(async ({ meta, secret, ids, current }) => {
            const store = await import('/build/offline/simple-storage.js');
            const restored = await store.reopenWorkspace(meta, secret, current.email, current);
            const values = [];
            for (const id of ids) values.push((await restored.get(id)).payload);
            const persistedMeta = (await store.workspaceHints(current.email, current))[0];
            restored.lock();
            return { values, wrappedKey: persistedMeta.wrappedKey, schemaVersion: persistedMeta.schemaVersion };
        }, { meta: saved.meta, secret: envelope.secret, ids: saved.ids, current: account });
        assert.equal(reopened.wrappedKey, saved.meta.wrappedKey);
        assert.equal(reopened.schemaVersion, saved.meta.schemaVersion);
        assert.equal(reopened.values[0].bribe_amount, '58123.45');
        assert.equal(reopened.values[1].bribe_amount, null);
        assert.equal(reopened.values[2].bribe_amount, '0.00');
        assert.equal(Object.hasOwn(reopened.values[3], 'bribe_amount'), false);
    } finally { await context.close(); }
});

test('simplified amount field keeps its value through hydration and English/Bangla changes', async () => {
    const { page, context } = await fixture();
    try {
        const labels = await page.evaluate(async () => {
            window.reference = await (await fetch('/build/offline/reference.json')).json();
            window.viewModule = await import('/build/offline/simple-view.js');
            window.ui = document.getElementById('app');
            window.view = viewModule.render(ui, { locale: 'en', reference });
            ui.querySelector('[data-editor]').hidden = false;
            ui.querySelector('[name=category]').value = 'Bribery';
            ui.querySelector('[name=bribe_amount]').value = '58123.45';
            view.refreshAmountField();
            return reference.labels;
        });
        const amount = page.locator('[name=bribe_amount]');
        const help = page.locator('#offline-bribe-amount-help');
        await expect(amount).toBeVisible();
        await expect(page.locator('[data-field=bribe_amount]')).toHaveText(labels.en.fields.bribe_amount);
        await expect(help).toContainText(monetaryDisclosure.en);
        await expect(help).not.toContainText(outdatedMonetaryClaim.en);
        for (const locale of ['bn', 'en']) {
            await page.evaluate((language) => viewModule.renderTranslations(ui, { locale: language, reference }), locale);
            await expect(page.locator('[data-field=bribe_amount]')).toHaveText(labels[locale].fields.bribe_amount);
            await expect(amount).toHaveValue('58123.45');
            await expect(amount).toBeVisible();
            await expect(help).toContainText(monetaryDisclosure[locale]);
            await expect(help).not.toContainText(outdatedMonetaryClaim[locale]);
        }

        // Reopen a real encrypted local draft after a page closure/reload, then
        // hydrate the view from that restored payload rather than a DOM-only value.
        const saved = await page.evaluate(async () => {
            const record = await workspace.save({ payload: { title: 'Fictional disclosure reopening', category: 'Bribery', bribe_amount: ui.querySelector('[name=bribe_amount]').value } });
            const result = { id: record.id, meta: workspace.meta };
            workspace.lock();
            return result;
        });
        const envelope = JSON.parse(privateDecrypt({ key: keys.privateKey, padding: constants.RSA_PKCS1_OAEP_PADDING, oaepHash: 'sha1' }, Buffer.from(saved.meta.wrappedKey, 'base64')));
        await page.reload();
        const sameKey = await page.evaluate(async ({ meta, secret, id, current }) => {
            const store = await import('/build/offline/simple-storage.js');
            window.workspace = await store.reopenWorkspace(meta, secret, current.email, current);
            const record = await workspace.get(id);
            window.reference = await (await fetch('/build/offline/reference.json')).json();
            window.viewModule = await import('/build/offline/simple-view.js');
            window.ui = document.getElementById('app');
            window.view = viewModule.render(ui, { locale: 'en', reference });
            ui.querySelector('[data-editor]').hidden = false;
            for (const [name, value] of Object.entries(record.payload)) {
                const control = ui.querySelector('[data-report-form]').elements.namedItem(name);
                if (control) control.value = value ?? '';
            }
            view.refreshAmountField();
            return workspace.meta.wrappedKey === meta.wrappedKey;
        }, { meta: saved.meta, secret: envelope.secret, id: saved.id, current: account });
        assert.equal(sameKey, true, 'Reopening must retain the existing wrapped key.');
        for (const locale of ['en', 'bn', 'en']) {
            await page.evaluate((language) => viewModule.renderTranslations(ui, { locale: language, reference }), locale);
            await expect(amount).toBeVisible();
            await expect(amount).toHaveValue('58123.45');
            await expect(help).toContainText(monetaryDisclosure[locale]);
            await expect(help).not.toContainText(outdatedMonetaryClaim[locale]);
        }
        await page.locator('[name=category]').selectOption('Hazard');
        await expect(amount).toHaveValue('');
        await expect(amount).toBeHidden();
        await page.locator('[name=category]').selectOption('Extortion');
        await expect(amount).toBeVisible();
        await expect(help).toContainText(monetaryDisclosure.en);
        await amount.fill('0.00');
        await expect(amount).toHaveValue('0.00');
    } finally { await context.close(); }
});

test('authenticated transfer retries keep amounts and stable report IDs; online fallback retains the field', async () => {
    const { page, context, state } = await fixture();
    try {
        await page.evaluate(async () => {
            const { createSimpleSync } = await import('/build/offline/simple-sync.js');
            window.acknowledged = [];
            window.syncErrors = [];
            window.engine = createSimpleSync({ onAcknowledged: (value) => acknowledged.push(value), onError: (error) => syncErrors.push(error.code) });
        });
        for (const mode of ['fail', 'lost']) {
            const before = state.reports.size;
            const record = await page.evaluate(() => workspace.save({ payload: { title: 'Fictional transfer amount', category: 'Bribery', bribe_amount: '58123.45' }, queued: true }));
            state.mode = mode;
            await page.evaluate(() => engine.run(workspace).catch((error) => error.code));
            const retained = await page.evaluate((id) => workspace.get(id), record.id);
            assert.equal(retained.payload.bribe_amount, '58123.45');
            assert.equal(retained.version, record.version);
            assert.equal(state.reports.size, before + (mode === 'lost' ? 1 : 0));
            state.mode = 'ok';
            await page.evaluate(() => engine.run(workspace, { retry: true }));
            assert.equal(await page.evaluate((id) => workspace.get(id), record.id), null);
            assert.equal(state.reports.size, before + 1);
            const attempts = state.requests.filter(({ body }) => body.client_uuid === record.id);
            assert.equal(attempts.length, 2);
            for (const { body, headers } of attempts) {
                assert.equal(body.payload.bribe_amount, '58123.45');
                assert.equal(body.account_id, account.account_id);
                assert.equal(body.owner, account.owner);
                assert.equal(headers['x-csrf-token'], account.csrf_token);
            }
        }
        assert.equal(await page.evaluate(() => acknowledged.length), 2);

        const uuid = randomUUID();
        await page.evaluate(async (clientId) => {
            document.body.innerHTML = `<a data-simple-offline-link></a><div id="report-wizard"><form method="POST" action="/reports">
                <input name="client_draft_uuid"><input name="title" value="Fictional online fallback">
                <input name="category" value="Bribery"><input name="bribe_amount" value="58123.45">
                <button type="submit" name="action" value="draft">Save</button></form></div>`;
            document.querySelector('[name=client_draft_uuid]').value = clientId;
            const { installOnlineBridge } = await import('/build/offline/online-bridge.js');
            installOnlineBridge({ getEmail: () => current.email, getContext: () => current, getGeneration: () => 0,
                onSaved: (savedWorkspace, record) => { window.fallbackWorkspace = savedWorkspace; window.fallback = record; } });
            document.querySelector('form').requestSubmit(document.querySelector('button'));
        }, uuid);
        await page.waitForFunction(() => Boolean(window.fallback));
        const fallback = await page.evaluate(() => ({ id: fallback.id, amount: fallback.payload.bribe_amount }));
        assert.deepEqual(fallback, { id: uuid, amount: '58123.45' });
    } finally { await context.close(); }
});

test('pending count waits for acknowledgment and retains a separate unsent report', async () => {
    const { page, context, state } = await fixture();
    try {
        const ids = await page.evaluate(async () => {
            const other = await workspace.save({ payload: { title: 'Fictional unfinished report', category: 'Extortion', bribe_amount: '1250.75' } });
            await workspace.beginEdit(other.id, other.revision);
            const queued = await workspace.save({ payload: { title: 'Fictional queued report', category: 'Bribery', bribe_amount: '1250.75' }, queued: true });
            return { other: other.id, queued: queued.id };
        });
        assert.equal(await page.evaluate(() => storage.pendingCount(current)), 2);
        state.mode = 'delay-submit';
        await page.evaluate(async () => {
            const { createSimpleSync } = await import('/build/offline/simple-sync.js');
            window.run = createSimpleSync().run(workspace);
        });
        await expect.poll(() => state.submissionReached).toBe(true);
        assert.equal(state.reports.get(ids.queued).status, 'submitted');
        // Server receipt can precede the response/local acknowledgment. Keep both
        // encrypted records until the exact submitted version is acknowledged.
        assert.equal(await page.evaluate(() => storage.pendingCount(current)), 2);
        assert.equal((await page.evaluate((id) => workspace.get(id), ids.queued)).payload.bribe_amount, '1250.75');
        state.releaseSubmission();
        await page.evaluate(() => window.run);
        assert.equal(await page.evaluate((id) => workspace.get(id), ids.queued), null);
        assert.equal(await page.evaluate(() => storage.pendingCount(current)), 1);
        assert.equal((await page.evaluate((id) => workspace.get(id), ids.other)).payload.bribe_amount, '1250.75');
        assert.equal(state.reports.size, 1);
    } finally {
        state.releaseSubmission?.();
        await context.close();
    }
});
