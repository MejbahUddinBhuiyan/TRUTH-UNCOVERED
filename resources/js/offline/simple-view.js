import { t } from './simple-i18n.js';

const field = (name, control, required = false) => `<label class="so-field" for="offline-${name}">
    <span><span data-field="${name}"></span>${required ? ' <span class="so-required" aria-hidden="true">*</span>' : ''}</span>
    ${control}
    <span class="so-field-error" id="offline-${name}-error" data-error="${name}" role="alert"></span>
</label>`;
const input = (name, attrs = '') => `<input id="offline-${name}" name="${name}" ${attrs}>`;

function refreshAmountField(root, reference, clear = false) {
    const input = root.querySelector('[name=bribe_amount]');
    const relevant = (reference?.bribe_amount_categories ?? ['Bribery', 'Extortion'])
        .includes(root.querySelector('[name=category]').value);
    root.querySelector('[data-bribe-amount-field]').hidden = !relevant;
    if (clear && !relevant) input.value = '';
}

export function clearValidation(root) {
    root.querySelectorAll('[data-error]').forEach((node) => { node.textContent = ''; });
    root.querySelectorAll('[aria-invalid]').forEach((node) => node.removeAttribute('aria-invalid'));
}

export function validateForm(form, locale = 'en') {
    clearValidation(form);
    let first;
    for (const control of form.elements) {
        if (!control.willValidate || control.validity.valid) continue;
        control.setAttribute('aria-invalid', 'true');
        const error = form.querySelector(`[data-error="${control.name || (control.matches('[data-password]') ? 'password' : '')}"]`);
        if (error) error.textContent = t(locale, form.hasAttribute('data-login-form') ? 'login_fields_invalid' : 'invalid_report');
        first ||= control;
    }
    first?.focus();
    return !first;
}

/** Static, public UI only. Callers control authentication and report state. */
export function render(root, { locale = 'en', reference } = {}) {
    // Installed before credentials exist. Even failed or stalled startup must
    // never fall through to native form navigation.
    root.addEventListener('submit', (event) => event.preventDefault(), true);
    root.innerHTML = `
        <div class="so-container so-topbar">
            <span class="so-connection" data-connection role="status" data-t="checking"></span>
            <div class="so-language" data-aria="language">
                <button type="button" data-lang="en">EN</button>
                <button type="button" data-lang="bn">বাংলা</button>
            </div>
        </div>

        <section class="so-container so-device-status" data-sync-summary data-aria="sync_summary" aria-label="${t(locale, 'sync_summary')}">
            <div class="so-notice" role="status" aria-live="polite" aria-atomic="true">
                <strong data-pending-count>${t(locale, 'awaiting_auth')}</strong>
                <p data-sync-state data-t="checking"></p>
            </div>
            <div class="so-notice so-pending" data-update-notice role="status" aria-live="polite" hidden>
                <p data-t="update_notice"></p>
                <button class="so-button so-secondary" type="button" data-update data-t="reload_update" hidden></button>
            </div>
            <p class="so-notice" data-recovery-notice role="status" aria-live="polite" hidden></p>
            <div class="so-notice so-enrollment">
                <p data-enrollment-status data-t="enrollment_missing"></p>
                <button class="so-text-button" type="button" data-enroll-device data-t="enroll_device" hidden></button>
                <button class="so-text-button" type="button" data-forget-enrollment data-t="forget_enrollment" hidden></button>
                <button class="so-text-button" type="button" data-logout data-t="logout" hidden></button>
            </div>
            <p class="so-notice so-pending" data-provisional-warning data-t="provisional_warning" role="note"></p>
        </section>

        <section class="so-container so-entry-wrap" data-entry>
            <div class="so-card so-login">
                <p class="so-eyebrow" data-t="welcome"></p>
                <h1 data-t="sign_in"></h1>
                <p class="so-muted" data-t="login_intro"></p>
                <div class="so-notice so-pending" data-pending>
                    <strong data-t="pending"></strong>
                    <p data-t="pending_help"></p>
                </div>
                <form data-login-form class="so-stack" autocomplete="on" method="post" novalidate>
                    <label class="so-field" for="offline-email">
                        <span data-t="email"></span>
                        <input id="offline-email" data-email name="email" type="email" autocomplete="email" maxlength="254" required disabled aria-describedby="offline-email-error">
                        <span id="offline-email-error" data-error="email" role="alert"></span>
                    </label>
                    <label class="so-field" for="offline-password" data-password-field hidden>
                        <span data-t="password"></span>
                        <input id="offline-password" data-password type="password" autocomplete="current-password" disabled aria-describedby="offline-password-error">
                        <span id="offline-password-error" data-error="password" role="alert"></span>
                    </label>
                    <p class="so-help" data-t="password_help"></p>
                    <button class="so-button so-full" data-continue type="submit" data-t="continue" disabled></button>
                </form>
                <p class="so-register"><a href="/register" data-t="register"></a></p>
            </div>
        </section>

        <div data-editor hidden>
            <section class="so-hero">
                <div class="so-container">
                    <p class="so-eyebrow" data-t="eyebrow"></p>
                    <h1 data-t="heading"></h1>
                    <p class="so-muted" data-t="intro"></p>
                </div>
            </section>
            <section class="so-container so-report-layout">
                <div class="so-main-column">
                    <div class="so-account-line">
                        <span><span data-t="account"></span>: <strong data-account></strong></span>
                        <button class="so-text-button" type="button" data-switch-account data-t="switch_account"></button>
                    </div>
                    <p class="so-notice so-verification" data-verification data-t="pending" hidden></p>
                    <div class="so-card">
                        <nav class="so-steps" data-aria="report_sections">
                            <a href="#offline-details" data-t="step_1"></a>
                            <a href="#offline-location" data-t="step_2"></a>
                            <a href="#offline-privacy" data-t="step_3"></a>
                        </nav>
                        <p class="so-help" data-t="required_hint"></p>
                        <form data-report-form class="so-stack" autocomplete="off" novalidate>
                            <section id="offline-details" class="so-stack so-form-section">
                                <h2 data-t="step_1"></h2>
                                ${field('category', '<select id="offline-category" name="category" required></select>', true)}
                                <div data-bribe-amount-field>
                                    ${field('bribe_amount', input('bribe_amount', 'type="text" inputmode="decimal" maxlength="13" pattern="(?:0|[1-9][0-9]{0,9})(?:[.][0-9]{1,2})?" data-placeholder="bribe_amount_placeholder"'))}
                                    <p id="offline-bribe-amount-help" class="so-help" data-field="bribe_amount_help"></p>
                                </div>
                                ${field('title', input('title', 'type="text" maxlength="200" minlength="5" required data-placeholder="title_placeholder"'), true)}
                                ${field('description', '<textarea id="offline-description" name="description" rows="6" maxlength="10000" minlength="20" required data-placeholder="description_placeholder"></textarea>', true)}
                                <p class="so-help" data-field="description_help"></p>
                            </section>
                            <section id="offline-location" class="so-stack so-form-section">
                                <h2 data-t="step_2"></h2>
                                <div class="so-grid">
                                    ${field('incident_date', input('incident_date', 'type="date" required'), true)}
                                    ${field('incident_time', input('incident_time', 'type="time"'))}
                                    ${field('division', '<select id="offline-division" name="division" required></select>', true)}
                                    ${field('district', '<select id="offline-district" name="district" required></select>', true)}
                                </div>
                                ${field('upazila_or_location', input('upazila_or_location', 'type="text" maxlength="255" data-placeholder="upazila_placeholder"'))}
                                <p class="so-help" data-t="map_note"></p>
                                ${field('institution_name', input('institution_name', 'type="text" maxlength="160" data-placeholder="institution_name_placeholder"'))}
                                <input name="institution_id" type="hidden">
                                <p class="so-help" data-t="institution_note"></p>
                            </section>
                            <section id="offline-privacy" class="so-stack so-form-section">
                                <h2 data-t="step_3"></h2>
                                ${field('identity_preference', '<select id="offline-identity_preference" name="identity_preference" required></select>', true)}
                                <p class="so-help" data-t="identity_note"></p>
                                <div class="so-evidence so-stack">
                                    <label class="so-field" for="offline-files">
                                        <span data-t="attachments"></span>
                                        <span class="so-help" data-t="attachment_help"></span>
                                        <input id="offline-files" type="file" multiple data-files accept="image/jpeg,image/png,image/webp,application/pdf,video/mp4,video/webm,video/quicktime">
                                    </label>
                                    <p data-file-list class="so-help"></p>
                                    <button class="so-text-button" type="button" data-clear-files data-t="clear_files"></button>
                                </div>
                                <div class="so-notice"><p data-t="draft_notice"></p></div>
                            </section>
                            <div class="so-actions">
                                <button class="so-button so-secondary" type="button" data-save data-t="save"></button>
                                <button class="so-button" type="button" data-submit data-t="submit"></button>
                            </div>
                        </form>
                    </div>
                    <section class="so-card so-saved-section">
                        <div class="so-section-heading"><h2 data-t="drafts"></h2><button class="so-text-button" type="button" data-new data-t="new_report"></button></div>
                        <div data-drafts class="so-drafts"><p class="so-muted" data-t="empty"></p></div>
                    </section>
                </div>
                <aside class="so-safety">
                    <span class="so-safety-icon" aria-hidden="true">✓</span>
                    <h2 data-t="privacy_heading"></h2>
                    <p data-t="privacy"></p>
                    <p data-t="local_notice"></p>
                    <p class="so-help" data-t="no_reference"></p>
                    <a href="/reports" class="so-safety-link" data-t="my_reports"></a>
                </aside>
            </section>
        </div>

        <div class="so-container so-status-wrap">
            <div data-status class="so-status" role="status" aria-live="polite"></div>
            <button class="so-button so-secondary" type="button" data-retry data-t="retry" hidden></button>
        </div>
    `;
    const populateDistricts = (selected = '') => {
        const division = root.querySelector('[name=division]').value;
        const labels = reference?.labels?.[root.lang === 'bn' ? 'bn' : 'en'] ?? {};
        const choices = reference?.divisions?.[division] ?? [];
        const district = root.querySelector('[name=district]');
        district.replaceChildren(new Option(labels.fields?.district_placeholder ?? '', ''));
        for (const value of choices) district.add(new Option(labels.district_names?.[value] ?? value, value));
        district.value = selected;
    };
    root.querySelector('[name=division]').addEventListener('change', () => populateDistricts());
    root.querySelector('[name=category]').addEventListener('change', () => refreshAmountField(root, reference, true));
    for (const node of root.querySelectorAll('[data-report-form] [name]')) {
        if (node.type !== 'hidden') node.setAttribute('aria-describedby', `offline-${node.name}-error${node.name === 'bribe_amount' ? ' offline-bribe-amount-help' : ''}`);
    }
    renderTranslations(root, { locale, reference });
    return { populateDistricts, refreshAmountField: () => refreshAmountField(root, reference), translate: (key) => t(locale, key) };
}

/** Update copy in place; never put citizen content into HTML. */
export function renderTranslations(root, { locale = 'en', reference } = {}) {
    locale = locale === 'bn' ? 'bn' : 'en';
    const labels = reference?.labels?.[locale] ?? {};
    root.lang = locale;
    document.documentElement.lang = locale;
    document.title = `${t(locale, 'page_title')} | Truth Uncovered`;
    for (const node of document.querySelectorAll('[data-t]')) node.textContent = t(locale, node.dataset.t);
    for (const node of document.querySelectorAll('[data-aria]')) node.setAttribute('aria-label', t(locale, node.dataset.aria));
    for (const node of root.querySelectorAll('[data-field]')) node.textContent = labels.fields?.[node.dataset.field] ?? node.dataset.field;
    for (const node of root.querySelectorAll('[data-placeholder]')) node.placeholder = labels.fields?.[node.dataset.placeholder] ?? '';
    for (const node of root.querySelectorAll('[data-lang]')) node.setAttribute('aria-pressed', String(node.dataset.lang === locale));
    const fileList = root.querySelector('[data-file-list]');
    if (!fileList.textContent || [t('en', 'no_files'), t('bn', 'no_files')].includes(fileList.textContent)) fileList.textContent = t(locale, 'no_files');
    const choices = {
        category: [['', labels.fields?.category_placeholder ?? ''], ...Object.entries(labels.categories ?? {})],
        division: [['', labels.fields?.division_placeholder ?? ''], ...Object.keys(reference?.divisions ?? {}).map((value) => [value, labels.division_names?.[value] ?? value])],
        identity_preference: Object.entries(labels.identity_modes ?? {}).map(([value, mode]) => [value, mode.title]),
    };
    for (const [name, values] of Object.entries(choices)) {
        const node = root.querySelector(`[name=${name}]`);
        const selected = node.value || (name === 'identity_preference' ? 'anonymous' : '');
        node.replaceChildren(...values.map(([value, label]) => new Option(label, value)));
        node.value = selected;
    }
    const district = root.querySelector('[name=district]');
    const selected = district.value;
    const division = root.querySelector('[name=division]').value;
    district.replaceChildren(new Option(labels.fields?.district_placeholder ?? '', ''),
        ...(reference?.divisions?.[division] ?? []).map((value) => new Option(labels.district_names?.[value] ?? value, value)));
    district.value = selected;
    refreshAmountField(root, reference);
}
