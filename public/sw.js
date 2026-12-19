const CACHE_PREFIX = 'truth-uncovered-shell-';

const CACHE_NAME = `${CACHE_PREFIX}v13`;
const OFFLINE_PAGE = '/offline.html';

const OFFLINE_WORKSPACE = '/offline-report.html';

const STATIC_FILES = [
    OFFLINE_PAGE,

    OFFLINE_WORKSPACE,

    '/offline-legacy.html',

    '/simple-offline.css',

    '/offline-report.css',

    '/offline-dashboard.css',

    '/notifications.css',

    '/manifest.webmanifest',

    '/icons/icon-192.png',

    '/icons/icon-512.png',

    '/build/offline/storage.js',

    '/build/offline/workspace.js',

    '/build/offline/dashboard.js',

    '/build/offline/association.js',

    '/build/offline/i18n.js',

    '/build/offline/workspace-view.js',

    '/build/offline/dialogs.js',

    '/build/offline/session.js',

    '/build/offline/sync.js',

    '/build/offline/sync-panel.js',

    '/build/offline/pwa.js',

    '/build/offline/notifications.js',

    '/build/offline/reference.json',

    '/build/offline/simple.js',
    '/build/offline/simple-storage.js',
    '/build/offline/simple-sync.js',
    '/build/offline/simple-view.js',
    '/build/offline/simple-i18n.js',
    '/build/offline/online-bridge.js',
];

// Activation is explicitly requested by the page after its saved-edit check.
// Cache updates never inspect or delete IndexedDB vaults.
const updateChecks = new Map();
self.addEventListener('message', (event) => {
    if (!event.source?.url) return;
    try {
        if (new URL(event.source.url).origin !== self.location.origin) return;
    } catch { return; /* Ignore malformed messages from an unknown client. */ }
    if (event.data?.type === 'UPDATE_READY') {
        const check = updateChecks.get(event.data.token);
        if (check?.pending.has(event.source.id)) {
            check.pending.delete(event.source.id);
            check.allowed &&= event.data.ready === true;
            if (!check.pending.size) check.finish();
        }
        return;
    }
    if (event.data?.type !== 'ACTIVATE_UPDATE') return;
    event.waitUntil((async () => {
        const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
        const token = crypto.randomUUID();
        const allowed = await new Promise((resolve) => {
            const check = { pending: new Set(windows.map((client) => client.id)), allowed: true,
                finish: () => { clearTimeout(timer); updateChecks.delete(token); resolve(check.allowed && !check.pending.size); } };
            const timer = setTimeout(check.finish, 5000);
            updateChecks.set(token, check);
            for (const client of windows) client.postMessage({ type: 'PREPARE_UPDATE', token });
            if (!windows.length) check.finish();
        });
        if (allowed) await self.skipWaiting();
    })());
});

/*
|--------------------------------------------------------------------------
| Install service worker
|--------------------------------------------------------------------------
*/

self.addEventListener('install', (event) => {
    event.waitUntil(
        (async () => {
            const cache = await caches.open(
                CACHE_NAME,
            );

            const requests = STATIC_FILES.map(
                (url) => new Request(url, {
                    cache: 'reload',

                    credentials: 'omit',
                }),
            );

            await cache.addAll(requests);
        })(),
    );
});

/*
|--------------------------------------------------------------------------
| Remove outdated application caches
|--------------------------------------------------------------------------
*/

self.addEventListener('activate', (event) => {
    event.waitUntil(
        (async () => {
            const names = await caches.keys();

            await Promise.all(
                names
                    .filter(
                        (name) =>
                            name.startsWith(
                                CACHE_PREFIX,
                            ) &&
                            name !== CACHE_NAME,
                    )
                    .map(
                        (name) => caches.delete(name),
                    ),
            );

            await self.clients.claim();
        })(),
    );
});

/*
|--------------------------------------------------------------------------
| Handle browser requests
|--------------------------------------------------------------------------
*/

self.addEventListener('fetch', (event) => {
    const request = event.request;

    const url = new URL(request.url);

    /*
    | Never intercept write operations.
    */

    if (request.method !== 'GET') {
        return;
    }

    /*
    | Never intercept third-party requests.
    */

    if (url.origin !== self.location.origin) {
        return;
    }

    /*
    | Online navigation uses the Laravel server.
    | Authenticated HTML is never cached.
    */

    if (request.mode === 'navigate') {
        event.respondWith(
            (async () => {
                try {
                    const controller = new AbortController();
                    const timeout = setTimeout(() => controller.abort(), 8000);
                    try {
                        const response = await fetch(request, {
                            cache: 'no-store', signal: controller.signal,
                        });
                        if (response.status >= 500) throw new Error('Server unavailable');
                        return response;
                    } finally {
                        clearTimeout(timeout);
                    }

                } catch {
                    const cache = await caches.open(
                        CACHE_NAME,
                    );

                    const destination =
                        url.pathname === '/offline-legacy.html' ? '/offline-legacy.html'
                            : [OFFLINE_WORKSPACE, '/reports/create', '/login'].includes(url.pathname)
                                ? OFFLINE_WORKSPACE : OFFLINE_PAGE;

                    const fallback =
                        await cache.match(
                            destination,
                        );

                    return fallback ||
                        Response.error();
                }
            })(),
        );

        return;
    }

    /*
    | Cache only explicitly approved
    | public static application assets.
    */

    if (
        url.search === '' &&
        STATIC_FILES.includes(url.pathname)
    ) {
        event.respondWith(
            (async () => {
                const cache = await caches.open(
                    CACHE_NAME,
                );

                const stored = await cache.match(
                    url.pathname,
                );

                if (stored) {
                    return stored;
                }

                return fetch(request, { credentials: 'omit' });
            })(),
        );
    }
});
