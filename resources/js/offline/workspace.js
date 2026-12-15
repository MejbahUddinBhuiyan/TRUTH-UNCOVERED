import { unlockVault, createGuestVault, listGuestVaults, vaultExists } from './storage.js';
import { fetchContext, guestOwner, GUEST_HINT, preference, installSessionProtection } from './session.js';
import { confirmDialog, closeDialogs } from './dialogs.js';
import { createSyncPanel } from './sync-panel.js';
import { createDraftDashboard } from './dashboard.js';
import { messages } from './i18n.js';
import { workspaceMarkup } from './workspace-view.js';
import { notify, clearNotifications } from './notifications.js';

const OWNER_KEY = 'truth-uncovered-offline-owner';
const LANGUAGE_KEY = 'truth-uncovered-language';

const FIELDS = [
    'category',
    'title',
    'description',
    'incident_date',
    'incident_time',
    'division',
    'district',
    'upazila_or_location',
    'institution_id',
    'institution_name',
    'identity_preference',
];


function readPreference(key) {
    try {
        return localStorage.getItem(key);
    } catch {
        return null;
    }
}

function clearOwner() {
    try {
        localStorage.removeItem(OWNER_KEY);
    } catch {
        // Browser storage may be disabled.
    }
}

function rememberOwner(owner) {
    try {
        localStorage.setItem(OWNER_KEY, owner);
    } catch {
        throw new Error('STORAGE_UNAVAILABLE');
    }
}

function rememberLanguage(language) {
    try {
        localStorage.setItem(
            LANGUAGE_KEY,
            language,
        );
    } catch {
        // Translation still works without storage.
    }
}

function validOwner(owner) {
    return (
        typeof owner === 'string' &&
        /^[1-9]\d{0,63}$/.test(owner)
    );
}

/*
|--------------------------------------------------------------------------
| Check authenticated account
|--------------------------------------------------------------------------
|
| A network failure returns an unknown context.
| Local-only vault operations may continue.
| No server operation is authorized by this result.
|
*/

async function sessionContext() {
    return fetchContext();
}

/*
|--------------------------------------------------------------------------
| Detect existing vault without creating one
|--------------------------------------------------------------------------
*/


/*
|--------------------------------------------------------------------------
| Shared offline workspace
|--------------------------------------------------------------------------
*/

async function initializeWorkspace(root) {
    const standalone =
        root.dataset.offlineMode === 'standalone';

    let language = standalone
        ? readPreference(LANGUAGE_KEY)
        : document.documentElement.lang;

    language = language === 'bn'
        ? 'bn'
        : 'en';

    // Account choices come from the server's numeric identity. A remembered
    // localStorage owner is a discovery hint, never authorization.
    let owner = standalone ? preference(GUEST_HINT) : root.dataset.offlineOwner;
    let needsSetup = !owner;
    let connection = navigator.onLine ? "unreachable" : "offline";
    let latestContext = null;
    let syncPanel = null;

    let vault = null;
    let reference = null;
    let dashboard = null;
    let files = [];

    let currentId = null;
    let currentVersion = 0;

    let busy = false;
    let dirty = false;
    let invalidated = false;
    let generation = 0;

    let statusKey = 'locked';
    let statusError = false;
    let statusDetail = '';

    const t = (key) =>
        messages[language][key] ??
        messages[language].generic;

    root.innerHTML = workspaceMarkup(standalone);

    const find = (selector) =>
        root.querySelector(selector);

    const form = standalone
        ? find('#tu-offline-report-form')
        : document.querySelector(
            '#report-wizard form',
        );

    const password = find('[data-passphrase]');
    const confirmation = find('[data-confirm]');
    const fileInput = find('[data-files]');
    const draftSelect = find('[data-drafts]');

    async function populateVaultChoices() {
        const selector = find('[data-vault-choice]');
        const guests = await listGuestVaults().catch(() => []);
        selector.replaceChildren(new Option(t('new_guest'), 'new_guest'));
        for (const [index, guest] of guests.entries()) selector.add(new Option(`${t('guest_vault')} ${index + 1}`, guest));
        const account = latestContext?.role === 'citizen' && validOwner(latestContext.owner) ? latestContext.owner : null;
        if (account) selector.add(new Option(`${t('account_vault')} ${account}`, account));
        if (owner && (owner === account || guests.includes(owner))) selector.value = owner;
        else { owner = null; selector.value = 'new_guest'; }
        needsSetup = !owner || !await vaultExists(owner);
        renderState();
    }

    find('[data-vault-choice]').addEventListener('change', async () => {
        lock();
        invalidated = false;
        owner = find('[data-vault-choice]').value === 'new_guest' ? null : find('[data-vault-choice]').value;
        if (guestOwner(owner)) preference(GUEST_HINT, owner);
        needsSetup = !owner || !await vaultExists(owner);
        setStatus(owner ? 'locked' : 'no_owner');
        renderState();
    });

    if (standalone) {
        const syncHost = document.createElement('section');
        find('[data-status]').before(syncHost);
        syncPanel = createSyncPanel(syncHost, {
            translate: (key, locale) => messages[locale]?.[key] ?? messages[locale]?.generic,
            isDirty: () => dirty || busy,
            onError: showError,
            onNotice: (key, detail = '', kind = 'success') => {
                clearNotifications(root);
                return notify([t(key), detail].filter(Boolean).join(' '), { kind, language, scope: root });
            },
            onContext: acceptContext,
            onChanged: async (selected = currentId) => refreshDrafts(selected || ''),
            async onLinked(destination) {
                generation++;
                closeDialogs();
                syncPanel.setVault(null);
                vault?.lock();
                resetLocalEditor();
                vault = destination;
                owner = destination.owner;
                invalidated = false;
                rememberOwner(owner);
                syncPanel.setVault(destination);
                await populateVaultChoices();
                await refreshDrafts();
                setStatus('association_done');
                renderState();
            },
        });
    }

    function field(name) {
        return form?.elements.namedItem(name);
    }

    function setStatus(
        key,
        isError = false,
        detail = '',
    ) {
        statusKey = key;
        statusError = isError;
        statusDetail = detail;

        renderStatus();
        if (isError || ['saved', 'unlocked', 'dashboard_deleted', 'association_done'].includes(key)) {
            clearNotifications(root);
            notify(find('[data-status]').textContent, { kind: isError ? 'error' : 'success', language, scope: root });
        }
    }

    function renderStatus() {
        const element = find('[data-status]');

        element.dataset.error = String(
            statusError,
        );

        element.textContent =
            t(statusKey) +
            (
                statusDetail
                    ? ` ${t('version')}: ${statusDetail}`
                    : ''
            );
    }

    function showError(reason) {
        if (reason?.status === 429) { setStatus('rate_limited', true); return; }
        const code =
            reason.code ||
            reason.message ||
            reason.name;

        if (Object.hasOwn(messages[language], code)) {
            setStatus(code, true);
            return;
        }

        if (
            Object.hasOwn(
                messages[language],
                reason.name,
            )
        ) {
            setStatus(reason.name, true);
            return;
        }

        setStatus('generic', true);
    }

    function renderConnection() {
        const element = find('[data-connection]');

        element.dataset.online = String(connection === 'reachable');
        element.textContent = t(connection === 'offline' ? 'network_offline' : connection === 'unreachable' ? 'server_unreachable' : connection === 'authentication_required' ? 'authentication_required' : 'server_reachable');
    }

    function renderFiles() {
        find('[data-file-list]').textContent =
            files.length
                ? files.map((file) =>
                    `${file.name} — ${
                        (file.size / 1024).toFixed(1)
                    } KB`,
                ).join('\n')
                : t('no_files');
    }

    function renderState() {
        find('[data-lock-box]').hidden =
            Boolean(vault);

        find('[data-editor]').hidden =
            !vault;

        find('[data-standalone-editor]').hidden =
            !standalone;

        find('[data-confirm-box]').hidden = !needsSetup;

        find('[data-online-notice]').hidden =
            standalone;

        root.querySelectorAll(
            'button, input, select, textarea',
        ).forEach((element) => {
            element.disabled = busy;
        });

        find('[data-unlock]').disabled =
            busy ||
            invalidated ||
            (!validOwner(owner) && !guestOwner(owner) && find("[data-vault-choice]")?.value !== "new_guest") ||
            !form ||
            (standalone && !reference);

        find('[data-unlock]').dataset.t = !owner ? 'create_guest' : needsSetup ? 'unlock' : 'unlock_existing';

        find('[data-unlock]').textContent =
            t(find('[data-unlock]').dataset.t);

        find('[data-save]').disabled =
            busy || !vault || invalidated;

        find('[data-clear-institution]').hidden =
            !standalone ||
            !field('institution_id')?.value;

        renderFiles();
        renderConnection();
        renderStatus();
        syncPanel?.setState({ language, selectedId: currentId });

        dashboard?.setState({
            language,
            unlocked: Boolean(vault),
            busy,
            activeId: currentId,
            labels: reference?.labels?.[language] ?? {},
        });
    }

    /*
    | Populate static reference fields using
    | the original Laravel configuration.
    */

    function fillOptions(
        select,
        values,
        selected,
        label,
        placeholder = true,
    ) {
        select.replaceChildren();

        if (placeholder) {
            select.add(
                new Option(t('choose'), ''),
            );
        }

        for (const value of values) {
            select.add(
                new Option(label(value), value),
            );
        }

        select.value = selected;

        if (
            select.selectedIndex === -1 &&
            select.options.length
        ) {
            select.selectedIndex = 0;
        }
    }

    function populateDistricts(selected = '') {
        const labels =
            reference.labels[language];

        const division = field('division').value;

        fillOptions(
            field('district'),

            reference.divisions[division] ?? [],

            selected,

            (value) =>
                labels.district_names[value] ?? value,
        );
    }

    function renderReference() {
        if (!standalone || !reference) {
            return;
        }

        const labels =
            reference.labels[language];

        root.querySelectorAll(
            '[data-field]',
        ).forEach((element) => {
            const key = element.dataset.field;

            element.textContent =
                labels.fields[key] ?? key;
        });

        const district = field('district').value;

        fillOptions(
            field('category'),

            Object.keys(labels.categories),

            field('category').value,

            (value) =>
                labels.categories[value],
        );

        fillOptions(
            field('division'),

            Object.keys(reference.divisions),

            field('division').value,

            (value) =>
                labels.division_names[value] ?? value,
        );

        populateDistricts(district);

        fillOptions(
            field('identity_preference'),

            Object.keys(labels.identity_modes),

            field('identity_preference').value ||
                'anonymous',

            (value) =>
                labels.identity_modes[value].title,

            false,
        );
    }

    function translate() {
        if (standalone) {
            document.documentElement.lang =
                language;

            rememberLanguage(language);
        }

        root.querySelectorAll(
            '[data-t]',
        ).forEach((element) => {
            element.textContent =
                t(element.dataset.t);
        });

        root.querySelectorAll(
            '[data-lang]',
        ).forEach((button) => {
            button.setAttribute(
                'aria-pressed',

                String(
                    button.dataset.lang === language,
                ),
            );
        });

        fileInput.setAttribute(
            'aria-label',
            t('attachments'),
        );

        renderReference();

        if (draftSelect.options[0]) {
            draftSelect.options[0].textContent =
                t('select_draft');
        }

        renderState();
    }

    /*
    | Detect account changes before accessing
    | or modifying a local vault.
    */

    function acceptContext(context) {
        if (!context) return;
        const previousOwner = latestContext?.owner;
        connection = context.connection;
        latestContext = context;
        if (context.known && validOwner(owner) && context.owner !== owner && vault) invalidateAccount();
        renderConnection();
        if (context.known && context.owner !== previousOwner && !vault) {
            if (context.role === 'citizen' && validOwner(context.owner)) {
                owner = context.owner;
                invalidated = false;
            } else if (validOwner(owner)) owner = null;
            void populateVaultChoices().catch(showError);
        }
    }

    async function verifyOwner() {
        if (invalidated || (!validOwner(owner) && !guestOwner(owner))) throw new Error('mismatch');
        if (guestOwner(owner)) return;
        const context = await sessionContext();
        acceptContext(context);
        if (context.known && context.owner !== owner) {
            if (readPreference(OWNER_KEY) === owner) clearOwner();
            invalidateAccount();
            throw new Error('mismatch');
        }
    }

    async function refreshDrafts(selected = '') {
        if (!standalone || !vault) {
            return;
        }

        const active = vault;

        const drafts = await active.list();

        if (active !== vault) {
            return;
        }

        draftSelect.replaceChildren(
            new Option(t('select_draft'), ''),
        );

        for (const draft of drafts) {
            const title =
                draft.payload.title ||
                t('untitled');

            draftSelect.add(
                new Option(
                    `${title} · v${draft.version}`,
                    draft.id,
                ),
            );
        }

        draftSelect.value = selected;

        dashboard?.setDrafts(drafts);
        syncPanel?.setDrafts(drafts);
    }

    async function confirmDiscard() {
        return !dirty || confirmDialog({ title: t('discard'), message: t('unsaved'), confirm: t('discard'), cancel: t('cancel') });
    }

    function resetLocalEditor() {
        files = [];

        fileInput.value = '';

        currentId = null;

        currentVersion = 0;

        dirty = false;

        if (standalone) {
            form.reset();

            for (const name of FIELDS) {
                if (field(name)) {
                    field(name).value = '';
                }
            }

            field('identity_preference').value =
                'anonymous';

            if (reference) {
                renderReference();
            }

            draftSelect.value = '';
        }
    }

    function lock() {
        generation++;
        clearNotifications(root);

        closeDialogs();
        syncPanel?.setVault(null);
        vault?.lock();

        vault = null;

        busy = false;

        password.value = '';

        confirmation.value = '';

        resetLocalEditor();

        draftSelect.replaceChildren();

        dashboard?.clear();

        setStatus('locked');

        renderState();
    }

    function invalidateAccount() {
        invalidated = true;

        lock();

        setStatus('mismatch', true);

        renderState();
    }

    /*
    | Run one operation at a time.
    | A generation change prevents stale UI
    | updates after locking or account switching.
    */

    async function operation(action) {
        if (busy || invalidated) {
            return;
        }

        busy = true;

        const token = generation;

        setStatus('busy');
        clearNotifications(root);
        const dismissProgress = notify(t('busy'), { kind: 'progress', language, scope: root });

        renderState();

        try {
            await action(token);
        } catch (reason) {
            if (token === generation) {
                showError(reason);
            }
        } finally {
            dismissProgress();
            if (token === generation) {
                busy = false;

                renderState();
            }
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Unlock or initialize vault
    |--------------------------------------------------------------------------
    */

    find('[data-unlock]').addEventListener(
        'click',

        () => operation(async (token) => {
            const passphrase = password.value;

            const repeated = confirmation.value;

            password.value = '';

            confirmation.value = '';

            if (owner) await verifyOwner();
            if (token !== generation) return;
            let unlocked;
            if (!owner) {
                unlocked = await createGuestVault(passphrase, repeated);
                owner = unlocked.owner;
                preference(GUEST_HINT, owner);
            } else {
                const exists = await vaultExists(owner);
                if (!exists && (guestOwner(owner) || !latestContext?.known || latestContext.owner !== owner)) throw new Error('no_vault');
                if (!exists && passphrase !== repeated) throw new Error('confirm_error');
                unlocked = await unlockVault(owner, passphrase, { create: !exists });
            }
            needsSetup = false;

            if (token !== generation) {
                unlocked.lock();

                return;
            }

            try {
                if (validOwner(owner)) rememberOwner(owner);

                vault = unlocked;
                syncPanel?.setVault(unlocked);
                await populateVaultChoices();

                /*
                | Reuse the report wizard's UUID.
                | Future server synchronization can
                | use the same idempotency identity.
                */

                if (!standalone) {
                    const wizardId =
                        field('client_draft_uuid')?.value;

                    if (wizardId) {
                        const saved = await vault.get(
                            wizardId,
                        );

                        currentId = wizardId;

                        if (saved) {
                            currentVersion =
                                saved.version;

                            files = saved.files;
                        }
                    }
                }

                await refreshDrafts();

                if (token !== generation) {
                    return;
                }

                setStatus('unlocked');

            } catch (reason) {
                unlocked.lock();

                vault = null;

                throw reason;
            }
        }),
    );

    /*
    |--------------------------------------------------------------------------
    | Attachment selection
    |--------------------------------------------------------------------------
    */

    fileInput.addEventListener('change', () => {
        files = Array.from(
            fileInput.files ?? [],
        );

        dirty = true;

        renderFiles();
    });

    find('[data-clear-files]').addEventListener(
        'click',

        () => {
            files = [];

            fileInput.value = '';

            dirty = true;

            renderFiles();
        },
    );

    /*
    |--------------------------------------------------------------------------
    | Save current form to encrypted IndexedDB
    |--------------------------------------------------------------------------
    */

    find('[data-save]').addEventListener(
        'click',

        () => operation(async (token) => {
            if (!vault) {
                throw new Error('VAULT_LOCKED');
            }

            const values = { get: (name) => field(name)?.value };

            const payload = {};

            for (const name of FIELDS) {
                const value = values.get(name);

                if (typeof value === 'string') {
                    payload[name] = value;
                }
            }

            const meaningful = FIELDS
                .filter((name) =>
                    name !== 'identity_preference',
                )
                .some((name) =>
                    Boolean(payload[name]?.trim()),
                );

            if (!meaningful && !files.length) {
                throw new Error('empty');
            }

            await verifyOwner();

            if (token !== generation) {
                return;
            }

            const active = vault;

            const saved = await active.save({
                id: currentId ?? undefined,

                expectedVersion: currentVersion,

                payload,

                files,
            });

            if (
                token !== generation ||
                active !== vault
            ) {
                return;
            }

            currentId = saved.id;

            currentVersion = saved.version;

            dirty = false;

            fileInput.value = '';

            try {
                await refreshDrafts(saved.id);
            } catch {
                if (token === generation) {
                    setStatus(
                        'list_error',
                        true,
                        String(saved.version),
                    );
                }

                return;
            }

            if (token === generation) {
                setStatus(
                    'saved',
                    false,
                    String(saved.version),
                );
            }
        }),
    );

    /*
    |--------------------------------------------------------------------------
    | Open an existing local draft
    |--------------------------------------------------------------------------
    */

    find('[data-open]').addEventListener(
        'click',

        async () => {
            if (
                !standalone ||
                !await confirmDiscard()
            ) {
                return;
            }

            const selected = draftSelect.value;

            if (!selected) {
                setStatus('no_draft', true);

                return;
            }

            void operation(async (token) => {
                await verifyOwner();

                if (
                    token !== generation ||
                    !vault
                ) {
                    return;
                }

                const draft = await vault.get(
                    selected,
                );

                if (token !== generation) {
                    return;
                }

                if (!draft) {
                    throw new Error('no_draft');
                }

                resetLocalEditor();

                for (const name of FIELDS) {
                    if (
                        name === 'district' ||
                        !field(name)
                    ) {
                        continue;
                    }

                    field(name).value =
                        draft.payload[name] ?? '';
                }

                populateDistricts(
                    draft.payload.district ?? '',
                );

                field('identity_preference').value =
                    draft.payload.identity_preference ||
                    'anonymous';

                files = draft.files;

                currentId = draft.id;

                currentVersion = draft.version;

                draftSelect.value = draft.id;

                if (dashboard) {
                    form.scrollIntoView({
                        block: 'start',
                    });
                }

                dirty = false;

                setStatus(
                    'loaded',
                    false,
                    String(draft.version),
                );
            });
        },
    );

    find('[data-new]').addEventListener(
        'click',

        async () => {
            if (
                !standalone ||
                !await confirmDiscard()
            ) {
                return;
            }

            resetLocalEditor();

            setStatus('new_ready');

            if (dashboard) {
                form.scrollIntoView({
                    block: 'start',
                });
            }

            renderState();
        },
    );

    find('[data-lock]').addEventListener(
        'click',

        async () => {
            if (await confirmDiscard()) {
                lock();
            }
        },
    );

    /*
    |--------------------------------------------------------------------------
    | Existing report form protection
    |--------------------------------------------------------------------------
    */

    form?.addEventListener('input', () => {
        dirty = true;
    });

    form?.addEventListener('submit', (event) => {
        if (standalone || !navigator.onLine) {
            event.preventDefault();

            if (!standalone) {
                setStatus(
                    'offline_submit',
                    true,
                );
            }

            return;
        }

        // Preserve the existing online submission.
        dirty = false;
    });

    if (standalone) {
        field('division').addEventListener(
            'change',

            () => populateDistricts(),
        );

        field('institution_name').addEventListener(
            'input',

            () => {
                field('institution_id').value = '';

                renderState();
            },
        );

        find(
            '[data-clear-institution]',
        ).addEventListener('click', () => {
            field('institution_id').value = '';

            dirty = true;

            renderState();
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Offline language switch
    |--------------------------------------------------------------------------
    */

    root.querySelectorAll(
        '[data-lang]',
    ).forEach((button) => {
        button.addEventListener('click', () => {
            language =
                button.dataset.lang === 'bn'
                    ? 'bn'
                    : 'en';

            translate();

            if (vault && standalone) {
                void refreshDrafts(
                    currentId ?? '',
                ).catch(() => {
                    setStatus('generic', true);
                });
            }
        });
    });

    /*
    |--------------------------------------------------------------------------
    | Connection, logout and tab lifecycle
    |--------------------------------------------------------------------------
    */

    window.addEventListener(
        'tu-offline-context-changed',
        (event) => {
            if (event.detail === owner && validOwner(owner)) {
                invalidateAccount();
            }
        },
    );

    window.addEventListener('offline', () => {
        connection = 'offline';
        renderConnection();
    });

    window.addEventListener('online', () => {
        void sessionContext().then(acceptContext).catch(showError);
    });

    window.addEventListener('storage', (event) => {
        if (
            event.key === OWNER_KEY ||
            event.key === null
        ) {
            if (vault && (guestOwner(owner) || readPreference(OWNER_KEY) !== owner)) invalidateAccount();
        }
    });

    window.addEventListener(
        'tu-offline-logout',

        invalidateAccount,
    );

    window.addEventListener(
        'pagehide',

        lock,
    );

    window.addEventListener('truth-uncovered:update-required', () => {
        lock();
        setStatus('UPDATE_REQUIRED', true);
    });
    window.addEventListener('truth-uncovered:update-available', async (event) => {
        if (busy || syncPanel?.busy || !await confirmDiscard()) return;
        if (!await confirmDialog({ title: t('UPDATE_REQUIRED'), message: t('update_notice'), confirm: t('update_now'), cancel: t('cancel') })) return;
        lock();
        event.detail?.activate?.();
    });

    const recheck = () => {
        if (document.visibilityState === 'hidden' || navigator.onLine === false) return;
        void sessionContext().then((context) => {
            const changed = latestContext?.known && context.known && latestContext.owner !== context.owner;
            acceptContext(context);
            if (changed && vault) { lock(); setStatus('mismatch', true); }
        }).catch(showError);
    };
    window.addEventListener('focus', recheck);
    document.addEventListener('visibilitychange', recheck);
    const contextTimer = setInterval(recheck, 15_000);
    window.addEventListener('pagehide', () => clearInterval(contextTimer), { once: true });

    window.addEventListener(
        'beforeunload',

        (event) => {
            if (
                standalone &&
                dirty
            ) {
                event.preventDefault();

                event.returnValue = '';
            }
        },
    );

    /*
    |--------------------------------------------------------------------------
    | Initial reference loading
    |--------------------------------------------------------------------------
    */

    if (standalone) {
        const oldLabel = draftSelect.closest('label');

        const dashboardHost =
            document.createElement('section');

        oldLabel.before(dashboardHost);

        /*
        | Retain the tested editor controls internally.
        | The dashboard replaces their visible interface.
        */

        oldLabel.hidden = true;

        find('[data-open]').parentElement.hidden = true;

        dashboard = createDraftDashboard(
            dashboardHost,
            {
                onOpen(id) {
                    if (
                        busy ||
                        invalidated ||
                        !vault
                    ) {
                        return;
                    }

                    dashboard.closePreview();

                    draftSelect.value = id;

                    find('[data-open]').click();
                },

                onNew() {
                    if (
                        busy ||
                        invalidated ||
                        !vault
                    ) {
                        return;
                    }

                    dashboard.closePreview();

                    find('[data-new]').click();
                },

                onPreview(id) {
                    void operation(async (token) => {
                        await verifyOwner();

                        if (
                            token !== generation ||
                            !vault
                        ) {
                            return;
                        }

                        const active = vault;

                        const draft = await active.getMetadata(id);

                        if (
                            token !== generation ||
                            active !== vault
                        ) {
                            return;
                        }

                        if (!draft) {
                            throw new Error('no_draft');
                        }

                        dashboard.showPreview(draft, (index) => active.getFile(id, index));

                        setStatus(
                            'dashboard_preview_ready',
                        );
                    });
                },

                async onDelete(id, version) {
                    if (
                        busy ||
                        invalidated ||
                        !vault
                    ) {
                        return;
                    }

                    if (!await confirmDialog({ title: t('delete_title'), message: t('delete_notice'), confirm: t('delete_confirm'), cancel: t('cancel'), dangerous: true })) return;

                    if (
                        id === currentId &&
                        !await confirmDiscard()
                    ) {
                        return;
                    }

                    void operation(async (token) => {
                        await verifyOwner();

                        if (
                            token !== generation ||
                            !vault
                        ) {
                            return;
                        }

                        const active = vault;

                        /*
                        | The existing storage engine
                        | checks the expected version.
                        */

                        await active.remove(
                            id,
                            version,
                        );

                        if (
                            token !== generation ||
                            active !== vault
                        ) {
                            return;
                        }

                        dashboard.closePreview();

                        if (id === currentId) {
                            resetLocalEditor();
                        }

                        try {
                            await refreshDrafts(
                                currentId ?? '',
                            );
                        } catch {
                            if (
                                token === generation
                            ) {
                                dashboard.setDrafts([]);

                                draftSelect
                                    .replaceChildren();

                                setStatus(
                                    'dashboard_delete_refresh',
                                    true,
                                );
                            }

                            return;
                        }

                        if (token === generation) {
                            setStatus(
                                'dashboard_deleted',
                            );
                        }
                    });
                },
            },
        );
    }

    if (standalone) {
        try {
            const response = await fetch(
                '/build/offline/reference.json',
            );

            if (!response.ok) {
                throw new Error(
                    'missing_reference',
                );
            }

            reference = await response.json();

            renderReference();

        } catch {
            setStatus(
                'missing_reference',
                true,
            );

            translate();

            return;
        }
    }

    const initialContext = await sessionContext();
    acceptContext(initialContext);
    await populateVaultChoices();
    if (!owner) setStatus('no_owner');

    translate();
}

/*
|--------------------------------------------------------------------------
| Logout protection on existing Laravel pages
|--------------------------------------------------------------------------
*/

document.addEventListener(
    'submit',

    (event) => {
        const form = event.target;

        if (!(form instanceof HTMLFormElement)) {
            return;
        }

        const url = new URL(
            form.action,
            window.location.origin,
        );

        if (
            url.origin === window.location.origin &&
            url.pathname === '/logout'
        ) {
            clearOwner();

            window.dispatchEvent(
                new Event('tu-offline-logout'),
            );
        }
    },

    true,
);

/*
|--------------------------------------------------------------------------
| Reconcile remembered account with server session
|--------------------------------------------------------------------------
*/

async function reconcileSession() {
    const remembered = readPreference(OWNER_KEY);

    if (!validOwner(remembered)) {
        return;
    }

    try {
        const context = await sessionContext();

        if (
            context.known &&
            context.owner !== remembered &&
            readPreference(OWNER_KEY) === remembered
        ) {
            clearOwner();

            window.dispatchEvent(
                new CustomEvent('tu-offline-context-changed', { detail: remembered }),
            );
        }
    } catch {
        // Do not erase encrypted drafts because
        // a session check temporarily failed.
    }
}

/*
|--------------------------------------------------------------------------
| Initialization
|--------------------------------------------------------------------------
*/

function start() {
    installSessionProtection();
    const root = document.querySelector(
        '[data-offline-workspace]',
    );

    if (root) {
        void initializeWorkspace(root).catch(
            (reason) => {
                console.error(
                    'Offline workspace initialization failed:',
                    reason.name,
                );

                root.textContent =
                    document.documentElement.lang === 'bn'
                        ? 'অফলাইন রিপোর্টিং চালু করা যায়নি।'
                        : 'Offline reporting could not be initialized.';
            },
        );
    }

    void reconcileSession();
}

if (document.readyState === 'loading') {
    document.addEventListener(
        'DOMContentLoaded',

        start,

        { once: true },
    );
} else {
    start();
}
