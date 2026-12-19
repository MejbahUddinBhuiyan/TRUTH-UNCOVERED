import { messages } from './i18n.js';

const translations = {
    en: {
        heading: 'My Offline Drafts',

        intro:
            'Manage encrypted reports saved on this device.',

        total: 'Total drafts',
        local: 'Local only',
        attachments: 'Attachments',

        search: 'Search drafts',
        search_placeholder: 'Search title, description or location…',

        category: 'Incident category',
        all_categories: 'All categories',

        evidence: 'Evidence',
        all: 'All drafts',
        with_files: 'With evidence',
        without_files: 'Without evidence',

        sort: 'Sort by',
        newest: 'Recently updated',
        oldest: 'Oldest updated',

        new: 'Create new offline report',
        edit: 'Edit draft',
        delete: 'Delete',
        preview: 'Evidence',
        close: 'Close preview',

        local_status: 'Saved locally',
        encrypted: 'Encrypted',
        version: 'Version',
        updated: 'Updated',

        untitled: 'Untitled draft',
        unspecified: 'Not specified',
        active: 'Currently open',

        empty:
            'No offline drafts yet. Create your first offline report.',

        no_results:
            'No drafts match your search or filters.',

        results: 'Matching drafts',
        reset: 'Reset filters',
        apply: 'Apply filters',
        live_filters: 'Results update automatically as you search or change filters.',

        preview_heading: 'Local evidence',

        preview_notice:
            'Evidence is decrypted temporarily for viewing. Close the preview or lock the vault when finished.',

        preview_file: 'Preview file',

        unsupported:
            'Inline preview is unavailable for this file type.',

        no_attachments: 'No attachments in this draft.',

        privacy:
            'Local copies stay on this device. Check each draft’s status to see whether it is local, synchronized or submitted.',
    },

    bn: {
        heading: 'আমার অফলাইন খসড়া',

        intro:
            'এই ডিভাইসে সংরক্ষিত এনক্রিপ্ট করা রিপোর্ট পরিচালনা করুন।',

        total: 'মোট খসড়া',
        local: 'স্থানীয় খসড়া',
        attachments: 'সংযুক্তি',

        search: 'খসড়া খুঁজুন',
        search_placeholder: 'শিরোনাম, বিবরণ বা অবস্থান দিয়ে খুঁজুন…',

        category: 'ঘটনার ধরন',
        all_categories: 'সব ধরনের ঘটনা',

        evidence: 'প্রমাণ',
        all: 'সব খসড়া',
        with_files: 'প্রমাণসহ',
        without_files: 'প্রমাণ ছাড়া',

        sort: 'সাজানোর ধরন',
        newest: 'সর্বশেষ হালনাগাদ',
        oldest: 'পুরোনো হালনাগাদ',

        new: 'নতুন অফলাইন রিপোর্ট তৈরি করুন',
        edit: 'খসড়া সম্পাদনা করুন',
        delete: 'মুছুন',
        preview: 'প্রমাণ',
        close: 'প্রিভিউ বন্ধ করুন',

        local_status: 'স্থানীয়ভাবে সংরক্ষিত',
        encrypted: 'এনক্রিপ্ট করা',
        version: 'সংস্করণ',
        updated: 'হালনাগাদ',

        untitled: 'শিরোনামহীন খসড়া',
        unspecified: 'উল্লেখ করা হয়নি',
        active: 'বর্তমানে খোলা',

        empty:
            'এখনো কোনো অফলাইন খসড়া নেই। প্রথম অফলাইন রিপোর্ট তৈরি করুন।',

        no_results:
            'অনুসন্ধান বা ফিল্টারের সাথে কোনো খসড়া মেলেনি।',

        results: 'মিলে যাওয়া খসড়া',
        reset: 'ফিল্টার রিসেট করুন',
        apply: 'ফিল্টার প্রয়োগ করুন',
        live_filters: 'অনুসন্ধান বা ফিল্টার বদলালে ফলাফল স্বয়ংক্রিয়ভাবে হালনাগাদ হয়।',

        preview_heading: 'স্থানীয় প্রমাণ',

        preview_notice:
            'দেখার জন্য প্রমাণ সাময়িকভাবে ডিক্রিপ্ট করা হয়। কাজ শেষে প্রিভিউ বন্ধ করুন অথবা ভল্ট লক করুন।',

        preview_file: 'ফাইল দেখুন',

        unsupported:
            'এই ধরনের ফাইলের সরাসরি প্রিভিউ উপলব্ধ নয়।',

        no_attachments: 'এই খসড়ায় কোনো সংযুক্তি নেই।',

        privacy:
            'স্থানীয় কপি এই ডিভাইসে থাকে। প্রতিটি খসড়ার অবস্থা দেখে বুঝুন সেটি স্থানীয়, সমন্বিত নাকি জমা দেওয়া হয়েছে।',
    },
};

const IMAGE_TYPES = new Set([
    'image/jpeg',
    'image/png',
    'image/webp',
]);

const VIDEO_TYPES = new Set([
    'video/mp4',
    'video/webm',
    'video/quicktime',
]);

/*
|--------------------------------------------------------------------------
| Safe DOM helpers
|--------------------------------------------------------------------------
|
| Report titles, descriptions and filenames
| are never inserted using innerHTML.
|
*/

function element(tag, className, content) {
    const node = document.createElement(tag);

    if (className) {
        node.className = className;
    }

    if (content !== undefined) {
        node.textContent = String(content);
    }

    return node;
}

function button(label, action, handler, className = '') {
    const node = element(
        'button',
        className,
        label,
    );

    node.type = 'button';

    node.dataset.action = action;

    node.addEventListener('click', handler);

    return node;
}

function normalized(value) {
    return String(value ?? '')
        .normalize('NFKC')
        .toLocaleLowerCase()
        .trim();
}

function formatBytes(bytes) {
    if (bytes >= 1024 * 1024) {
        return `${(bytes / (1024 * 1024)).toFixed(1)} MiB`;
    }

    return `${(bytes / 1024).toFixed(1)} KiB`;
}

/*
|--------------------------------------------------------------------------
| Create offline dashboard
|--------------------------------------------------------------------------
*/

export function createDraftDashboard(host, callbacks) {
    let drafts = [];

    let state = {
        language: 'en',
        labels: {},
        unlocked: false,
        busy: false,
        activeId: null,
    };

    let previewDraft = null;
    let previewUrl = null;
    let previewLoader = null;
    let previewGeneration = 0;

    const t = (key) =>
        translations[state.language]?.[key] ??
        translations.en[key] ??
        key;

    host.classList.add('tu-draft-dashboard');

    /*
    | Only fixed application markup is used here.
    | User-generated information is rendered
    | separately through textContent.
    */

    host.innerHTML = `
        <div class="tu-dd-header">

            <div>
                <h2 data-dd-t="heading"></h2>

                <p
                    class="tu-muted"
                    data-dd-t="intro"
                ></p>
            </div>

            <button
                type="button"
                data-action="new"
                data-dd-t="new"
            ></button>

        </div>

        <div class="tu-dd-stats">

            <div class="tu-dd-stat">
                <span data-dd-t="total"></span>
                <strong data-stat="total">0</strong>
            </div>

            <div class="tu-dd-stat">
                <span data-dd-t="local"></span>
                <strong data-stat="local">0</strong>
            </div>

            <div class="tu-dd-stat">
                <span data-dd-t="attachments"></span>
                <strong data-stat="attachments">0</strong>
            </div>

        </div>

        <div class="tu-dd-filters">

            <label class="tu-dd-search">

                <span data-dd-t="search"></span>

                <input
                    type="search"
                    data-dd-search
                    autocomplete="off"
                >

            </label>

            <label>

                <span data-dd-t="category"></span>

                <select data-dd-category></select>

            </label>

            <label>

                <span data-dd-t="evidence"></span>

                <select data-dd-evidence></select>

            </label>

            <label>

                <span data-dd-t="sort"></span>

                <select data-dd-sort></select>

            </label>

            <label><span data-dd-sync-label></span><select data-dd-sync></select></label>

        </div>

        <p class="tu-muted" data-dd-t="live_filters"></p>
        <div class="tu-dd-results">

            <span
                data-dd-count
                role="status"
                aria-live="polite"
            ></span>

            <div class="tu-actions"><button type="button" data-action="apply" data-dd-t="apply"></button>
            <button
                type="button"
                class="tu-secondary"
                data-action="reset"
                data-dd-t="reset"
            ></button></div>

        </div>

        <div
            class="tu-dd-list"
            data-dd-list
        ></div>

        <section
            class="tu-dd-preview"
            data-dd-preview
            hidden
        ></section>

        <p
            class="tu-notice"
            data-dd-t="privacy"
        ></p>

    `;

    const find = (selector) =>
        host.querySelector(selector);

    const search = find('[data-dd-search]');

    const category = find('[data-dd-category]');

    const evidence = find('[data-dd-evidence]');

    const sort = find('[data-dd-sort]');
    const syncFilter = find('[data-dd-sync]');

    const list = find('[data-dd-list]');

    const preview = find('[data-dd-preview]');

    function categoryLabel(value) {
        return (
            state.labels.categories?.[value] ??
            value ??
            ''
        );
    }

    function locationLabel(value, kind) {
        return (
            state.labels[kind]?.[value] ??
            value ??
            ''
        );
    }

    function number(value) {
        return new Intl.NumberFormat(
            state.language === 'bn'
                ? 'bn-BD'
                : 'en-GB',
        ).format(value);
    }

    function date(value) {
        const parsed = new Date(value);

        if (Number.isNaN(parsed.getTime())) {
            return t('unspecified');
        }

        return new Intl.DateTimeFormat(
            state.language === 'bn'
                ? 'bn-BD'
                : 'en-GB',
            {
                dateStyle: 'medium',
                timeStyle: 'short',
                timeZone: 'Asia/Dhaka',
            },
        ).format(parsed);
    }

    /*
    |--------------------------------------------------------------------------
    | Filter controls
    |--------------------------------------------------------------------------
    */

    function setOptions(
        select,
        options,
        fallback,
    ) {
        const previous = select.value;

        select.replaceChildren();

        for (const [value, label] of options) {
            select.add(
                new Option(label, value),
            );
        }

        const valid = options.some(
            ([value]) => value === previous,
        );

        select.value = valid
            ? previous
            : fallback;
    }

    function renderFilters() {
        const categories = new Set([
            ...Object.keys(
                state.labels.categories ?? {},
            ),

            ...drafts
                .map(
                    (draft) =>
                        draft.payload.category,
                )
                .filter(Boolean),
        ]);

        setOptions(
            category,
            [
                ['', t('all_categories')],

                ...Array.from(categories).map(
                    (value) => [
                        value,
                        categoryLabel(value),
                    ],
                ),
            ],
            '',
        );

        setOptions(
            evidence,
            [
                ['all', t('all')],
                ['with', t('with_files')],
                ['without', t('without_files')],
            ],
            'all',
        );

        setOptions(
            sort,
            [
                ['newest', t('newest')],
                ['oldest', t('oldest')],
            ],
            'newest',
        );

        search.placeholder =
            t('search_placeholder');
        find('[data-dd-sync-label]').textContent = messages[state.language].sync_filter;
        setOptions(syncFilter, [
            ['', messages[state.language].all_sync_states],
            ...['local_only', 'pending', 'synchronizing', 'synchronized', 'retry_required', 'conflict', 'authentication_required', 'submission_pending', 'submitted']
                .map((value) => [value, messages[state.language][`state_${value}`]]),
        ], '');
    }

    function filteredDrafts() {
        const query = normalized(search.value);

        return drafts
            .filter((draft) => {
                const payload = draft.payload;

                if (syncFilter.value && (draft.sync?.state || 'local_only') !== syncFilter.value) return false;

                if (
                    category.value &&
                    payload.category !==
                        category.value
                ) {
                    return false;
                }

                const fileCount =
                    draft.files.length;

                if (
                    evidence.value === 'with' &&
                    fileCount === 0
                ) {
                    return false;
                }

                if (
                    evidence.value === 'without' &&
                    fileCount > 0
                ) {
                    return false;
                }

                const searchable = normalized(
                    [
                        payload.title,
                        payload.description,
                        payload.category,
                        categoryLabel(
                            payload.category,
                        ),
                        payload.division,
                        payload.district,
                        locationLabel(
                            payload.division,
                            'division_names',
                        ),
                        locationLabel(
                            payload.district,
                            'district_names',
                        ),
                        payload.upazila_or_location,
                        payload.institution_name,
                    ].join(' '),
                );

                return searchable.includes(query);
            })
            .sort((a, b) => {
                const result = String(
                    b.updatedAt,
                ).localeCompare(
                    String(a.updatedAt),
                );

                return sort.value === 'oldest'
                    ? -result
                    : result;
            });
    }

    /*
    |--------------------------------------------------------------------------
    | Dashboard statistics
    |--------------------------------------------------------------------------
    */

    function renderStats() {
        const total = drafts.length;

        const attachments = drafts.reduce(
            (sum, draft) =>
                sum + draft.files.length,
            0,
        );

        find('[data-stat="total"]').textContent =
            number(total);

        find('[data-stat="local"]').textContent =
            number(drafts.filter((draft) => !draft.sync?.state || draft.sync.state === 'local_only').length);

        find(
            '[data-stat="attachments"]',
        ).textContent = number(attachments);
    }

    /*
    |--------------------------------------------------------------------------
    | Draft cards
    |--------------------------------------------------------------------------
    */

    function draftCard(draft) {
        const payload = draft.payload;

        const card = element(
            'article',
            'tu-dd-card',
        );

        card.dataset.draftId = draft.id;

        const meta = element(
            'div',
            'tu-dd-card-meta',
        );

        meta.append(
            element(
                'span',
                'tu-dd-status',
                draft.sync?.state && draft.sync.state !== 'local_only' ? messages[state.language][`state_${draft.sync.state}`] || t('local_status') : t('local_status'),
            ),

            element(
                'span',
                'tu-dd-version',
                `${t('version')} ${number(draft.version)}`,
            ),
        );

        if (draft.id === state.activeId) {
            meta.append(
                element(
                    'span',
                    'tu-dd-active',
                    t('active'),
                ),
            );
        }

        const title = element(
            'h3',
            'tu-dd-title',
            payload.title || t('untitled'),
        );

        const location = [
            locationLabel(
                payload.district,
                'district_names',
            ),

            locationLabel(
                payload.division,
                'division_names',
            ),
        ]
            .filter(Boolean)
            .filter(
                (value, index, array) =>
                    array.indexOf(value) === index,
            )
            .join(', ');

        const summary = element(
            'p',
            'tu-dd-summary',
            [
                categoryLabel(payload.category) ||
                    t('unspecified'),

                location,
            ]
                .filter(Boolean)
                .join(' · '),
        );

        const details = element(
            'div',
            'tu-dd-details',
        );

        details.append(
            element(
                'span',
                '',
                `${t('attachments')}: ${
                    number(draft.files.length)
                }`,
            ),

            element(
                'span',
                'tu-dd-encrypted',
                t('encrypted'),
            ),
        );

        const updated = element(
            'p',
            'tu-dd-updated',
            `${t('updated')}: ${date(draft.updatedAt)}`,
        );

        const actions = element(
            'div',
            'tu-dd-actions',
        );

        const edit = button(
            t('edit'),
            'edit',
            () => callbacks.onOpen(draft.id),
        );

        const evidenceButton = button(
            t('preview'),
            'preview',
            () => callbacks.onPreview(draft.id),
            'tu-secondary',
        );

        evidenceButton.disabled =
            state.busy ||
            draft.files.length === 0;

        evidenceButton.dataset.noFiles =
            String(draft.files.length === 0);

        const remove = button(
            t('delete'),
            'delete',

            () => callbacks.onDelete(
                draft.id,
                draft.version,
            ),

            'tu-dd-danger',
        );

        actions.append(
            edit,
            evidenceButton,
            remove,
        );

        card.append(
            meta,
            title,
            summary,
            details,
            updated,
            actions,
        );

        return card;
    }

    function renderList() {
        list.replaceChildren();

        const matching = filteredDrafts();

        find('[data-dd-count]').textContent =
            `${t('results')}: ${number(matching.length)}`;

        if (matching.length === 0) {
            const message = drafts.length
                ? t('no_results')
                : t('empty');

            list.append(
                element(
                    'div',
                    'tu-dd-empty',
                    message,
                ),
            );
        } else {
            for (const draft of matching) {
                list.append(draftCard(draft));
            }
        }

        updateDisabledControls();
    }

    /*
    |--------------------------------------------------------------------------
    | Evidence preview
    |--------------------------------------------------------------------------
    |
    | Evidence is never uploaded to preview it.
    | Images and videos use temporary blob URLs.
    | PDFs are not embedded in the application.
    |
    */

    function releasePreviewUrl() {
        if (previewUrl) {
            URL.revokeObjectURL(previewUrl);
            previewUrl = null;
        }
    }

    function removePreviewMedia() {
        const media = preview.querySelector(
            '[data-dd-media]',
        );

        if (media) {
            media.querySelectorAll(
                'video',
            ).forEach((video) => {
                video.pause();

                video.removeAttribute('src');

                video.load();
            });

            media.replaceChildren();
        }

        releasePreviewUrl();
    }

    function closePreview() {
        previewGeneration++;
        removePreviewMedia();

        previewDraft = null;
        previewLoader = null;

        preview.replaceChildren();

        preview.hidden = true;
    }

    function showMedia(file, index) {
        if (!previewLoader) { renderMedia(file); return; }
        const generation = ++previewGeneration;
        removePreviewMedia();
        Promise.resolve(previewLoader(index)).then((decrypted) => {
            if (generation === previewGeneration && state.unlocked && previewDraft) renderMedia(decrypted);
        }).catch(() => {
            if (generation === previewGeneration && state.unlocked) {
                const container = preview.querySelector('[data-dd-media]');
                if (container) container.textContent = messages[state.language].malformed_media;
            }
        });
    }

    function renderMedia(file) {
        if (!state.unlocked || !previewDraft) {
            return;
        }

        removePreviewMedia();

        const container = preview.querySelector(
            '[data-dd-media]',
        );

        if (!container) {
            return;
        }

        if (
            !IMAGE_TYPES.has(file.type) &&
            !VIDEO_TYPES.has(file.type)
        ) {
            container.textContent =
                t('unsupported');

            return;
        }

        previewUrl = URL.createObjectURL(file);

        if (IMAGE_TYPES.has(file.type)) {
            const image = element(
                'img',
                'tu-dd-image',
            );

            image.alt = file.name;

            image.src = previewUrl;
            image.addEventListener('error', () => {
                if (!previewDraft || !state.unlocked) return;
                removePreviewMedia();
                container.textContent = messages[state.language].malformed_media;
            }, { once: true });

            container.append(image);

            return;
        }

        const video = element(
            'video',
            'tu-dd-video',
        );

        video.controls = true;

        video.playsInline = true;

        video.preload = 'metadata';

        video.src = previewUrl;
        video.addEventListener('error', () => {
            if (!previewDraft || !state.unlocked) return;
            removePreviewMedia();
            container.textContent = messages[state.language].malformed_media;
        }, { once: true });

        container.append(video);
    }

    function renderPreview() {
        removePreviewMedia();

        preview.replaceChildren();

        if (!previewDraft || !state.unlocked) {
            preview.hidden = true;
            return;
        }

        preview.hidden = false;

        const heading = element(
            'div',
            'tu-dd-preview-header',
        );

        heading.append(
            element(
                'h3',
                '',
                t('preview_heading'),
            ),

            button(
                t('close'),
                'close-preview',
                closePreview,
                'tu-secondary',
            ),
        );

        preview.append(
            heading,

            element(
                'p',
                'tu-dd-preview-title',
                previewDraft.payload.title ||
                    t('untitled'),
            ),

            element(
                'p',
                'tu-muted',
                t('preview_notice'),
            ),
        );

        const attachments = element(
            'div',
            'tu-dd-attachment-list',
        );

        if (previewDraft.files.length === 0) {
            attachments.append(
                element(
                    'p',
                    'tu-muted',
                    t('no_attachments'),
                ),
            );
        }

        for (const [index, file] of previewDraft.files.entries()) {
            const item = element(
                'div',
                'tu-dd-attachment',
            );

            const information = element(
                'div',
                'tu-dd-file-info',
            );

            information.append(
                element(
                    'strong',
                    '',
                    file.name,
                ),

                element(
                    'small',
                    '',
                    `${file.type} · ${formatBytes(file.size)}`,
                ),
            );

            item.append(information);

            const supported =
                IMAGE_TYPES.has(file.type) ||
                VIDEO_TYPES.has(file.type);

            if (supported) {
                item.append(
                    button(
                        t('preview_file'),
                        'preview-file',
                        () => showMedia(file, index),
                        'tu-secondary',
                    ),
                );
            } else {
                item.append(
                    element(
                        'small',
                        'tu-muted',
                        t('unsupported'),
                    ),
                );
            }

            attachments.append(item);
        }

        const media = element(
            'div',
            'tu-dd-media',
        );

        media.dataset.ddMedia = '';

        preview.append(
            attachments,
            media,
        );

        updateDisabledControls();
    }

    /*
    |--------------------------------------------------------------------------
    | State rendering
    |--------------------------------------------------------------------------
    */

    function updateDisabledControls() {
        host.querySelectorAll(
            'button, input, select',
        ).forEach((control) => {
            control.disabled =
                state.busy ||
                !state.unlocked ||
                control.dataset.noFiles === 'true';
        });
    }

    function render() {
        host.hidden = !state.unlocked;

        if (!state.unlocked) {
            list.replaceChildren();

            updateDisabledControls();

            return;
        }

        host.querySelectorAll(
            '[data-dd-t]',
        ).forEach((node) => {
            node.textContent =
                t(node.dataset.ddT);
        });

        renderFilters();

        renderStats();

        renderList();

        updateDisabledControls();
    }

    function resetFilters() {
        search.value = '';

        category.value = '';

        evidence.value = 'all';

        sort.value = 'newest';
        syncFilter.value = '';
    }

    function clear() {
        drafts = [];

        closePreview();

        resetFilters();

        list.replaceChildren();

        find('[data-dd-count]').textContent = '';

        for (const key of [
            'total',
            'local',
            'attachments',
        ]) {
            find(
                `[data-stat="${key}"]`,
            ).textContent = '0';
        }

        render();
    }

    /*
    |--------------------------------------------------------------------------
    | Dashboard events
    |--------------------------------------------------------------------------
    */

    search.addEventListener(
        'input',
        renderList,
    );
    find('[data-action="apply"]').addEventListener('click', renderList);

    for (const control of [
        category,
        evidence,
        sort,
        syncFilter,
    ]) {
        control.addEventListener(
            'change',
            renderList,
        );
    }

    find(
        '[data-action="reset"]',
    ).addEventListener('click', () => {
        resetFilters();
        renderList();
    });

    find(
        '[data-action="new"]',
    ).addEventListener('click', () => {
        closePreview();
        callbacks.onNew();
    });

    /*
    |--------------------------------------------------------------------------
    | Public dashboard interface
    |--------------------------------------------------------------------------
    */

    host.hidden = true;

    return Object.freeze({
        setState(nextState) {
            const previousLanguage =
                state.language;

            const wasUnlocked =
                state.unlocked;

            state = {
                ...state,
                ...nextState,
            };

            if (
                wasUnlocked &&
                !state.unlocked
            ) {
                clear();
                return;
            }

            render();

            if (
                previewDraft &&
                previousLanguage !== state.language
            ) {
                renderPreview();
            }
        },

        setDrafts(records) {
            drafts = Array.from(records);

            if (previewDraft) {
                const current = drafts.find(
                    (draft) =>
                        draft.id === previewDraft.id,
                );

                if (
                    !current ||
                    current.version !==
                        previewDraft.version
                ) {
                    closePreview();
                }
            }

            render();
        },

        showPreview(draft, loadFile = null) {
            if (!state.unlocked) {
                return;
            }

            closePreview();

            previewDraft = draft;
            previewLoader = loadFile;

            renderPreview();

            preview.scrollIntoView({
                block: 'nearest',
            });
        },

        closePreview,

        clear,
    });
}
