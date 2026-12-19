const root = document.querySelector('[data-analytics-page]');

if (root) {
    const config = JSON.parse(document.getElementById('analytics-config').textContent);
    const messages = config.messages;
    const form = root.querySelector('[data-analytics-filters]');
    const division = form.elements.namedItem('division');
    const district = form.elements.namedItem('district');
    const start = form.elements.namedItem('start_date');
    const end = form.elements.namedItem('end_date');
    const status = root.querySelector('[data-analytics-status]');
    const results = root.querySelector('[data-analytics-results]');
    const retry = root.querySelector('[data-analytics-retry]');
    const total = root.querySelector('[data-analytics-total]');
    const totalMessage = root.querySelector('[data-analytics-total-message]');
    const locale = config.locale === 'bn' ? 'bn-BD' : 'en-BD';
    const number = new Intl.NumberFormat(locale);
    const month = new Intl.DateTimeFormat(locale, { month: 'long', year: 'numeric' });
    const keys = ['division', 'district', 'category', 'start_date', 'end_date'];
    const panels = [...root.querySelectorAll('[data-analytics-series]')];
    const sharedMessage = root.querySelector('[data-analytics-shared-message]');
    const filterStatus = root.querySelector('[data-analytics-filter-status]');
    const calculator = root.querySelector('[data-bribe-calculator]');
    const average = calculator.querySelector('[data-bribe-average]');
    const currency = calculator.querySelector('[data-bribe-currency]');
    const sample = calculator.querySelector('[data-bribe-sample]');
    const calculatorStatus = calculator.querySelector('[data-bribe-status]');
    const calculatorRetry = calculator.querySelector('[data-bribe-retry]');
    const dateFormat = new Intl.DateTimeFormat(locale, { day: 'numeric', month: 'short', year: 'numeric' });
    const decimalMark = number.formatToParts(1.1).find((part) => part.type === 'decimal').value;
    const ai = root.querySelector('[data-ai-summary]');
    const aiButton = ai.querySelector('[data-ai-generate]');
    const aiStatus = ai.querySelector('[data-ai-status]');
    const aiText = ai.querySelector('[data-ai-text]');
    let appliedSummaryFilters = new URLSearchParams();
    let activeSummaryRequest;
    let activeRequest;

    function updateFilterStatus() {
        const pending = keys.some((key) => form.elements.namedItem(key).value !== (appliedSummaryFilters.get(key) ?? ''));
        filterStatus.textContent = pending ? messages.filters_pending : messages.filters_applied;
        for (const select of form.querySelectorAll('select')) select.dataset.selected = String(Boolean(select.value));
    }

    function resetSummary(query) {
        activeSummaryRequest?.abort();
        activeSummaryRequest = null;
        appliedSummaryFilters = new URLSearchParams(query);
        aiText.textContent = '';
        aiText.hidden = true;
        aiStatus.textContent = messages.ai_ready;
        aiButton.disabled = false;
        ai.setAttribute('aria-busy', 'false');
    }

    // Generation is opt-in. Loading, filtering or retrying statistics never calls AI.
    aiButton.addEventListener('click', async () => {
        if (activeSummaryRequest) return;
        const controller = new AbortController();
        activeSummaryRequest = controller;
        const timer = setTimeout(() => controller.abort(), 25_000);
        aiButton.disabled = true;
        ai.setAttribute('aria-busy', 'true');
        aiText.textContent = '';
        aiText.hidden = true;
        aiStatus.textContent = messages.ai_loading;
        try {
            const response = await fetch(config.summaryEndpoint, {
                method: 'POST', credentials: 'same-origin', cache: 'no-store', signal: controller.signal,
                headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
                body: JSON.stringify({ ...Object.fromEntries(appliedSummaryFilters), language: config.locale }),
            });
            if (!response.ok) throw new Error('Summary unavailable');
            const { data } = await response.json();
            if (controller.signal.aborted || activeSummaryRequest !== controller) return;
            if (data?.status !== 'available' || data.language !== config.locale
                || typeof data.summary !== 'string' || !data.summary.trim() || data.summary.length > 4000) throw new Error('Invalid summary');
            // Model text is never interpreted as HTML, Markdown or executable code.
            aiText.textContent = data.summary;
            aiText.hidden = false;
            aiStatus.textContent = messages.ai_generated;
        } catch {
            if (activeSummaryRequest === controller) aiStatus.textContent = messages.ai_unavailable;
        } finally {
            clearTimeout(timer);
            if (activeSummaryRequest === controller) {
                activeSummaryRequest = null;
                aiButton.disabled = false;
                ai.setAttribute('aria-busy', 'false');
            }
        }
    });

    function formatAmount(value) {
        // Format the server's two-place decimal without converting money to a float.
        const [whole, fraction] = value.split('.');
        return `${number.format(BigInt(whole))}${decimalMark}${[...fraction].map((digit) => number.format(Number(digit))).join('')}`;
    }

    function showFilterContext(query) {
        const context = calculator.querySelector('[data-bribe-context]');
        context.replaceChildren();
        for (const key of keys) {
            const value = query.get(key);
            let text;
            if (key === 'category') text = value ? config.categoryNames[value] : messages.all_categories;
            else if (key === 'division') text = value ? config.divisionNames[value] : messages.all_divisions;
            else if (key === 'district') text = value ? config.districtNames[value] : messages.all_districts;
            else if (value) {
                const [year, month, day] = value.split('-').map(Number);
                const date = new Date(0);
                date.setFullYear(year, month - 1, day);
                text = dateFormat.format(date);
            } else text = messages.calculator_any_date;
            const item = document.createElement('div');
            item.className = 'min-w-0';
            const term = document.createElement('dt');
            term.className = 'font-semibold leading-7 text-slate-600';
            term.textContent = messages[key];
            const detail = document.createElement('dd');
            detail.className = 'leading-7';
            detail.textContent = text;
            item.append(term, detail);
            context.append(item);
        }
    }

    async function loadCalculator(query, sharedController) {
        const controller = new AbortController();
        const abort = () => controller.abort();
        sharedController.signal.addEventListener('abort', abort, { once: true });
        const timer = setTimeout(abort, 20_000);
        calculator.setAttribute('aria-busy', 'true');
        average.textContent = '';
        sample.textContent = '';
        currency.hidden = true;
        calculatorRetry.hidden = true;
        calculatorStatus.textContent = messages.calculator_loading;
        try {
            showFilterContext(query);
            const endpoint = new URL(config.calculatorEndpoint);
            endpoint.search = query.toString();
            const response = await fetch(endpoint, {
                headers: { Accept: 'application/json' }, credentials: 'same-origin',
                cache: 'no-store', signal: controller.signal,
            });
            if (!response.ok) throw new Error(response.status === 422 ? messages.calculator_invalid_filters : messages.calculator_error);
            const { data } = await response.json();
            if (sharedController.signal.aborted) return;
            if (!data || data.currency !== 'BDT') throw new Error('Invalid monetary aggregate');
            if (data.insufficient_data === true && data.average_amount_bdt === null && data.eligible_sample_count === null) {
                calculatorStatus.textContent = messages.calculator_withheld;
            } else if (data.insufficient_data === false && typeof data.average_amount_bdt === 'string'
                && /^(?:0|[1-9][0-9]{0,9})\.[0-9]{2}$/.test(data.average_amount_bdt)
                && Number.isSafeInteger(data.eligible_sample_count) && data.eligible_sample_count >= 5) {
                average.textContent = formatAmount(data.average_amount_bdt);
                sample.textContent = number.format(data.eligible_sample_count);
                currency.hidden = false;
                calculatorStatus.textContent = messages.calculator_loaded;
            } else throw new Error('Invalid monetary aggregate');
        } catch (error) {
            if (sharedController.signal.aborted) return;
            average.textContent = '';
            sample.textContent = '';
            currency.hidden = true;
            calculatorStatus.textContent = error.message === messages.calculator_invalid_filters
                ? messages.calculator_invalid_filters : messages.calculator_error;
            calculatorRetry.hidden = false;
        } finally {
            clearTimeout(timer);
            sharedController.signal.removeEventListener('abort', abort);
            if (!sharedController.signal.aborted) calculator.setAttribute('aria-busy', 'false');
        }
    }

    function updateDistricts(selected = district.value) {
        const options = division.value ? config.divisions[division.value] : Object.values(config.divisions).flat().sort();
        district.replaceChildren(new Option(messages.all_districts, ''));
        for (const value of options) {
            district.add(new Option(config.districtNames[value] ?? value, value));
        }
        district.value = options.includes(selected) ? selected : '';
    }

    function showMessage(panel, message) {
        const rows = panel.querySelector('[data-analytics-rows]');
        rows.replaceChildren();
        rows.hidden = true;
        const text = panel.querySelector('[data-analytics-message]');
        text.textContent = message;
        text.hidden = false;
    }

    function groupMessages() {
        const texts = panels.map((panel) => panel.querySelector('[data-analytics-message]'));
        const common = texts.every((text) => !text.hidden && text.textContent === texts[0].textContent);
        sharedMessage.textContent = common ? texts[0].textContent : '';
        sharedMessage.hidden = !common;
        if (common) for (const text of texts) text.hidden = true;
    }

    function label(key, row) {
        if (key === 'by_category') return config.categoryNames[row.category] ?? row.category;
        if (key === 'by_division') return config.divisionNames[row.division] ?? row.division;
        if (key === 'by_district') return `${config.districtNames[row.district] ?? row.district} (${config.divisionNames[row.division] ?? row.division})`;
        const [year, value] = row.month.split('-').map(Number);
        return month.format(new Date(year, value - 1, 1));
    }

    function renderSeries(panel, rows) {
        if (rows === null) return showMessage(panel, messages.withheld);
        if (!rows.length) return showMessage(panel, messages.empty);
        const target = panel.querySelector('[data-analytics-rows]');
        const maximum = Math.max(...rows.map((row) => row.count));
        const fragment = document.createDocumentFragment();
        for (const row of rows) {
            const item = document.createElement('div');
            item.className = 'flex items-start gap-3';
            const term = document.createElement('dt');
            term.className = 'min-w-0 flex-1 text-base font-semibold leading-7';
            term.textContent = label(panel.dataset.analyticsSeries, row);
            const track = document.createElement('div');
            track.className = 'mt-1 h-3 overflow-hidden rounded-full bg-emerald-50';
            track.setAttribute('aria-hidden', 'true');
            const bar = document.createElement('div');
            bar.className = 'h-full rounded-full bg-[#07655d]';
            bar.style.width = `${row.count / maximum * 100}%`;
            track.append(bar);
            term.append(track);
            const value = document.createElement('dd');
            value.className = 'shrink-0 text-xl font-extrabold leading-7 tabular-nums text-[#07655d]';
            value.textContent = number.format(row.count);
            item.append(term, value);
            fragment.append(item);
        }
        target.replaceChildren(fragment);
        target.hidden = false;
        panel.querySelector('[data-analytics-message]').hidden = true;
    }

    function validateData(data) {
        if (!data || !(data.total === null || Number.isSafeInteger(data.total) && data.total >= 0)) throw new Error('Invalid aggregate');
        for (const panel of panels) {
            const key = panel.dataset.analyticsSeries;
            const rows = data[key];
            if (rows === null) continue;
            if (!Array.isArray(rows)) throw new Error('Invalid aggregate');
            const fields = { by_category: ['category'], by_division: ['division'], by_district: ['division', 'district'], by_month: ['month'] }[key];
            for (const row of rows) {
                if (!row || !Number.isSafeInteger(row.count) || row.count < 0 || fields.some((field) => typeof row[field] !== 'string')) throw new Error('Invalid aggregate');
                if (key === 'by_month' && !/^\d{4}-(0[1-9]|1[0-2])$/.test(row.month)) throw new Error('Invalid month');
            }
        }
    }

    async function load() {
        activeRequest?.abort();
        const controller = new AbortController();
        activeRequest = controller;
        const query = new URLSearchParams();
        for (const key of keys) {
            const value = form.elements.namedItem(key).value;
            if (value) query.set(key, value);
        }
        // Keep filters when the existing language toggle reloads this page.
        const page = new URL(window.location.href);
        page.search = query.toString();
        window.history.replaceState(null, '', page);
        resetSummary(query);
        updateFilterStatus();
        const endpoint = new URL(config.endpoint);
        endpoint.search = query.toString();
        void loadCalculator(query, controller);
        results.setAttribute('aria-busy', 'true');
        retry.hidden = true;
        status.textContent = messages.loading;
        total.textContent = '';
        totalMessage.textContent = messages.loading;
        for (const panel of panels) showMessage(panel, messages.loading);
        groupMessages();
        try {
            const response = await fetch(endpoint, {
                headers: { Accept: 'application/json' }, credentials: 'same-origin',
                cache: 'no-store', signal: controller.signal,
            });
            if (!response.ok) throw new Error(response.status === 422 ? messages.invalid_filters : messages.error);
            const { data } = await response.json();
            validateData(data);
            if (controller.signal.aborted) return;
            total.textContent = data.total === null ? '' : number.format(data.total);
            totalMessage.textContent = data.total === null ? messages.withheld : '';
            for (const panel of panels) renderSeries(panel, data[panel.dataset.analyticsSeries]);
            groupMessages();
            status.textContent = messages.loaded;
        } catch (error) {
            if (controller.signal.aborted) return;
            status.textContent = error.message === messages.invalid_filters ? messages.invalid_filters : messages.error;
            total.textContent = '';
            totalMessage.textContent = messages.error;
            for (const panel of panels) showMessage(panel, messages.error);
            groupMessages();
            retry.hidden = false;
        } finally {
            if (!controller.signal.aborted) results.setAttribute('aria-busy', 'false');
        }
    }

    const initial = new URLSearchParams(window.location.search);
    for (const key of keys) form.elements.namedItem(key).value = initial.get(key) ?? '';
    updateDistricts(initial.get('district') ?? '');
    division.addEventListener('change', () => updateDistricts());
    form.addEventListener('change', updateFilterStatus);
    form.addEventListener('input', updateFilterStatus);
    function validateDates() {
        end.setCustomValidity(start.value && end.value && start.value > end.value ? messages.date_order : '');
    }
    start.addEventListener('input', validateDates);
    end.addEventListener('input', validateDates);
    form.addEventListener('submit', (event) => {
        event.preventDefault();
        validateDates();
        if (form.reportValidity()) load();
    });
    root.querySelector('[data-analytics-clear]').addEventListener('click', () => {
        form.reset();
        end.setCustomValidity('');
        updateDistricts('');
        load();
    });
    retry.addEventListener('click', load);
    calculatorRetry.addEventListener('click', () => {
        validateDates();
        if (form.reportValidity()) load();
    });
    load();
}
