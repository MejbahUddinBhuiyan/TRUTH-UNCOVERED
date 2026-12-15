const active = new Map();
let region;

function container() {
    if (!region?.isConnected) {
        region = document.createElement('div');
        region.className = 'tu-toast-region';
        region.setAttribute('aria-label', 'Notifications');
        document.body.append(region);
    }
    return region;
}

export function clearNotifications(scope, { prefix = false } = {}) {
    for (const [node, entry] of active) {
        if (scope === undefined || entry.scope === scope || prefix && entry.scope.startsWith(`${scope}:`)) entry.dismiss();
    }
}

/** In-memory, text-only notifications. Persistent page messages remain unchanged. */
export function notify(message, { kind = 'success', language = document.documentElement.lang, scope = 'page', key } = {}) {
    if (typeof message !== 'string' || !message.trim()) return () => {};
    if (!['success', 'error', 'progress', 'info'].includes(kind)) kind = 'info';
    // A foreground connectivity poll can repeat an unchanged state. Reuse its
    // existing notice; a changed state replaces only the same operation's key.
    if (key !== undefined) {
        for (const entry of active.values()) {
            if (entry.scope !== scope || entry.key !== key) continue;
            if (entry.message === message && entry.kind === kind && entry.language === language) return entry.dismiss;
            entry.dismiss();
        }
    }
    const bn = language === 'bn';
    const titles = bn
        ? { success: 'সফল', error: 'সমস্যা হয়েছে', progress: 'প্রক্রিয়া চলছে', info: 'তথ্য' }
        : { success: 'Success', error: 'Something went wrong', progress: 'Processing', info: 'Information' };
    const node = document.createElement('section');
    node.className = `tu-toast tu-toast--${kind}`;
    node.lang = bn ? 'bn' : 'en';
    const content = document.createElement('div');
    content.className = 'tu-toast-content';
    content.setAttribute('role', kind === 'error' ? 'alert' : 'status');
    content.setAttribute('aria-atomic', 'true');
    const title = document.createElement('strong');
    title.textContent = titles[kind];
    const text = document.createElement('p');
    text.textContent = message;
    content.append(title, text);
    const close = document.createElement('button');
    close.type = 'button';
    close.className = 'tu-toast-close';
    close.setAttribute('aria-label', bn ? 'বার্তা বন্ধ করুন' : 'Dismiss notification');
    close.textContent = '×';
    node.append(content, close);
    let timer;
    const dismiss = () => { clearTimeout(timer); node.remove(); active.delete(node); };
    close.addEventListener('click', dismiss);
    // Errors remain until dismissed or the next operation.
    active.set(node, { scope, dismiss, kind, key, message, language });
    container().append(node);
    if (kind === 'success' || kind === 'info') timer = setTimeout(dismiss, 6500);
    return dismiss;
}

function showFlash() {
    for (const node of document.querySelectorAll('[data-tu-flash]')) {
        notify(node.textContent, { kind: node.dataset.tuFlash });
        node.remove();
    }
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', showFlash, { once: true });
else showFlash();
window.addEventListener('pagehide', () => clearNotifications());
window.addEventListener('tu-offline-logout', () => {
    for (const scope of ['simple-offline', 'simple-offline-auth', 'simple-offline-sync']) clearNotifications(scope, { prefix: true });
});
