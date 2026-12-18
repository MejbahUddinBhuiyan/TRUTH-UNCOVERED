import { test, expect } from '@playwright/test';
import { readFileSync } from 'node:fs';
import { randomUUID } from 'node:crypto';
import path from 'node:path';
import { resetIsolatedCache } from './reset-isolated-cache.js';

const origin = 'http://127.0.0.1:1377';
const fixture = () => JSON.parse(readFileSync(path.join(process.env.TU_E2E_RUNTIME, 'fixture.json'), 'utf8'));
const privateMarker = 'PRIVATE-COMPLETE-WORKFLOW-REVIEW-NOTE';

test.use({ serviceWorkers: 'block' });
test.beforeEach(() => resetIsolatedCache());

async function session(page) {
    return (await page.request.get('/reports/offline-api/context')).json();
}

async function login(page, role) {
    // Stop the old page's probes before rotating this context's shared cookies.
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

async function state(page) {
    const response = await page.request.get('/__e2e/state', { headers: { 'X-E2E-Key': fixture().control } });
    expect(response.status()).toBe(200);
    return response.json();
}

async function snapshot(page, uuid) {
    // The original is created through ReportController, with a fictional title
    // accepted by the existing guarded, read-only snapshot action.
    const response = await page.request.post('/__e2e/case-fixtures', {
        headers: { 'X-E2E-Key': fixture().control }, data: { action: 'snapshot', uuid },
    });
    expect(response.status()).toBe(200);
    return response.json();
}

async function tracking(page, uuid, admin = false) {
    const response = await page.request.get(`/${admin ? 'admin/' : ''}reports/${uuid}/tracking`);
    expect(response.status()).toBe(200);
    return (await response.json()).data;
}

async function nextTimestamp(previous) {
    // Preserve true chronological ordering without rewriting fixture timestamps.
    await expect.poll(() => Math.floor(Date.now() / 1000)).toBeGreaterThan(Math.floor(Date.parse(previous) / 1000));
}

async function verificationDecision(admin, uuid, status, explanation) {
    const form = admin.locator('form[data-admin-action]').filter({ has: admin.locator('select[name=status]') });
    await form.locator('select[name=status]').selectOption(status);
    await form.locator('textarea[name=note]').fill(explanation);
    const confirmation = form.locator('[data-confirm-decision]');
    await expect(confirmation).toBeVisible();
    await expect(confirmation).not.toBeChecked();
    await confirmation.check();
    await expect(confirmation).toBeChecked();
    const submitted = admin.waitForResponse((response) => new URL(response.url()).pathname === `/admin/reports/${uuid}/status`
        && response.request().method() === 'POST');
    await form.locator('button[type=submit]').click();
    expect((await submitted).status()).toBe(302);
    if (status === 'under_review') await expect(form.locator('option[value=verified]')).toHaveCount(1);
    else await expect(admin.locator('[data-case-stage-form] [name=case_stage][value=under_investigation]')).toBeVisible();
}

async function stageDecision(admin, uuid, reference, stage, explanation, previousTime) {
    await nextTimestamp(previousTime);
    const form = admin.locator('[data-case-stage-form]');
    await form.locator(`[name=case_stage][value=${stage}]`).check();
    await form.locator('[name=explanation]').fill(explanation);
    await form.locator('[name=private_notes]').fill(`${privateMarker} ${stage}`);
    const submitted = admin.waitForResponse((response) => new URL(response.url()).pathname === `/admin/reports/${uuid}/case-stage`
        && response.request().method() === 'POST');
    await admin.locator('[data-case-stage-submit]').click();
    await expect(admin.locator('dialog[open]')).toBeVisible();
    await admin.locator('[data-dialog-confirm]').click();
    const response = await submitted;
    expect(response.status()).toBe(200);
    const data = (await response.json()).data;
    expect(data.reference).toBe(reference);
    expect(data.case_stage).toBe(stage);
    await expect(admin.locator('[data-current-case-stage]')).toHaveAttribute('data-current-case-stage', stage);
    await expect(admin.locator('[data-case-admin]')).toContainText(explanation);
    return data;
}

test('an original online submission completes the five-stage case workflow through both real user interfaces', async ({ page, browser }) => {
    test.setTimeout(90_000);
    const adminContext = await browser.newContext({ baseURL: origin, serviceWorkers: 'block' });
    const admin = await adminContext.newPage();
    try {
        await login(page, 'citizen');
        await login(admin, 'administrator');
        const before = await state(page);
        const identity = await session(page);
        const title = `Fictional case frontend complete workflow ${randomUUID()}`;
        const incident = {
            action: 'submit', client_draft_uuid: randomUUID(), title,
            description: 'Fictional original report preserved throughout investigation, supporting facts and final closure.',
            category: 'Hazard', incident_date: '2026-01-01', incident_time: '10:30',
            division: 'Dhaka', district: 'Dhaka', upazila_or_location: 'Fictional complete workflow location',
            institution_name: 'Fictional original incident office', identity_preference: 'anonymous',
        };
        // Real ordinary reporting controller, not a pre-created case fixture.
        const created = await page.request.post('/reports', {
            maxRedirects: 0,
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': identity.csrf_token }, data: incident,
        });
        expect(created.status()).toBe(302);
        const confirmation = new URL(created.headers().location, origin);
        const match = confirmation.pathname.match(/^\/reports\/([0-9a-f-]{36})\/confirmation$/i);
        expect(match).not.toBeNull();
        const uuid = match[1];
        const original = await snapshot(page, uuid);
        const reference = original.reference;
        let citizen = await tracking(page, uuid);
        expect(citizen.case_stage).toBe('received');
        expect(citizen.timeline).toHaveLength(1);
        await page.goto('/reports');
        await page.locator(`[data-track-case][href$="/reports/${uuid}/case"]`).click();
        await expect(page.locator('[data-case-page]')).toContainText(reference);
        await expect(page.locator('[data-case-step][data-stage=received]')).toHaveAttribute('aria-current', 'step');

        await admin.goto(`/admin/reports/${uuid}`);
        await nextTimestamp(citizen.submitted_at);
        await verificationDecision(admin, uuid, 'under_review', 'Fictional initial verification review is now in progress.');
        expect((await tracking(page, uuid)).case_stage).toBe('received');
        const verifiedExplanation = 'Fictional original incident has now been verified for further case action.';
        await verificationDecision(admin, uuid, 'verified', verifiedExplanation);
        await page.reload();
        await expect(page.locator('[data-case-step][data-stage=verified]')).toHaveAttribute('aria-current', 'step');
        await expect(page.locator('[data-case-step][data-stage=under_investigation]')).toHaveAttribute('data-state', 'upcoming');
        await expect(page.locator('[data-case-timeline]')).toContainText(verifiedExplanation);
        citizen = await tracking(page, uuid);

        const investigationExplanation = 'Fictional investigation has started and additional information will be reviewed.';
        let administrator = await stageDecision(admin, uuid, reference, 'under_investigation', investigationExplanation,
            citizen.timeline.at(-1).occurred_at);
        await page.reload();
        await expect(page.locator('[data-case-step][data-stage=under_investigation]')).toHaveAttribute('aria-current', 'step');
        await expect(page.locator('[data-case-timeline]')).toContainText(investigationExplanation);

        await nextTimestamp(administrator.timeline.at(-1).occurred_at);
        const beforeFollowUp = await snapshot(page, uuid);
        const information = 'Fictional further observations supplied by the owner for this same original incident.';
        await page.locator('[data-case-follow-up-form] [name=content]').fill(information);
        await page.locator('[data-follow-up-submit]').click();
        await expect(page.locator('[data-case-event][data-event-type=follow_up]')).toHaveCount(1);
        await expect(page.locator('[data-case-timeline]')).toContainText(information);
        const afterFollowUp = await snapshot(page, uuid);
        expect(afterFollowUp.raw_report).toEqual(beforeFollowUp.raw_report);
        expect(afterFollowUp.follow_ups).toHaveLength(1);
        citizen = await tracking(page, uuid);
        expect(citizen.follow_ups[0].content).toBe(information);

        await admin.reload();
        await expect(admin.locator('#case-follow-ups')).toContainText(information);
        administrator = await tracking(admin, uuid, true);
        expect(administrator.follow_ups[0].uuid).toBe(citizen.follow_ups[0].uuid);
        const actionExplanation = 'Fictional corrective action has been taken after reviewing the linked additional information.';
        administrator = await stageDecision(admin, uuid, reference, 'action_taken', actionExplanation,
            citizen.follow_ups[0].submitted_at);
        await page.reload();
        await expect(page.locator('[data-case-step][data-stage=action_taken]')).toHaveAttribute('aria-current', 'step');
        const closedExplanation = 'Fictional corrective work and follow-up are complete, so this original case is closed.';
        await stageDecision(admin, uuid, reference, 'closed', closedExplanation, administrator.timeline.at(-1).occurred_at);
        await page.reload();
        await expect(page.locator('[data-case-step][data-stage=closed]')).toHaveAttribute('aria-current', 'step');
        await expect(page.locator('[data-case-step][data-state=completed]')).toHaveCount(4);
        await expect(page.locator('[data-case-timeline] [data-case-event]')).toHaveCount(6);
        await expect(page.locator('[data-case-follow-up-form]')).toHaveCount(0);
        await expect(page.locator('[data-case-page]')).toContainText(reference);
        await expect(page.locator('body')).not.toContainText(privateMarker);

        const final = await tracking(page, uuid);
        expect(final.reference).toBe(reference);
        expect(final.case_stage).toBe('closed');
        expect(final.can_submit_follow_up).toBe(false);
        expect(final.timeline.map((entry) => entry.type)).toEqual([
            'submission', 'case_stage_changed', 'case_stage_changed', 'follow_up', 'case_stage_changed', 'case_stage_changed',
        ]);
        expect(final.timeline.filter((entry) => entry.case_stage).map((entry) => entry.case_stage))
            .toEqual(['received', 'verified', 'under_investigation', 'action_taken', 'closed']);
        expect(final.timeline.filter((entry) => entry.explanation).map((entry) => entry.explanation))
            .toEqual([verifiedExplanation, investigationExplanation, actionExplanation, closedExplanation]);
        const times = final.timeline.map((entry) => entry.occurred_at);
        expect(times).toEqual([...times].sort());
        expect(JSON.stringify(final)).not.toContain(privateMarker);
        expect(final.timeline.every((entry) => !('administrator' in entry) && !('private_notes' in entry))).toBe(true);
        const after = await state(page);
        expect(after.reports).toHaveLength(before.reports.length + 1);
        expect(after.public_summary_count).toBe(before.public_summary_count);
        const completed = await snapshot(page, uuid);
        expect(completed.follow_ups).toHaveLength(1);
        expect(completed.case_events).toBe(4);
        expect(completed.evidence_count).toBe(0);
        const originalFields = (report) => Object.fromEntries(Object.entries(report)
            .filter(([key]) => !['status', 'case_stage', 'case_stage_version', 'updated_at'].includes(key)));
        expect(originalFields(completed.raw_report)).toEqual(originalFields(original.raw_report));
        expect((await page.request.get(`/public-reports/${reference}`)).status()).toBe(404);
        await page.screenshot({ path: `review/case-lifecycle-follow-up/complete-workflow-${test.info().project.name}.png`, fullPage: true });
    } finally {
        await adminContext.close();
    }
});
