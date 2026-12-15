import { realpathSync, existsSync, rmSync, mkdirSync } from 'node:fs';
import path from 'node:path';

export function resetIsolatedCache() {
    if (!process.env.TU_E2E_RUNTIME) {
        throw new Error('Missing isolated test runtime.');
    }

    const testing = realpathSync(
        path.resolve('storage/framework/testing')
    );

    const runtime = realpathSync(process.env.TU_E2E_RUNTIME);

    if (
        !runtime.startsWith(testing + path.sep) ||
        !path.basename(runtime).startsWith('offline-browser-') ||
        !existsSync(path.join(runtime, 'testing.sqlite'))
    ) {
        throw new Error('Unsafe test runtime.');
    }

    const cache = path.join(
        runtime, 'storage/framework/cache/data'
    );

    if (realpathSync(cache) !== cache) {
        throw new Error('Unsafe test cache path.');
    }

    rmSync(cache, {
        recursive: true,
        force: false,
        maxRetries: 3,
        retryDelay: 100
    });

    mkdirSync(cache, { recursive: true });
}