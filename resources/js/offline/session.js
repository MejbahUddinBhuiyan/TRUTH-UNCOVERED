export const ACCOUNT_HINT = 'truth-uncovered-offline-owner';
export const GUEST_HINT = 'truth-uncovered-offline-guest-vault';
export const LANGUAGE_HINT = 'truth-uncovered-language';

export function preference(key, value) {
    try {
        if (arguments.length === 1) return localStorage.getItem(key);
        if (value === null) localStorage.removeItem(key);
        else localStorage.setItem(key, value);
    } catch { /* Preferences never grant access or store private content. */ }
    return null;
}

export const accountOwner = (value) => typeof value === 'string' && /^[1-9]\d{0,63}$/.test(value);
export const guestOwner = (value) => typeof value === 'string' && /^guest:[0-9a-f-]{36}$/i.test(value);

/** Reachability and authentication are determined by Laravel, never navigator.onLine alone. */
export async function fetchContext({ fetcher = fetch, signal, timeout = 6000 } = {}) {
    if (globalThis.navigator?.onLine === false) return { known: false, reachable: false, owner: null, connection: 'offline' };
    const controller = new AbortController();
    const abort = () => controller.abort();
    signal?.addEventListener('abort', abort, { once: true });
    if (signal?.aborted) controller.abort();
    const timer = setTimeout(abort, timeout);
    try {
        const response = await fetcher('/reports/offline-api/context', {
            credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' }, signal: controller.signal,
        });
        if (!response.ok) return { known: false, reachable: false, owner: null, connection: 'unreachable' };
        const data = await response.json();
        if (!['citizen', 'admin', 'guest'].includes(data.role) || (data.owner !== null && !accountOwner(data.owner)) || typeof data.csrf_token !== 'string') {
            return { known: false, reachable: false, owner: null, connection: 'unreachable' };
        }
        return { ...data, known: true, reachable: true, connection: data.role === 'citizen' ? 'reachable' : 'authentication_required' };
    } catch {
        return { known: false, reachable: false, owner: null, connection: globalThis.navigator?.onLine === false ? 'offline' : 'unreachable' };
    } finally {
        clearTimeout(timer);
        signal?.removeEventListener('abort', abort);
    }
}

let installed = false;
let channel;
export function installSessionProtection() {
    if (installed) return;
    installed = true;
    if ('BroadcastChannel' in globalThis) {
        channel = new BroadcastChannel('truth-uncovered-offline-session');
        channel.addEventListener('message', (event) => {
            if (event.data?.type === 'logout') {
                preference(ACCOUNT_HINT, null);
                window.dispatchEvent(new Event('tu-offline-logout'));
            }
        });
    }
    document.addEventListener('submit', (event) => {
        if (!(event.target instanceof HTMLFormElement)) return;
        const url = new URL(event.target.action, location.href);
        if (url.origin === location.origin && url.pathname === '/logout') {
            preference(ACCOUNT_HINT, null);
            channel?.postMessage({ type: 'logout' });
            window.dispatchEvent(new Event('tu-offline-logout'));
        }
    }, true);
}
