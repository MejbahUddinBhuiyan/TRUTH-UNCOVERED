import { test, expect } from '@playwright/test';

test('storage harness passes the original 17 and 21 new storage tests', async ({ page }) => {
    const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));
    await page.goto('http://127.0.0.1:5175/tests/Browser/offline-storage.html');
    await expect(page).toHaveTitle('PASS — Offline storage', { timeout: 60_000 });
    await expect(page.locator('#output')).toContainText('Tests: 38 passed, 0 failed');
    expect(errors).toEqual([]);
});

test('baseline dashboard harness retains all 12 tests and loads styles', async ({ page }) => {
    const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));
    await page.goto('http://127.0.0.1:5175/tests/Browser/offline-dashboard.html');
    await expect(page).toHaveTitle('PASS — Offline Dashboard');
    await expect(page.locator('#output')).toContainText('Tests: 12 passed, 0 failed');
    await expect(page.locator('.tu-dd-stats')).toHaveCSS('display', 'grid');
    expect(errors).toEqual([]);
});

test('dashboard localizes actual encrypted metadata without decrypting attachment bytes', async ({ page }) => {
    await page.goto('http://127.0.0.1:5175/tests/Browser/offline-dashboard.html');
    await expect(page).toHaveTitle('PASS — Offline Dashboard');
    const result = await page.evaluate(async () => {
        const { createGuestVault } = await import('/resources/js/offline/storage.js');
        const { createDraftDashboard } = await import('/resources/js/offline/dashboard.js');
        const reference = await (await fetch('/public/build/offline/reference.json')).json();
        const vault = await createGuestVault('Fictional-QA-passphrase-2026', 'Fictional-QA-passphrase-2026');
        const saved = await vault.save({
            payload: { title: '<img src=x onerror=alert(1)> Fictional report', category: 'Hazard', division: 'Dhaka', district: 'Gazipur' },
            files: [new File(['synthetic PDF metadata test'], 'fictional.pdf', { type: 'application/pdf' })],
        });
        // Corrupt only the fictional encrypted attachment. Metadata rendering must
        // not attempt to decrypt file bytes just to count or list the file.
        await new Promise((resolve, reject) => {
            const request = indexedDB.open('truth-uncovered-offline');
            request.onsuccess = () => {
                const db = request.result;
                const tx = db.transaction('drafts', 'readwrite');
                const store = tx.objectStore('drafts');
                const item = store.get([vault.owner, saved.id]);
                item.onsuccess = () => {
                    const record = item.result;
                    new Uint8Array(record.attachments[0].ciphertext)[0] ^= 1;
                    store.put(record);
                };
                tx.oncomplete = () => { db.close(); resolve(); };
                tx.onabort = () => { db.close(); reject(tx.error); };
            };
        });
        const metadata = await vault.list();
        const host = document.createElement('section');
        document.body.append(host);
        const dashboard = createDraftDashboard(host, { onNew() {}, onOpen() {}, onDelete() {}, onPreview() {} });
        dashboard.setState({ unlocked: true, language: 'bn', labels: reference.labels.bn });
        dashboard.setDrafts(metadata);
        const value = { text: host.textContent, images: host.querySelectorAll('img').length, metadataOnly: !(metadata[0].files[0] instanceof File), count: metadata[0].files.length };
        dashboard.clear();
        vault.lock();
        return value;
    });
    expect(result.text).toContain('জননিরাপত্তার ঝুঁকি');
    expect(result.text).toContain('ঢাকা');
    expect(result.text).toContain('গাজীপুর');
    expect(result.text).toContain('<img src=x onerror=alert(1)>');
    expect(result.images).toBe(0);
    expect(result.metadataOnly).toBe(true);
    expect(result.count).toBe(1);
});
