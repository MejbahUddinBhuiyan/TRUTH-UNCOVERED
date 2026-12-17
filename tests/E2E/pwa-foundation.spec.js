import { test, expect } from '@playwright/test';

const approved = [
    '/offline.html', '/offline-report.html', '/offline-legacy.html', '/simple-offline.css', '/offline-report.css', '/offline-dashboard.css', '/notifications.css',
    '/manifest.webmanifest', '/icons/icon-192.png', '/icons/icon-512.png',
    ...['storage', 'association', 'dashboard', 'workspace', 'i18n', 'workspace-view', 'dialogs', 'session', 'sync', 'sync-panel', 'pwa', 'notifications',
        'simple', 'simple-storage', 'simple-sync', 'simple-view', 'simple-i18n', 'online-bridge'].map((name) => `/build/offline/${name}.js`),
    '/build/offline/reference.json',
].sort();

async function install(page) {
    await page.goto('/offline.html');
    await page.evaluate(async () => {
        await navigator.serviceWorker.register('/sw.js', { scope: '/', updateViaCache: 'none' });
        await navigator.serviceWorker.ready;
    });
    await page.reload();
    await expect.poll(() => page.evaluate(() => Boolean(navigator.serviceWorker.controller))).toBe(true);
}

test('service worker installs only approved public assets and preserves unrelated storage', async ({ page }) => {
    await page.goto('/offline.html');
    await page.evaluate(async () => {
        await (await caches.open('truth-uncovered-shell-v6')).put('/fictional-old-shell', new Response('Old fictional shell'));
        await (await caches.open('fictional-unrelated-cache')).put('/fictional-preservation', new Response('Preserve'));
        localStorage.setItem('fictional-preservation-proof', 'preserved');
    });
    await install(page);
    const state = await page.evaluate(async () => {
        const names = await caches.keys();
        const shells = names.filter((name) => name.startsWith('truth-uncovered-shell-'));
        return { names, shells,
            assets: shells.length === 1 ? (await (await caches.open(shells[0])).keys()).map((request) => new URL(request.url).pathname).sort() : [],
            proof: localStorage.getItem('fictional-preservation-proof') };
    });
    expect(state.shells).toHaveLength(1);
    expect(state.assets).toEqual(approved);
    expect(state.names).not.toContain('truth-uncovered-shell-v6');
    expect(state.names).toContain('fictional-unrelated-cache');
    expect(state.proof).toBe('preserved');

    await page.request.get('/reports/offline-context');
    await page.goto('/login');
    const cached = await page.evaluate(async (name) => (await (await caches.open(name)).keys()).map((request) => new URL(request.url).pathname), state.shells[0]);
    expect(cached.sort()).toEqual(approved);
    expect(cached.some((name) => name.startsWith('/api/') || name.startsWith('/admin/') || name.startsWith('/reports/'))).toBe(false);
});

test('cached PWA navigates offline through safe shells and keeps static styles available', async ({ page, context }) => {
    await install(page);
    await context.setOffline(true);
    await page.goto('/reports/create');
    await expect(page.locator('[data-simple-offline]')).toBeVisible();
    await expect(page.locator('body')).toHaveCSS('background-color', 'rgb(245, 249, 246)');
    await page.goto('/admin/dashboard');
    await expect(page.locator('[data-t="workspace"]')).toHaveAttribute('href', '/offline-report.html?view=new');
    await expect(page.locator('[data-t="drafts"]')).toHaveAttribute('href', '/offline-report.html?view=drafts');
    await expect(page.locator('#connection-status')).toContainText('Connection unavailable');
    await context.setOffline(false);
});

test('uncached offline first visit cannot claim the application code is available', async ({ page, context }) => {
    await context.setOffline(true);
    const result = await page.goto('/offline-report.html').then(() => 'loaded', () => 'unavailable');
    expect(result).toBe('unavailable');
    await context.setOffline(false);
});

test('a reachable network with a failing Laravel navigation uses the safe fallback', async ({ page }) => {
    await install(page);
    await page.goto('/__e2e/unavailable');
    await expect(page.locator('[data-t="workspace"]')).toBeVisible();
    await expect(page.locator('[data-t="notice"]')).toContainText('An earlier online visit is required');
    await expect(page.locator('#connection-status')).toContainText('Server reachable');
});
