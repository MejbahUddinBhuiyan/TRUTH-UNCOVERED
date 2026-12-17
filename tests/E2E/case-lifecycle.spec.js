import { test, expect } from '@playwright/test';
import { readFileSync } from 'node:fs';
import path from 'node:path';
import { resetIsolatedCache } from './reset-isolated-cache.js';

const fixture = () => JSON.parse(readFileSync(path.join(process.env.TU_E2E_RUNTIME, 'fixture.json'), 'utf8'));
const caseUrl = (report) => `/reports/${report.uuid}/case`;
const followUpUrl = (report) => `/reports/${report.uuid}/follow-ups`;
const followUpEvents = (page) => page.locator('[data-case-event][data-event-type="follow_up"]');
test.use({ serviceWorkers: 'block' });
test.beforeEach(() => resetIsolatedCache());

async function session(page) {
    return (await page.request.get('/reports/offline-api/context')).json();
}

async function login(page, role = 'citizen') {
    // Tear down any old foreground coordinator before rotating shared cookies.
    await page.goto('/__e2e/ready');
    let current = await session(page);
    if (current.role !== 'guest') {
        await page.request.post('/logout', { headers: { Accept: 'application/json', 'X-CSRF-TOKEN': current.csrf_token } });
        current = await session(page);
    }
    const response = await page.request.post('/login', {
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': current.csrf_token },
        data: { email: fixture().accounts[role].email, password: fixture().password },
    });
    expect(response.status(), 'Normal isolated credential login').toBe(200);
    expect((await session(page)).role).toBe(role === 'administrator' ? 'admin' : 'citizen');
}

async function reportFixture(page, options = {}) {
    const response = await page.request.post('/__e2e/case-fixtures', {
        headers: { 'X-E2E-Key': fixture().control }, data: { action: 'create', ...options },
    });
    expect(response.status(), 'Guarded synthetic case fixture').toBe(200);
    return response.json();
}

async function snapshot(page, report) {
    const response = await page.request.post('/__e2e/case-fixtures', {
        headers: { 'X-E2E-Key': fixture().control }, data: { action: 'snapshot', uuid: report.uuid },
    });
    expect(response.status()).toBe(200);
    return response.json();
}

async function locale(page, value) {
    const current = await session(page);
    const response = await page.request.post('/language', {
        headers: { 'X-CSRF-TOKEN': current.csrf_token }, data: { locale: value },
    });
    expect(response.ok()).toBe(true);
}

test('owner navigation tracks submitted cases while drafts and offline controls keep their existing roles', async ({ page }) => {
    const draft = await reportFixture(page, { status: 'draft' });
    const report = await reportFixture(page, { status: 'submitted', evidence: true });
    await login(page);
    for (const url of ['/dashboard', '/reports']) {
        await page.goto(url);
        await expect(page.locator(`[data-track-case][href$="${caseUrl(report)}"]`)).toBeVisible();
        await expect(page.locator(`[data-track-case][href$="${caseUrl(draft)}"]`)).toHaveCount(0);
        await expect(page.locator('[data-offline-recovery-link]')).toBeVisible();
    }
    await page.goto(`/reports/${report.uuid}`);
    await page.locator(`[data-track-case][href$="${caseUrl(report)}"]`).click();
    await expect(page.locator('[data-case-page]')).toContainText(report.reference);
    await expect(page.locator(`[href$="/reports/${report.uuid}/evidence"]`)).toBeVisible();
    await page.locator(`[href$="/reports/${report.uuid}/evidence"]`).click();
    await expect(page.locator('body')).toContainText('fictional-case-evidence.pdf');
    await page.goto('/reports/create');
    await expect(page.locator('[data-simple-offline-link]')).toBeVisible();
});

test('English and Bangla switching translates the case interface while original citizen content remains intact', async ({ page }) => {
    const report = await reportFixture(page, { status: 'verified' });
    await login(page);
    await page.goto(caseUrl(report));
    await expect(page.locator('[data-case-page]')).toContainText('Add more information');
    await page.screenshot({ path: `review/case-lifecycle-follow-up/citizen-desktop-${test.info().project.name}.png`, fullPage: true });
    await page.locator('button[name=locale][value=bn]:visible').first().click();
    await expect(page.locator('html')).toHaveAttribute('lang', 'bn');
    await expect(page.locator('[data-case-page]')).toContainText('আরও তথ্য দিন');
    await expect(page.locator('[data-case-page]')).toContainText('তদন্তাধীন');
    await expect(page.locator('[data-case-page]')).toContainText(report.title);
    await expect(page.locator('body')).not.toContainText(/cases\.ui\.|cases\.stages\.|SQLSTATE|idempotency/i);
    await page.locator('button[name=locale][value=en]:visible').first().click();
    await expect(page.locator('html')).toHaveAttribute('lang', 'en');
    await expect(page.locator('[data-case-page]')).toContainText('Add more information');
});

test('progress uses actual history and does not mark a skipped investigation completed', async ({ page }) => {
    const report = await reportFixture(page, { historical_action: true });
    await login(page);
    await page.goto(caseUrl(report));
    await expect(page.locator('[data-case-progress] [data-case-step]')).toHaveCount(5);
    await expect(page.locator('[data-case-step][data-stage=action_taken]')).toHaveAttribute('aria-current', 'step');
    await expect(page.locator('[data-case-step][data-stage=under_investigation]')).toHaveAttribute('data-state', 'unrecorded');
    await expect(page.locator('[data-case-timeline] [data-case-event]')).toHaveCount(3);
    await expect(page.locator('[data-case-timeline]')).not.toContainText('Under Investigation');
    const review = await reportFixture(page, { status: 'under_review' });
    await page.goto(caseUrl(review));
    await expect(page.locator('[data-case-step][data-stage=received]')).toHaveAttribute('aria-current', 'step');
    await expect(page.locator('[data-case-step][data-stage=under_investigation]')).toHaveAttribute('data-state', 'upcoming');
});

test('empty history and closed or rejected restrictions are readable without an active follow-up form', async ({ page }) => {
    await login(page);
    const empty = await reportFixture(page, { status: 'verified', empty_timeline: true });
    await page.goto(caseUrl(empty));
    await expect(page.locator('[data-case-timeline] [data-case-event]')).toHaveCount(0);
    await expect(page.locator('[data-case-timeline]')).toContainText(/no|yet|available/i);
    for (const status of ['closed', 'rejected']) {
        const report = await reportFixture(page, { status });
        await page.goto(caseUrl(report));
        await expect(page.locator('[data-case-follow-up-form]')).toHaveCount(0);
        await expect(page.locator('[data-case-page]')).toContainText(/closed|rejected/i);
        if (status === 'rejected') {
            await expect(page.locator('[data-case-step][aria-current=step]')).toHaveCount(0);
            await expect(page.locator('[data-case-step][data-state=completed]:not([data-stage=received])')).toHaveCount(0);
        }
    }
});

test('private case pages reject another owner and preserve original reviewer confidentiality', async ({ page }) => {
    const report = await reportFixture(page, { status: 'verified', private_event: true });
    await login(page, 'other');
    const denied = await page.goto(caseUrl(report));
    expect([403, 404]).toContain(denied.status());
    await expect(page.locator('body')).not.toContainText(report.title);
    await login(page);
    await page.goto(caseUrl(report));
    await expect(page.locator('[data-case-timeline]')).toContainText('Fictional citizen-visible investigation update.');
    await expect(page.locator('body')).not.toContainText('PRIVATE-CASE-FRONTEND-REVIEWER-NOTE-73921');
    await expect(page.locator('[data-case-page]')).not.toContainText(fixture().accounts.administrator.email);
});

test('mobile case layout has readable form controls, keyboard labels and large touch targets', async ({ page }) => {
    const report = await reportFixture(page);
    await login(page);
    await page.setViewportSize({ width: 360, height: 812 });
    await page.goto(caseUrl(report));
    const content = page.locator('[data-case-follow-up-form] textarea[name=content]');
    await expect(content).toBeVisible();
    const id = await content.getAttribute('id');
    await expect(page.locator(`label[for="${id}"]`)).toBeVisible();
    const submit = page.locator('[data-follow-up-submit]');
    const box = await submit.boundingBox();
    expect(box.width).toBeGreaterThanOrEqual(44);
    expect(box.height).toBeGreaterThanOrEqual(44);
    expect(await content.evaluate((node) => parseFloat(getComputedStyle(node).fontSize))).toBeGreaterThanOrEqual(16);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await content.focus();
    await expect(content).toBeFocused();
    await expect(page.locator('[data-case-step][aria-current=step]')).toHaveCount(1);
    for (const language of ['en', 'bn']) {
        if (language === 'bn') { await locale(page, language); await page.reload(); }
        for (const width of [360, 390, 768, 1280]) {
            await page.setViewportSize({ width, height: 900 });
            const target = await page.locator('[data-follow-up-submit]').boundingBox();
            expect(target.width).toBeGreaterThanOrEqual(44);
            expect(target.height).toBeGreaterThanOrEqual(44);
            expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
            await page.screenshot({ path: `review/case-lifecycle-follow-up/citizen-${language}-${width}-${test.info().project.name}.png`, fullPage: true });
        }
    }
});

test('Bangla short follow-up validation stays localized and sends no request', async ({ page }) => {
    const report = await reportFixture(page);
    await login(page);
    await locale(page, 'bn');
    await page.goto(caseUrl(report));
    const content = page.locator('[data-case-follow-up-form] [name=content]');
    await content.fill('কম');
    let submissions = 0;
    page.on('request', (request) => {
        if (request.method() === 'POST' && new URL(request.url()).pathname === followUpUrl(report)) submissions++;
    });
    await page.locator('[data-follow-up-submit]').click();
    const expected = await page.locator('[data-case-messages]').evaluate((node) => JSON.parse(node.textContent).content_invalid);
    await expect(page.locator('[data-case-field-error=content]')).toHaveText(expected);
    await expect(content).toHaveAttribute('aria-invalid', 'true');
    await expect(content).toHaveValue('কম');
    await expect(content).toBeFocused();
    expect(submissions).toBe(0);
    expect((await snapshot(page, report)).follow_ups).toHaveLength(0);
});

test('validation and temporary server errors preserve follow-up text and the retry identifier', async ({ page }) => {
    const report = await reportFixture(page);
    await login(page);
    await page.goto(caseUrl(report));
    const form = page.locator('[data-case-follow-up-form]');
    const text = 'Fictional supporting information kept until acknowledged.';
    await form.locator('[name=content]').fill(text);
    const key = await form.locator('[name=idempotency_key]').inputValue();
    await page.route(`**${followUpUrl(report)}`, (route) => route.fulfill({ status: 422, json: {
        message: 'Please check the information.', errors: { content: ['Please add clear supporting information.'] },
    } }));
    await page.locator('[data-follow-up-submit]').click();
    await expect(page.locator('[data-case-field-error=content]')).not.toBeEmpty();
    await expect(form.locator('[name=content]')).toHaveAttribute('aria-invalid', 'true');
    await expect(form.locator('[name=content]')).toHaveValue(text);
    await expect(form.locator('[name=idempotency_key]')).toHaveValue(key);
    await page.unroute(`**${followUpUrl(report)}`);
    await page.route(`**${followUpUrl(report)}`, (route) => route.fulfill({ status: 503, json: { message: 'Unavailable' } }));
    await page.locator('[data-follow-up-submit]').click();
    await expect(page.locator('[data-case-form-status]')).not.toBeEmpty();
    await expect(page.locator('[data-follow-up-submit]')).toBeEnabled();
    await expect(form.locator('[name=content]')).toHaveValue(text);
    expect((await snapshot(page, report)).follow_ups).toHaveLength(0);
});

test('lost follow-up responses retry once with the same identity and update history only after server acknowledgment', async ({ page }) => {
    const report = await reportFixture(page);
    const original = report.raw_report;
    await login(page);
    await page.goto(caseUrl(report));
    const form = page.locator('[data-case-follow-up-form]');
    const text = 'Fictional additional facts after an uncertain network response.';
    await form.locator('[name=content]').fill(text);
    const key = await form.locator('[name=idempotency_key]').inputValue();
    let requests = 0;
    await page.route(`**${followUpUrl(report)}`, async (route) => {
        requests++;
        await route.fetch();
        await route.abort('connectionreset');
    });
    await page.locator('[data-follow-up-submit]').click();
    await expect(page.locator('[data-follow-up-submit]')).toBeEnabled();
    await expect(form.locator('[name=content]')).toHaveValue(text);
    await expect(form.locator('[name=idempotency_key]')).toHaveValue(key);
    await expect(followUpEvents(page)).toHaveCount(0);
    expect((await snapshot(page, report)).follow_ups).toHaveLength(1);
    await page.unroute(`**${followUpUrl(report)}`);
    await page.locator('[data-follow-up-submit]').click();
    await expect(followUpEvents(page)).toHaveCount(1);
    await expect(page.locator('[data-case-timeline]')).toContainText(text);
    const after = await snapshot(page, report);
    expect(after.follow_ups).toHaveLength(1);
    expect(after.follow_ups[0].idempotency_key).toBe(key);
    expect(after.raw_report).toEqual(original);
    expect(after.public_summary_count).toBe(report.public_summary_count);
    await expect.poll(() => requests).toBe(1);
});

test('a busy follow-up form ignores accidental repeated clicks until the authoritative response', async ({ page }) => {
    const report = await reportFixture(page);
    await login(page);
    await page.goto(caseUrl(report));
    await page.locator('[data-case-follow-up-form] [name=content]').fill('Fictional additional information for a deliberate single save.');
    let release;
    let requests = 0;
    const delayed = new Promise((resolve) => { release = resolve; });
    await page.route(`**${followUpUrl(report)}`, async (route) => {
        requests++;
        await delayed;
        await route.continue();
    });
    await page.locator('[data-follow-up-submit]').click();
    await expect(page.locator('[data-follow-up-submit]')).toBeDisabled();
    await page.locator('[data-follow-up-submit]').evaluate((button) => button.click());
    await expect(followUpEvents(page)).toHaveCount(0);
    await expect.poll(() => requests).toBe(1);
    release();
    await expect(followUpEvents(page)).toHaveCount(1);
    expect((await snapshot(page, report)).follow_ups).toHaveLength(1);
});

test('administrator confirms a citizen-visible update and private notes stay outside the citizen case page', async ({ page }) => {
    const report = await reportFixture(page, { status: 'verified', evidence: true });
    await login(page, 'administrator');
    await page.goto(`/admin/reports/${report.uuid}`);
    const form = page.locator('[data-case-stage-form]');
    await form.locator('[name=case_stage][value=under_investigation]').check();
    await form.locator('[name=explanation]').fill('Fictional citizen-visible investigation explanation.');
    await form.locator('[name=private_notes]').fill('PRIVATE-FRONTEND-STAGE-NOTE-95213');
    await page.locator('[data-case-stage-submit]').click();
    await expect(page.locator('dialog[open]')).toBeVisible();
    await page.locator('[data-dialog-cancel]').click();
    expect((await snapshot(page, report)).case_events).toBe(0);
    await page.locator('[data-case-stage-submit]').click();
    await page.locator('[data-dialog-confirm]').click();
    await expect(page.locator('[data-case-admin]')).toContainText('Fictional citizen-visible investigation explanation.');
    await expect(page.locator('[data-case-admin]')).toContainText('PRIVATE-FRONTEND-STAGE-NOTE-95213');
    const after = await snapshot(page, report);
    expect(after.raw_report.case_stage).toBe('under_investigation');
    expect(after.case_events).toBe(1);
    expect(after.evidence_count).toBe(1);
    expect(after.public_summary_count).toBe(report.public_summary_count);
    await locale(page, 'bn');
    await page.goto(`/admin/reports/${report.uuid}`);
    await expect(page.locator('[data-case-admin]')).toContainText('তদন্তাধীন');
    await login(page);
    await page.goto(caseUrl(report));
    await expect(page.locator('[data-case-timeline]')).toContainText('Fictional citizen-visible investigation explanation.');
    await expect(page.locator('body')).not.toContainText('PRIVATE-FRONTEND-STAGE-NOTE-95213');
});

test('Bangla administrator forms fit mobile and tablet with keyboard confirmation and focus restoration', async ({ page }) => {
    const report = await reportFixture(page, { status: 'verified' });
    await login(page, 'administrator');
    await locale(page, 'bn');
    await page.goto(`/admin/reports/${report.uuid}`);
    for (const width of [360, 390, 768, 1280]) {
        await page.setViewportSize({ width, height: 900 });
        const form = page.locator('[data-case-stage-form]');
        const radio = form.locator('[name=case_stage][value=under_investigation]');
        const label = page.locator(`label[for="${await radio.getAttribute('id')}"]`);
        const target = await label.boundingBox();
        expect(target.width).toBeGreaterThanOrEqual(44);
        expect(target.height).toBeGreaterThanOrEqual(44);
        await radio.check();
        await form.locator('[name=explanation]').fill('অভিযোগের তথ্য যাচাই করে তদন্তের কাজ শুরু করা হচ্ছে।');
        await form.locator('[name=private_notes]').fill('কাল্পনিক পরীক্ষার গোপন পর্যালোচনা নোট।');
        const submit = page.locator('[data-case-stage-submit]');
        await submit.focus();
        await submit.press('Enter');
        await expect(page.locator('dialog[open]')).toBeVisible();
        await expect(page.locator('[data-dialog-cancel]')).toBeFocused();
        await page.keyboard.press('Escape');
        await expect(page.locator('dialog[open]')).toHaveCount(0);
        await expect(submit).toBeFocused();
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
        await page.screenshot({ path: `review/case-lifecycle-follow-up/admin-${width}-${test.info().project.name}.png`, fullPage: true });
    }
    expect((await snapshot(page, report)).case_events).toBe(0);
});

test('a stale administrator revision preserves notes and refreshes the reviewed version before retry', async ({ page }) => {
    const report = await reportFixture(page, { status: 'verified' });
    await login(page, 'administrator');
    await page.goto(`/admin/reports/${report.uuid}`);
    const form = page.locator('[data-case-stage-form]');
    const originalRevision = await form.locator('[name=revision]').inputValue();
    await form.locator('[name=case_stage][value=action_taken]').check();
    await form.locator('[name=explanation]').fill('Fictional citizen-visible action explanation preserved during review.');
    await form.locator('[name=private_notes]').fill('PRIVATE-PRESERVED-STALE-ADMIN-NOTE-7835');
    const current = await session(page);
    const external = await page.request.post(`/admin/reports/${report.uuid}/case-stage`, {
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': current.csrf_token },
        data: { case_stage: 'under_investigation', explanation: 'Fictional update by another authorized administrator.', revision: originalRevision },
    });
    expect(external.status()).toBe(200);
    const newRevision = (await external.json()).data.case_revision;
    await page.locator('[data-case-stage-submit]').click();
    await page.locator('[data-dialog-confirm]').click();
    await expect(page.locator('[data-case-field-error=revision]')).not.toBeEmpty();
    await expect(form.locator('[name=private_notes]')).toHaveValue('PRIVATE-PRESERVED-STALE-ADMIN-NOTE-7835');
    expect((await snapshot(page, report)).case_events).toBe(1);
    await page.locator('[data-case-refresh]').click();
    const refreshed = page.locator('[data-case-stage-form]');
    await expect(refreshed.locator('[name=revision]')).toHaveValue(newRevision);
    await expect(refreshed.locator('[name=private_notes]')).toHaveValue('PRIVATE-PRESERVED-STALE-ADMIN-NOTE-7835');
    await expect(refreshed.locator('[name=explanation]')).toHaveValue('Fictional citizen-visible action explanation preserved during review.');
    await expect(refreshed.locator('[name=case_stage][value=action_taken]')).toBeChecked();
    await page.locator('[data-case-stage-submit]').click();
    await page.locator('[data-dialog-confirm]').click();
    await expect(page.locator('[data-current-case-stage]')).toHaveAttribute('data-current-case-stage', 'action_taken');
    expect((await snapshot(page, report)).case_events).toBe(2);
});
