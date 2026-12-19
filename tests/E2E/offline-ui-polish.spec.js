import { test, expect } from '@playwright/test';

test('offline toast is fixed, safe text, dismissible and supports scoped clearing', async ({ page }) => {
    await page.goto('/offline-report.html');
    await page.evaluate(async () => {
        const { notify, clearNotifications } = await import('/build/offline/notifications.js');
        window.testToastClear = clearNotifications;
        notify('<img src=x onerror=alert(1)> fictional', { kind: 'error', scope: 'test' });
    });
    const toast = page.locator('.tu-toast--error');
    await expect(toast).toBeVisible();
    await expect(toast).toContainText('<img src=x onerror=alert(1)> fictional');
    await expect(toast.locator('img')).toHaveCount(0);
    await expect(page.locator('.tu-toast-region')).toHaveCSS('position', 'fixed');
    await toast.getByRole('button', { name: 'Dismiss notification' }).click();
    await expect(toast).toHaveCount(0);
    await page.evaluate(async () => {
        const { notify } = await import('/build/offline/notifications.js');
        notify('Fictional progress', { kind: 'progress', scope: 'test' });
        window.testToastClear('test');
    });
    await expect(page.locator('.tu-toast--progress')).toHaveCount(0);
});

test('association uses explicit checkbox selection and clears it on vault change', async ({ page }) => {
    await page.goto('/offline-report.html');
    await page.evaluate(async () => {
        const { createSyncPanel } = await import('/build/offline/sync-panel.js');
        const { messages } = await import('/build/offline/i18n.js');
        const host = document.createElement('section');
        host.id = 'test-association';
        document.body.append(host);
        const panel = createSyncPanel(host, { translate: (key, lang) => messages[lang][key] || key });
        panel.setVault({ owner: 'guest:11111111-1111-4111-8111-111111111111' });
        panel.setDrafts([{ id: 'test', version: 1, payload: { title: 'Fictional draft' }, files: [] }]);
        window.testPanel = panel;
    });
    const host = page.locator('#test-association');
    const button = host.locator('[data-associate]');
    await expect(button).toBeDisabled();
    await host.getByRole('checkbox', { name: 'Fictional draft · v1' }).check();
    await expect(button).toBeEnabled();
    await page.evaluate(() => window.testPanel.setState({ language: 'bn' }));
    await expect(host.locator('[data-transfer-drafts] input')).toBeChecked();
    await page.evaluate(() => window.testPanel.setVault(null));
    await expect(host.locator('[data-transfer-drafts] input')).toHaveCount(0);
});
