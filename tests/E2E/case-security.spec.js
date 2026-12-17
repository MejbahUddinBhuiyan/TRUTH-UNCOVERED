import { test, expect } from '@playwright/test';
import { readFileSync } from 'node:fs';
import { randomUUID } from 'node:crypto';
import path from 'node:path';
import { resetIsolatedCache } from './reset-isolated-cache.js';

// These accounts, records, browser contexts and caches are exclusively from the
// existing guarded disposable SQLite/server runtime; no real profile is opened.
const fixture = () => JSON.parse(readFileSync(path.join(process.env.TU_E2E_RUNTIME, 'fixture.json'), 'utf8'));
const caseUrl = (report) => `/reports/${report.uuid}/case`;
const trackingUrl = (report) => `/reports/${report.uuid}/tracking`;
const followUpUrl = (report) => `/reports/${report.uuid}/follow-ups`;
const adminUrl = (report) => `/admin/reports/${report.uuid}`;
const privateMarker = 'PRIVATE-CASE-FRONTEND-REVIEWER-NOTE-73921';

test.use({ serviceWorkers: 'allow' });
test.beforeEach(() => resetIsolatedCache());

async function session(page) {
    const response = await page.request.get('/reports/offline-api/context');
    expect(response.status()).toBe(200);
    return response.json();
}

async function login(page, role = 'citizen') {
    // Stop the former page's coordinator before rotating a shared session cookie.
    await page.goto('/__e2e/ready');
    let current = await session(page);
    if (current.role !== 'guest') {
        await page.request.post('/logout', {
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': current.csrf_token },
        });
        current = await session(page);
    }
    const response = await page.request.post('/login', {
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': current.csrf_token },
        data: { email: fixture().accounts[role].email, password: fixture().password },
    });
    expect(response.status()).toBe(200);
    expect((await session(page)).role).toBe(role === 'administrator' ? 'admin' : 'citizen');
}

async function reportFixture(page, options = {}) {
    const response = await page.request.post('/__e2e/case-fixtures', {
        headers: { 'X-E2E-Key': fixture().control }, data: { action: 'create', ...options },
    });
    expect(response.status()).toBe(200);
    return response.json();
}

async function snapshot(page, report) {
    const response = await page.request.post('/__e2e/case-fixtures', {
        headers: { 'X-E2E-Key': fixture().control }, data: { action: 'snapshot', uuid: report.uuid },
    });
    expect(response.status()).toBe(200);
    return response.json();
}

for (const role of ['citizen', 'administrator']) {
    test(`${role} case content is removed after cross-tab logout and cannot return through back navigation`, async ({ page, context }) => {
        const report = await reportFixture(page, { status: 'verified', private_event: true });
        await login(page, role);
        await page.goto(role === 'administrator' ? adminUrl(report) : caseUrl(report));
        const root = page.locator(role === 'administrator' ? '[data-case-admin-page]' : '[data-case-page]');
        await expect(root).toContainText(report.title);
        if (role === 'administrator') await expect(root).toContainText(privateMarker);
        const form = root.locator(role === 'administrator' ? '[data-case-stage-form]' : '[data-case-follow-up-form]');
        await expect(form).toHaveJSProperty('noValidate', true);
        const unsent = 'FICTIONAL-UNSENT-PRIVATE-CASE-INPUT-42971';
        await form.locator('textarea').first().fill(unsent);

        const logoutPage = await context.newPage();
        try {
            await logoutPage.goto('/dashboard');
            await logoutPage.locator('form[action$="/logout"] button:visible').first().click();
            await expect(logoutPage).toHaveURL(/\/$/);
            await expect(page.locator('body')).not.toContainText(report.title);
            await expect(page.locator('body')).not.toContainText(privateMarker);
            await expect(page.locator('textarea')).toHaveCount(0);
            expect(await page.evaluate(() => document.body.textContent.includes('FICTIONAL-UNSENT-PRIVATE-CASE-INPUT-42971'))).toBe(false);

            const denied = await page.request.get(role === 'administrator'
                ? `/admin/reports/${report.uuid}/tracking` : trackingUrl(report), {
                headers: { Accept: 'application/json' },
            });
            expect(denied.status()).toBe(401);
            expect(await denied.text()).not.toContain(report.title);

            await page.goto('/login');
            await page.goBack();
            await expect(page.locator('body')).not.toContainText(report.title);
            await expect(page.locator('body')).not.toContainText(privateMarker);
            await expect(page.locator('[data-case-follow-up-form], [data-case-stage-form]')).toHaveCount(0);
        } finally {
            await logoutPage.close();
        }
    });
}

test('a real service worker never stores private case HTML, tracking JSON or follow-up responses', async ({ page, context }) => {
    const report = await reportFixture(page, { status: 'verified', private_event: true });
    await page.goto('/offline.html');
    await page.evaluate(async () => {
        await navigator.serviceWorker.register('/sw.js', { scope: '/', updateViaCache: 'none' });
        await navigator.serviceWorker.ready;
    });
    await page.reload();
    await expect.poll(() => page.evaluate(() => Boolean(navigator.serviceWorker.controller))).toBe(true);
    await login(page);
    const html = await page.goto(caseUrl(report));
    expect(html.headers()['cache-control']).toContain('no-store');
    const current = await session(page);
    const content = 'FICTIONAL-SERVICE-WORKER-PRIVATE-FOLLOW-UP-74029';
    const receipts = await page.evaluate(async ({ tracking, followUp, token, content, key }) => {
        const tracked = await fetch(tracking, { credentials: 'same-origin' });
        const saved = await fetch(followUp, { method: 'POST', credentials: 'same-origin',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
            body: JSON.stringify({ content, idempotency_key: key }),
        });
        return { tracking: tracked.status, followUp: saved.status };
    }, { tracking: trackingUrl(report), followUp: followUpUrl(report), token: current.csrf_token, content, key: randomUUID() });
    expect(receipts).toEqual({ tracking: 200, followUp: 201 });

    await login(page, 'administrator');
    await page.goto(adminUrl(report));
    await expect(page.locator('[data-case-admin]')).toContainText(privateMarker);
    const status = await page.evaluate(async (url) => (await fetch(url, { credentials: 'same-origin' })).status,
        `/admin/reports/${report.uuid}/tracking`);
    expect(status).toBe(200);
    const cachesState = await page.evaluate(async ({ title, privateMarker, content }) => {
        const urls = [];
        let sensitiveBodies = 0;
        for (const name of await caches.keys()) {
            const cache = await caches.open(name);
            for (const request of await cache.keys()) {
                urls.push(new URL(request.url).pathname);
                const response = await cache.match(request);
                const body = await response.text();
                if ([title, privateMarker, content].some((value) => body.includes(value))) sensitiveBodies++;
            }
        }
        return { urls, sensitiveBodies };
    }, { title: report.title, privateMarker, content });
    expect(cachesState.urls).toContain('/offline.html');
    expect(cachesState.urls.some((url) => /^\/(reports|admin|api)\//.test(url))).toBe(false);
    expect(cachesState.sensitiveBodies).toBe(0);

    try {
        await context.setOffline(true);
        await page.goto(adminUrl(report));
        await expect(page.locator('body')).not.toContainText(report.title);
        await expect(page.locator('body')).not.toContainText(privateMarker);
        await page.goto(caseUrl(report));
        await expect(page.locator('body')).not.toContainText(content);
        await expect(page.locator('[data-case-page], [data-case-admin-page]')).toHaveCount(0);
    } finally {
        await context.setOffline(false);
    }
});

test('case explanations, reviewer notes and follow-ups render as escaped text without leaking private notes', async ({ page }) => {
    const report = await reportFixture(page, { status: 'verified' });
    const explanation = 'Fictional public facts <img src=x onerror="window.__caseSecurityXss=1"> remain text.';
    const privateNotes = 'FICTIONAL-PRIVATE-XSS-NOTE <svg onload="window.__caseSecurityXss=2">review</svg>';
    const supporting = 'Fictional additional facts <script>window.__caseSecurityXss=3</script> stay text.';
    await login(page, 'administrator');
    let current = await session(page);
    const tracking = await page.request.get(`/admin/reports/${report.uuid}/tracking`);
    expect(tracking.status()).toBe(200);
    const revision = (await tracking.json()).data.case_revision;
    const update = await page.request.post(`/admin/reports/${report.uuid}/case-stage`, {
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': current.csrf_token },
        data: { case_stage: 'under_investigation', explanation, private_notes: privateNotes, revision },
    });
    expect(update.status()).toBe(200);
    await page.goto(adminUrl(report));
    await expect(page.locator('[data-case-admin]')).toContainText(explanation);
    await expect(page.locator('[data-case-admin]')).toContainText(privateNotes);
    await expect(page.locator('[data-case-admin] [onerror], [data-case-admin] [onload], [data-case-admin] script')).toHaveCount(0);
    expect(await page.evaluate(() => globalThis.__caseSecurityXss ?? null)).toBeNull();
    const original = await snapshot(page, report);

    await login(page);
    current = await session(page);
    const followUp = await page.request.post(followUpUrl(report), {
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': current.csrf_token },
        data: { content: supporting, idempotency_key: randomUUID() },
    });
    expect(followUp.status()).toBe(201);
    await page.goto(caseUrl(report));
    await expect(page.locator('[data-case-timeline]')).toContainText(explanation);
    await expect(page.locator('[data-case-timeline]')).toContainText(supporting);
    await expect(page.locator('body')).not.toContainText(privateNotes);
    await expect(page.locator('[data-case-page] [onerror], [data-case-page] [onload], [data-case-page] script')).toHaveCount(0);
    expect(await page.evaluate(() => globalThis.__caseSecurityXss ?? null)).toBeNull();
    const after = await snapshot(page, report);
    expect(after.follow_ups).toHaveLength(1);
    expect(after.raw_report).toEqual(original.raw_report);
    expect(after.public_summary_count).toBe(original.public_summary_count);
    const publicPage = await page.request.get(`/public-reports/${report.reference}`);
    expect(publicPage.status()).toBe(404);
    expect(await publicPage.text()).not.toContain(privateNotes);
    expect(await publicPage.text()).not.toContain(supporting);
});

test('reference guessing and lower-role stage posts disclose no case and make no changes', async ({ page }) => {
    const report = await reportFixture(page, { status: 'verified', evidence: true });
    const before = await snapshot(page, report);
    await login(page, 'other');
    const current = await session(page);
    for (const url of [caseUrl(report), trackingUrl(report), `/reports/${report.reference}/case`]) {
        const response = await page.request.get(url, { headers: { Accept: 'application/json' } });
        expect([403, 404]).toContain(response.status());
        expect(await response.text()).not.toContain(report.title);
    }
    const stage = await page.request.post(`/admin/reports/${report.uuid}/case-stage`, {
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': current.csrf_token },
        data: { case_stage: 'under_investigation', explanation: 'Fictional unauthorized stage attempt.', revision: '0'.repeat(64) },
    });
    expect(stage.status()).toBe(403);
    const followUp = await page.request.post(followUpUrl(report), {
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': current.csrf_token },
        data: { content: 'Fictional unauthorized follow-up attempt.', idempotency_key: randomUUID() },
    });
    expect(followUp.status()).toBe(403);
    expect(await snapshot(page, report)).toEqual(before);
});
