const LANGUAGE_KEY = 'truth-uncovered-language';

/**
 * Remember the language currently selected
 * by the Laravel application.
 *
 * Only the language preference is stored.
 * No authentication information is saved.
 */
function rememberLanguage() {
    // Public shells have a fixed HTML language, not a server-selected locale.
    // Reopening one must preserve the citizen's existing language preference.
    if (document.querySelector('[data-simple-offline], [data-offline-mode="standalone"]')) {
        try { document.documentElement.lang = localStorage.getItem(LANGUAGE_KEY) === 'bn' ? 'bn' : 'en'; }
        catch { /* Keep the public shell default if preferences are unavailable. */ }
        return;
    }
    const locale = document.documentElement.lang;

    const language = locale === 'bn' ? 'bn' : 'en';

    try {
        localStorage.setItem(LANGUAGE_KEY, language);
    } catch {
        // Continue normally if browser storage
        // is unavailable.
    }
}

/**
 * Register the Truth Uncovered service worker.
 */
async function registerServiceWorker() {
    try {
        const previouslyControlled = Boolean(navigator.serviceWorker.controller);
        const registration = await navigator.serviceWorker.register('/sw.js', {
            scope: '/',
            updateViaCache: 'none',
        });

        const announceUpdate = () => {
            if (!registration.waiting) return;
            // The workspace decides when the user has saved or safely discarded
            // edits. Installing an update never reloads a page automatically.
            const detail = { activate: () => registration.waiting?.postMessage({ type: 'ACTIVATE_UPDATE' }) };
            window.truthUncoveredUpdate = detail;
            window.dispatchEvent(new CustomEvent('truth-uncovered:update-available', { detail }));
        };
        announceUpdate();
        registration.addEventListener('updatefound', () => {
            const installing = registration.installing;
            installing?.addEventListener('statechange', () => {
                if (installing.state === 'installed' && navigator.serviceWorker.controller) announceUpdate();
            });
        });
        navigator.serviceWorker.addEventListener('controllerchange', () => {
            if (previouslyControlled) {
                window.truthUncoveredUpdate = { ...window.truthUncoveredUpdate, required: true };
                window.dispatchEvent(new CustomEvent('truth-uncovered:update-required'));
            }
        });
        let formChanged = false;
        document.addEventListener('input', (event) => { if (event.target.closest?.('form')) formChanged = true; });
        navigator.serviceWorker.addEventListener('message', (event) => {
            if (event.data?.type !== 'PREPARE_UPDATE') return;
            const detail = { ready: !formChanged };
            window.dispatchEvent(new CustomEvent('truth-uncovered:update-prepare', { detail }));
            event.source?.postMessage({ type: 'UPDATE_READY', token: event.data.token, ready: detail.ready === true });
        });

        console.info(
            'Truth Uncovered: Service worker registered.',
        );
    } catch (error) {
        console.warn(
            'Truth Uncovered: Service worker registration failed.',
            error,
        );
    }
}

/**
 * Initialize PWA functionality.
 */
function initializePwa() {
    rememberLanguage();

    // Do not register new service workers
    // during Vite development mode.

    if (import.meta.env?.PROD === false) {
        return;
    }

    // Service workers require a secure context.
    // Localhost and 127.0.0.1 are supported.

    if (!window.isSecureContext) {
        return;
    }

    if (!('serviceWorker' in navigator)) {
        return;
    }

    if (document.readyState === 'complete') {
        void registerServiceWorker();

        return;
    }

    window.addEventListener(
        'load',
        () => {
            void registerServiceWorker();
        },
        { once: true },
    );
}

initializePwa();
