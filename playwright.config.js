import { defineConfig } from '@playwright/test';
import { existsSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.dirname(fileURLToPath(import.meta.url));
const runtime = process.env.TU_E2E_RUNTIME || path.join(root, 'storage/framework/testing', `offline-browser-${process.pid}-${Date.now()}`);
process.env.TU_E2E_RUNTIME = runtime;

const browsers = [
    ['chrome', 'C:/Program Files/Google/Chrome/Application/chrome.exe'],
    ['edge', 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe'],
].filter(([, executable]) => existsSync(executable));

if (browsers.length === 0) throw new Error('Install Chrome or Edge to run the isolated browser suite.');

export default defineConfig({
    testDir: './tests/E2E',
    testMatch: '**/*.spec.js',
    fullyParallel: false,
    workers: 1,
    timeout: 60_000,
    expect: { timeout: 15_000 },
    outputDir: 'review/offline-pwa-artifacts/test-results',
    reporter: [['list'], ['json', { outputFile: 'review/offline-pwa-artifacts/playwright-results.json' }]],
    use: {
        baseURL: 'http://127.0.0.1:1377',
        headless: true,
        viewport: { width: 1280, height: 900 },
        screenshot: 'only-on-failure',
        trace: 'off',
        video: 'off',
        serviceWorkers: 'allow',
    },
    projects: browsers.map(([name, executablePath]) => ({
        name,
        use: { browserName: 'chromium', launchOptions: {
            executablePath,
            // Fail closed for nonlocal traffic, including service-worker requests
            // that page routing cannot intercept. Only fixture origins bypass it.
            proxy: { server: 'http://127.0.0.1:9', bypass: '127.0.0.1,localhost' },
        } },
    })),
    webServer: [
        { command: 'node scripts/offline-browser-server.mjs', url: 'http://127.0.0.1:1377/__e2e/ready', reuseExistingServer: false, timeout: 120_000 },
        { command: 'node scripts/offline-harness-server.mjs', url: 'http://127.0.0.1:5175/tests/Browser/offline-storage.html', reuseExistingServer: false, timeout: 60_000 },
    ],
});
