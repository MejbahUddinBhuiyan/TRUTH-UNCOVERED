import test, { after } from 'node:test';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { existsSync, readFileSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { chromium, expect } from '@playwright/test';

const root = fileURLToPath(new URL('../../', import.meta.url));
const origin = 'http://analytics.test';
const browserPaths = {
    chrome: 'C:/Program Files/Google/Chrome/Application/chrome.exe',
    edge: 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',
};
const executablePath = process.env.TU_TEST_BROWSER
    ? browserPaths[process.env.TU_TEST_BROWSER]
    : Object.values(browserPaths).find(existsSync);
assert.ok(executablePath && existsSync(executablePath), 'The requested Chrome or Edge browser must be installed.');
const manifest = JSON.parse(readFileSync(path.join(root, 'public/build/manifest.json'), 'utf8'));
const assets = new Set(Object.values(manifest).flatMap((entry) => [entry.file, ...(entry.css ?? []), ...(entry.assets ?? [])]));
const html = new Map();
const browser = await chromium.launch({ executablePath, headless: true });
after(() => browser.close());

function render(locale) {
    if (!html.has(locale)) {
        const php = `
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
            Illuminate\\Support\\Facades\\Http::preventStrayRequests();
            $app->instance('request', Illuminate\\Http\\Request::create('${origin}/analytics'));
            Illuminate\\Support\\Facades\\URL::forceRootUrl('${origin}');
            $app->make(Illuminate\\Foundation\\Vite::class)->useHotFile(sys_get_temp_dir().'/analytics-browser-unused-hot');
            $app->setLocale($argv[1]);
            view()->share('errors', new Illuminate\\Support\\ViewErrorBag);
            echo view('analytics.index')->render();
        `;
        html.set(locale, execFileSync('php', ['-r', php, locale], {
            cwd: root, encoding: 'utf8',
            env: { ...process.env, APP_ENV: 'testing', APP_URL: origin, ASSET_URL: '', SESSION_DRIVER: 'array', CACHE_STORE: 'array', DB_CONNECTION: 'sqlite', DB_DATABASE: ':memory:', DB_URL: '' },
        }));
    }
    return html.get(locale);
}

const permitted = {
    total: 12,
    by_category: [{ category: 'Bribery', count: 5 }, { category: 'Hazard', count: 7 }],
    by_division: [{ division: 'Dhaka', count: 7 }, { division: 'Sylhet', count: 5 }],
    by_district: [{ division: 'Dhaka', district: 'Gazipur', count: 7 }, { division: 'Sylhet', district: 'Sylhet', count: 5 }],
    by_month: [{ month: '2026-01', count: 7 }, { month: '2026-02', count: 5 }],
    privacy: { minimum_group_size: 5, suppression: 'whole_partition_and_small_filter_complement', withheld_value: null },
};

const calculatorPermitted = {
    currency: 'BDT', average_amount_bdt: '1234567890.12', eligible_sample_count: 12, insufficient_data: false,
    privacy: { minimum_group_size: 5, policy: 'whole_atomic_cohorts_and_small_filter_complement' },
};

async function dashboard(locale, width) {
    const pageHtml = render(locale);
    const context = await browser.newContext({ viewport: { width, height: 900 }, serviceWorkers: 'block' });
    context.setDefaultTimeout(5000);
    const state = { mode: 'permitted', requests: [], calculatorMode: 'permitted', calculatorRequests: [], summaryMode: 'available', summaryRequests: [], errors: [] };
    await context.route('**/*', async (route) => {
        const url = new URL(route.request().url());
        if (url.origin !== origin) return route.abort();
        if (url.pathname === '/analytics') return route.fulfill({ contentType: 'text/html; charset=utf-8', body: pageHtml });
        if (url.pathname === '/api/v1/public/analytics/incidents') {
            state.requests.push(Object.fromEntries(url.searchParams));
            if (state.mode === 'error') return route.fulfill({ status: 503, json: { message: 'Service unavailable' } });
            if (state.mode === 'pending') return new Promise((resolve) => {
                state.releaseIncidents = async () => { await route.fulfill({ json: { data: permitted } }); resolve(); };
            });
            const data = structuredClone(permitted);
            if (state.mode === 'seven_categories') {
                const categories = Object.keys(JSON.parse(pageHtml.match(/id="analytics-config">(.*?)<\/script>/s)[1]).categoryNames);
                data.by_category = categories.map((category) => ({ category, count: 10 }));
                data.total = categories.length * 10;
            }
            if (state.mode === 'withheld') for (const key of ['total', 'by_category', 'by_division', 'by_district', 'by_month']) data[key] = null;
            if (state.mode === 'empty') for (const key of ['by_category', 'by_division', 'by_district', 'by_month']) data[key] = [];
            return route.fulfill({ json: { data } });
        }
        if (url.pathname === '/api/v1/public/analytics/bribe-average') {
            state.calculatorRequests.push(Object.fromEntries(url.searchParams));
            if (state.calculatorMode === 'error') return route.fulfill({ status: 503, json: { message: 'Service unavailable' } });
            if (state.calculatorMode === 'invalid_filters') return route.fulfill({ status: 422, json: { errors: { category: ['Invalid filter'] } } });
            if (state.calculatorMode === 'invalid_json') return route.fulfill({ contentType: 'application/json', body: '{' });
            const data = structuredClone(calculatorPermitted);
            if (state.calculatorMode === 'zero') data.average_amount_bdt = '0.00';
            if (state.calculatorMode === 'withheld') Object.assign(data, { average_amount_bdt: null, eligible_sample_count: null, insufficient_data: true });
            if (state.calculatorMode === 'invalid_currency') data.currency = 'USD';
            if (state.calculatorMode === 'inconsistent_nulls') data.average_amount_bdt = null;
            if (state.calculatorMode === 'small_sample') data.eligible_sample_count = 4;
            return route.fulfill({ json: { data } });
        }
        if (url.pathname === '/api/v1/public/analytics/summary') {
            const body = route.request().postDataJSON();
            state.summaryRequests.push(body);
            const summary = body.language === 'bn' ? 'অনুমোদিত সামগ্রিক হিসাবের পরীক্ষামূলক সারসংক্ষেপ।' : 'A fixture summary of permitted aggregate figures.';
            const reply = (text = summary) => route.fulfill({ json: { data: { status: 'available', summary: text, language: body.language } } });
            if (state.summaryMode === 'pending') return new Promise((resolve) => {
                state.releaseSummary = async (text) => { await reply(text).catch(() => {}); resolve(); };
            });
            if (state.summaryMode === 'network') return route.abort('failed');
            if (state.summaryMode === 'quota') return route.fulfill({ status: 429, json: { message: 'Too many attempts.' } });
            if (state.summaryMode === 'unavailable') return route.fulfill({ status: 503, json: { data: { status: 'unavailable', summary: null, language: body.language } } });
            if (state.summaryMode === 'invalid') return route.fulfill({ json: { data: { status: 'available', summary: null, language: body.language } } });
            if (state.summaryMode === 'invalid_language') return route.fulfill({ json: { data: { status: 'available', summary, language: body.language === 'en' ? 'bn' : 'en' } } });
            return reply();
        }
        const asset = url.pathname.replace(/^\/build\//, '');
        if (url.pathname.startsWith('/build/') && assets.has(asset)) {
            return route.fulfill({ contentType: asset.endsWith('.css') ? 'text/css' : 'text/javascript', body: readFileSync(path.join(root, 'public/build', asset)) });
        }
        return route.abort();
    });
    const page = await context.newPage();
    page.on('pageerror', (error) => state.errors.push(error.message));
    await page.goto(`${origin}/analytics`);
    const config = await page.locator('#analytics-config').evaluate((node) => JSON.parse(node.textContent));
    await expect(page.locator('[data-analytics-status]')).toHaveText(config.messages.loaded);
    await expect(page.locator('[data-bribe-status]')).toHaveText(config.messages.calculator_loaded);
    return { page, context, config, state };
}

test('real built dashboard renders translated counts and monthly labels at desktop and mobile widths', async () => {
    for (const locale of ['en', 'bn']) {
        for (const width of [1280, 768, 390, 375, 360, 320]) {
            const { page, context, config, state } = await dashboard(locale, width);
            try {
                const number = new Intl.NumberFormat(locale === 'bn' ? 'bn-BD' : 'en-BD');
                await expect(page.locator('h1')).toHaveText(config.messages.heading);
                await expect(page.locator('[data-analytics-total]')).toHaveText(number.format(12));
                const money = new Intl.NumberFormat(locale === 'bn' ? 'bn-BD' : 'en-BD', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                const calculator = page.locator('[data-bribe-calculator]');
                await expect(calculator).toContainText(config.messages.calculator_disclaimer);
                await expect(page.locator('[data-bribe-average]')).toHaveText(money.format(1234567890.12));
                await expect(page.locator('[data-bribe-currency]')).toHaveText(config.messages.calculator_currency);
                await expect(page.locator('[data-bribe-sample]')).toHaveText(number.format(12));
                await expect(page.locator('[data-bribe-context]')).toContainText(config.messages.all_categories);
                await expect(page.locator('[data-bribe-context]')).toContainText(config.messages.all_divisions);
                await expect(page.locator('[data-bribe-context]')).toContainText(config.messages.all_districts);
                await expect(page.locator('[data-bribe-status]')).toHaveAttribute('aria-live', 'polite');
                await expect(page.locator('[data-ai-generate]')).toHaveText(config.messages.ai_generate);
                await expect(page.locator('[data-ai-status]')).toHaveText(config.messages.ai_ready);
                await expect(page.locator('[data-ai-summary]')).toContainText(config.messages.ai_notice);
                assert.equal(state.summaryRequests.length, 0, 'Opening the dashboard must never request an AI summary.');
                await expect(page.locator('[data-analytics-series="by_category"] dt')).toHaveText([config.categoryNames.Bribery, config.categoryNames.Hazard]);
                await expect(page.locator('[data-analytics-series="by_category"] dd')).toHaveText([number.format(5), number.format(7)]);
                await expect(page.locator('[data-analytics-series="by_division"] dt')).toHaveText([config.divisionNames.Dhaka, config.divisionNames.Sylhet]);
                await expect(page.locator('[data-analytics-series="by_district"] dt')).toHaveText([
                    `${config.districtNames.Gazipur} (${config.divisionNames.Dhaka})`,
                    `${config.districtNames.Sylhet} (${config.divisionNames.Sylhet})`,
                ]);
                const months = await page.evaluate((language) => [0, 1].map((month) => new Intl.DateTimeFormat(language, { month: 'long', year: 'numeric' }).format(new Date(2026, month, 1))), locale === 'bn' ? 'bn-BD' : 'en-BD');
                await expect(page.locator('[data-analytics-series="by_month"] dt')).toHaveText(months);
                await expect(page.locator('[data-analytics-series="by_month"] dd')).toHaveText([number.format(7), number.format(5)]);
                assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), true, `${locale} ${width}px must not overflow horizontally`);
                if (locale === 'bn') assert.match(await page.locator('body').evaluate((node) => getComputedStyle(node).fontFamily), /Noto Sans Bengali/);
                assert.deepEqual(state.errors, []);
            } finally {
                await context.close();
            }
        }
    }
});

test('seven categories stay readable without nested scrolling and filters support keyboard use at review widths', async () => {
    for (const locale of ['en', 'bn']) {
        for (const width of [360, 390, 768, 1280]) {
            const { page, context, config, state } = await dashboard(locale, width);
            try {
                const form = page.locator('[data-analytics-filters]');
                state.mode = 'seven_categories';
                await form.locator('[name=category]').selectOption('Bribery');
                await expect(page.locator('[data-analytics-filter-status]')).toHaveText(config.messages.filters_pending);
                await expect(form.locator('[name=category]')).toHaveAttribute('data-selected', 'true');
                const applied = page.waitForResponse((response) => new URL(response.url()).pathname === '/api/v1/public/analytics/incidents');
                const apply = form.locator('button[type=submit]');
                await apply.focus();
                assert.equal(await apply.evaluate((node) => getComputedStyle(node).outlineStyle), 'solid');
                assert.ok(await apply.evaluate((node) => parseFloat(getComputedStyle(node).outlineWidth) >= 3));
                await page.keyboard.press('Enter');
                await applied;
                await expect(page.locator('[data-analytics-filter-status]')).toHaveText(config.messages.filters_applied);
                await expect(page.locator('[data-bribe-context]')).toContainText(config.categoryNames.Bribery);
                const chart = page.locator('[data-analytics-series=by_category] [data-analytics-rows]');
                await expect(chart.locator('dt')).toHaveText(Object.values(config.categoryNames));
                await expect(chart.locator('dd')).toHaveText(Array(7).fill(new Intl.NumberFormat(locale === 'bn' ? 'bn-BD' : 'en-BD').format(10)));
                assert.equal(await chart.evaluate((node) => node.scrollHeight <= node.clientHeight), true, `${locale} ${width}px categories must not scroll internally`);
                assert.equal(await chart.evaluate((node) => getComputedStyle(node).overflowY), 'visible');
                assert.ok(await chart.locator('dt').first().evaluate((node) => parseFloat(getComputedStyle(node).fontSize) >= 16));
                assert.ok(await chart.locator('dd').first().evaluate((node) => parseFloat(getComputedStyle(node).fontSize) >= 20));
                for (const control of await form.locator('input, select, button').all()) {
                    const box = await control.boundingBox();
                    assert.ok(box.height >= 44 && box.x >= 0 && box.x + box.width <= width, `${locale} ${width}px filter target must fit and be at least 44px high`);
                }
                await form.locator('[name=division]').focus();
                await page.keyboard.press('Tab');
                await expect(form.locator('[name=district]')).toBeFocused();
                assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), true);
                assert.deepEqual(state.errors, []);
            } finally {
                await context.close();
            }
        }
    }
});

test('repeated unavailable chart explanations share one message and loading clears stale charts', async () => {
    const { page, context, config, state } = await dashboard('bn', 390);
    try {
        const form = page.locator('[data-analytics-filters]');
        for (const mode of ['withheld', 'empty', 'error']) {
            state.mode = mode;
            const refreshed = page.waitForResponse((response) => new URL(response.url()).pathname === '/api/v1/public/analytics/incidents');
            await form.locator('button[type=submit]').click();
            await refreshed;
            const shared = page.locator('[data-analytics-shared-message]');
            await expect(shared).toBeVisible();
            await expect(shared).toHaveText(config.messages[mode]);
            for (const message of await page.locator('[data-analytics-series] [data-analytics-message]').all()) await expect(message).toBeHidden();
            await expect(page.locator('#analytics-privacy')).toContainText(config.messages.privacy);
            await expect(page.locator('[data-analytics-rows] dt')).toHaveCount(0);
        }
        state.mode = 'pending';
        const requested = page.waitForRequest((request) => new URL(request.url()).pathname === '/api/v1/public/analytics/incidents');
        await form.locator('button[type=submit]').click();
        await requested;
        await expect(page.locator('[data-analytics-results]')).toHaveAttribute('aria-busy', 'true');
        await expect(page.locator('[data-analytics-shared-message]')).toHaveText(config.messages.loading);
        await expect(page.locator('[data-analytics-rows] dt')).toHaveCount(0);
        await state.releaseIncidents();
        await expect(page.locator('[data-analytics-status]')).toHaveText(config.messages.loaded);
        await expect(page.locator('[data-analytics-shared-message]')).toBeHidden();
        await expect(page.locator('[data-analytics-rows] dt')).toHaveCount(8);
        assert.deepEqual(state.errors, []);
    } finally {
        await context.close();
    }
});

test('calculator shares filters and distinguishes withheld amounts from valid zero without breaking incident statistics', async () => {
    const { page, context, config, state } = await dashboard('en', 375);
    const form = page.locator('[data-analytics-filters]');
    const calculator = page.locator('[data-bribe-calculator]');
    const average = page.locator('[data-bribe-average]');
    const sample = page.locator('[data-bribe-sample]');
    const status = page.locator('[data-bribe-status]');
    async function apply() {
        const response = page.waitForResponse((response) => new URL(response.url()).pathname === '/api/v1/public/analytics/bribe-average');
        await form.locator('button[type="submit"]').click();
        await response;
        await expect(calculator).toHaveAttribute('aria-busy', 'false');
    }
    try {
        await form.locator('[name=division]').selectOption('Dhaka');
        await form.locator('[name=district]').selectOption('Gazipur');
        await form.locator('[name=category]').selectOption('Bribery');
        await form.locator('[name=start_date]').fill('2026-01-01');
        await form.locator('[name=end_date]').fill('2026-01-31');
        await apply();
        assert.deepEqual(state.calculatorRequests.at(-1), state.requests.at(-1));
        assert.deepEqual(state.calculatorRequests.at(-1), { division: 'Dhaka', district: 'Gazipur', category: 'Bribery', start_date: '2026-01-01', end_date: '2026-01-31' });
        const selected = page.locator('[data-bribe-context]');
        for (const text of [config.categoryNames.Bribery, config.divisionNames.Dhaka, config.districtNames.Gazipur, config.messages.start_date, config.messages.end_date]) await expect(selected).toContainText(text);
        await expect(selected).not.toContainText(config.messages.calculator_any_date);

        state.calculatorMode = 'withheld';
        await apply();
        await expect(average).toHaveText('');
        await expect(sample).toHaveText('');
        await expect(status).toHaveText(config.messages.calculator_withheld);
        await expect(page.locator('[data-analytics-total]')).toHaveText('12');

        state.calculatorMode = 'zero';
        await apply();
        await expect(average).toHaveText('0.00');
        await expect(sample).toHaveText('12');
        await expect(status).toHaveText(config.messages.calculator_loaded);

        const response = page.waitForResponse((response) => new URL(response.url()).pathname === '/api/v1/public/analytics/bribe-average');
        await page.locator('[data-analytics-clear]').click();
        await response;
        await expect(calculator).toHaveAttribute('aria-busy', 'false');
        assert.deepEqual(state.calculatorRequests.at(-1), {});
        await expect(selected).toContainText(config.messages.all_categories);
        await expect(selected).toContainText(config.messages.calculator_any_date);
        assert.deepEqual(state.errors, []);
    } finally {
        await context.close();
    }
});

test('calculator errors and malformed data clear prior figures, retry safely, and stay independent from incident errors', async () => {
    const { page, context, config, state } = await dashboard('en', 320);
    const calculator = page.locator('[data-bribe-calculator]');
    const average = page.locator('[data-bribe-average]');
    const sample = page.locator('[data-bribe-sample]');
    const status = page.locator('[data-bribe-status]');
    async function refresh(retry = false) {
        const response = page.waitForResponse((response) => new URL(response.url()).pathname === '/api/v1/public/analytics/bribe-average');
        await (retry ? page.locator('[data-bribe-retry]') : page.locator('[data-analytics-filters] button[type="submit"]')).click();
        await response;
        await expect(calculator).toHaveAttribute('aria-busy', 'false');
    }
    try {
        for (const mode of ['error', 'invalid_json', 'invalid_currency', 'inconsistent_nulls', 'small_sample', 'invalid_filters']) {
            state.calculatorMode = mode;
            await refresh();
            await expect(average).toHaveText('');
            await expect(sample).toHaveText('');
            await expect(status).toHaveText(mode === 'invalid_filters' ? config.messages.calculator_invalid_filters : config.messages.calculator_error);
            await expect(page.locator('[data-bribe-retry]')).toBeVisible();
            await expect(page.locator('[data-analytics-total]')).toHaveText('12');
        }
        state.calculatorMode = 'permitted';
        await refresh(true);
        await expect(average).toHaveText('1,234,567,890.12');
        await expect(sample).toHaveText('12');
        await expect(page.locator('[data-bribe-retry]')).toBeHidden();
        state.mode = 'error';
        await refresh();
        await expect(page.locator('[data-analytics-status]')).toHaveText(config.messages.error);
        await expect(status).toHaveText(config.messages.calculator_loaded);
        await expect(average).toHaveText('1,234,567,890.12');
        await expect(sample).toHaveText('12');
        assert.deepEqual(state.errors, []);
    } finally {
        await context.close();
    }
});

test('filters use canonical values; withheld, empty and failed responses never become chart values', async () => {
    const { page, context, config, state } = await dashboard('en', 375);
    const form = page.locator('[data-analytics-filters]');
    const total = page.locator('[data-analytics-total]');
    const totalMessage = page.locator('[data-analytics-total-message]');
    const messages = page.locator('[data-analytics-series] [data-analytics-message]');
    async function refresh(action = () => form.locator('button[type="submit"]').click()) {
        const response = page.waitForResponse((response) => new URL(response.url()).pathname === '/api/v1/public/analytics/incidents');
        await action();
        await response;
        await expect(page.locator('[data-analytics-results]')).toHaveAttribute('aria-busy', 'false');
    }
    try {
        await form.locator('[name="division"]').selectOption('Dhaka');
        await expect(form.locator('[name="district"] option[value="Sylhet"]')).toHaveCount(0);
        await form.locator('[name="district"]').selectOption('Gazipur');
        await form.locator('[name="category"]').selectOption('Hazard');
        await form.locator('[name="start_date"]').fill('2026-01-01');
        await form.locator('[name="end_date"]').fill('2026-02-28');
        await refresh();
        assert.deepEqual(state.requests.at(-1), { division: 'Dhaka', district: 'Gazipur', category: 'Hazard', start_date: '2026-01-01', end_date: '2026-02-28' });
        await refresh(() => page.locator('[data-analytics-clear]').click());
        assert.deepEqual(state.requests.at(-1), {});
        for (const name of ['division', 'district', 'category', 'start_date', 'end_date']) await expect(form.locator(`[name="${name}"]`)).toHaveValue('');
        await expect(form.locator('[name="district"] option[value="Sylhet"]')).toHaveCount(1);

        state.mode = 'withheld';
        await refresh();
        await expect(total).toHaveText('');
        await expect(totalMessage).toHaveText(config.messages.withheld);
        await expect(messages).toHaveText(Array(4).fill(config.messages.withheld));
        await expect(page.locator('[data-analytics-rows] dt')).toHaveCount(0);

        state.mode = 'empty';
        await refresh();
        await expect(total).toHaveText('12');
        await expect(messages).toHaveText(Array(4).fill(config.messages.empty));
        await expect(page.locator('[data-analytics-rows] dt')).toHaveCount(0);

        state.mode = 'error';
        await refresh();
        await expect(total).toHaveText('');
        await expect(totalMessage).toHaveText(config.messages.error);
        await expect(messages).toHaveText(Array(4).fill(config.messages.error));
        await expect(page.locator('[data-analytics-rows] dt')).toHaveCount(0);
        await expect(page.locator('[data-analytics-retry]')).toBeVisible();

        state.mode = 'permitted';
        await refresh(() => page.locator('[data-analytics-retry]').click());
        await expect(total).toHaveText('12');
        await expect(page.locator('[data-analytics-rows] dt')).toHaveCount(8);
        await expect(page.locator('[data-analytics-retry]')).toBeHidden();
        assert.deepEqual(state.errors, []);
    } finally {
        await context.close();
    }
});

test('AI summaries are opt-in, use applied filters and selected language, and render as text only', async () => {
    for (const locale of ['en', 'bn']) {
        const { page, context, config, state } = await dashboard(locale, 375);
        try {
            const form = page.locator('[data-analytics-filters]');
            const section = page.locator('[data-ai-summary]');
            const button = page.locator('[data-ai-generate]');
            const output = page.locator('[data-ai-text]');
            await form.locator('[name=division]').selectOption('Dhaka');
            await form.locator('[name=district]').selectOption('Gazipur');
            await form.locator('[name=category]').selectOption('Bribery');
            await form.locator('[name=start_date]').fill('2026-01-01');
            await form.locator('[name=end_date]').fill('2026-01-31');
            let refreshed = page.waitForResponse((response) => new URL(response.url()).pathname === '/api/v1/public/analytics/bribe-average');
            await form.locator('button[type=submit]').click();
            await refreshed;
            await expect(page.locator('[data-bribe-calculator]')).toHaveAttribute('aria-busy', 'false');
            assert.equal(state.summaryRequests.length, 0, 'Applying filters must not call Gemini.');

            // Editing without Apply must not mislabel a summary of the displayed figures.
            await form.locator('[name=category]').selectOption('Extortion');
            state.summaryMode = 'pending';
            const requested = page.waitForRequest((request) => new URL(request.url()).pathname === '/api/v1/public/analytics/summary');
            await button.click();
            assert.equal((await requested).method(), 'POST');
            await expect(button).toBeDisabled();
            await expect(section).toHaveAttribute('aria-busy', 'true');
            await expect(page.locator('[data-ai-status]')).toHaveText(config.messages.ai_loading);
            assert.deepEqual(state.summaryRequests.at(-1), { division: 'Dhaka', district: 'Gazipur', category: 'Bribery', start_date: '2026-01-01', end_date: '2026-01-31', language: locale });
            const markup = '<img src=x onerror="window.__aiInjected=true"> '+(locale === 'bn' ? 'পরিসংখ্যানের ব্যাখ্যা।' : 'Explanation of supplied figures.');
            await state.releaseSummary(markup);
            await expect(output).toHaveText(markup);
            await expect(output).toBeVisible();
            await expect(output.locator('img, script')).toHaveCount(0);
            assert.equal(await page.evaluate(() => window.__aiInjected), undefined);
            await expect(section).toHaveAttribute('aria-busy', 'false');
            await expect(page.locator('[data-ai-status]')).toHaveText(config.messages.ai_generated);
            await expect(page.locator('[data-analytics-total]')).toHaveText(locale === 'bn' ? '১২' : '12');

            refreshed = page.waitForResponse((response) => new URL(response.url()).pathname === '/api/v1/public/analytics/bribe-average');
            await form.locator('button[type=submit]').click();
            await refreshed;
            await expect(output).toHaveText('');
            await expect(output).toBeHidden();
            await expect(page.locator('[data-ai-status]')).toHaveText(config.messages.ai_ready);
            assert.equal(state.summaryRequests.length, 1, 'A new filter selection clears the old summary without another AI call.');
            assert.deepEqual(state.errors, []);
        } finally {
            await context.close();
        }
    }
});

test('unavailable AI responses and aborted old summaries leave dashboard calculations usable', async () => {
    const { page, context, config, state } = await dashboard('en', 320);
    try {
        const button = page.locator('[data-ai-generate]');
        const output = page.locator('[data-ai-text]');
        const status = page.locator('[data-ai-status]');
        await button.click();
        await expect(status).toHaveText(config.messages.ai_generated);
        for (const mode of ['unavailable', 'quota', 'network', 'invalid', 'invalid_language']) {
            state.summaryMode = mode;
            await button.click();
            await expect(status).toHaveText(config.messages.ai_unavailable);
            await expect(output).toHaveText('');
            await expect(output).toBeHidden();
            await expect(button).toBeEnabled();
            await expect(page.locator('[data-analytics-total]')).toHaveText('12');
            await expect(page.locator('[data-bribe-average]')).toHaveText('1,234,567,890.12');
        }
        state.summaryMode = 'pending';
        const requested = page.waitForRequest((request) => new URL(request.url()).pathname === '/api/v1/public/analytics/summary');
        await button.click();
        await requested;
        await expect(button).toBeDisabled();
        const refreshed = page.waitForResponse((response) => new URL(response.url()).pathname === '/api/v1/public/analytics/bribe-average');
        await page.locator('[data-analytics-clear]').click();
        await refreshed;
        await expect(status).toHaveText(config.messages.ai_ready);
        await state.releaseSummary('A stale summary must never replace the new filter context.');
        await page.evaluate(() => new Promise(requestAnimationFrame));
        await expect(status).toHaveText(config.messages.ai_ready);
        await expect(output).toHaveText('');
        await expect(output).toBeHidden();
        await expect(button).toBeEnabled();
        assert.deepEqual(state.errors, []);
    } finally {
        await context.close();
    }
});
