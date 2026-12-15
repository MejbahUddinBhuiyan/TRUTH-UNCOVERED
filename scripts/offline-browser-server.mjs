import { spawn, spawnSync } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import path from 'node:path';

const root = process.cwd();
const testing = path.resolve(root, 'storage/framework/testing');
const runtime = path.resolve(process.env.TU_E2E_RUNTIME || '');
if (!runtime.startsWith(testing + path.sep) || !path.basename(runtime).startsWith('offline-browser-')) {
    throw new Error('Refusing a browser-test runtime outside the intended testing directory.');
}
if (existsSync(runtime)) throw new Error('Use a new browser-test runtime; existing files are never reset.');
for (const directory of ['', 'upload-temp', 'storage/framework/views', 'storage/framework/sessions', 'storage/framework/cache/data', 'storage/logs', 'storage/app/private/vault']) {
    mkdirSync(path.join(runtime, directory), { recursive: true });
}
const database = path.join(runtime, 'testing.sqlite');
writeFileSync(database, '', { flag: 'wx' });
const environment = {
    ...process.env,
    TU_E2E_RUNTIME: runtime,
    TU_E2E_PASSWORD: randomBytes(24).toString('base64url'),
    TU_E2E_CONTROL: randomBytes(24).toString('base64url'),
    APP_ENV: 'testing', APP_DEBUG: 'false', APP_URL: 'http://127.0.0.1:1377', ASSET_URL: 'http://127.0.0.1:1377',
    APP_KEY: `base64:${randomBytes(32).toString('base64')}`,
    EVIDENCE_MASTER_KEY: `base64:${randomBytes(32).toString('base64')}`,
    EVIDENCE_KEY_ID: 'e2e',
    DB_CONNECTION: 'sqlite', DB_DATABASE: database, DB_URL: '',
    SESSION_DRIVER: 'file', CACHE_STORE: 'file', QUEUE_CONNECTION: 'sync', BCRYPT_ROUNDS: '4',
    LOG_CHANNEL: 'errorlog', MAIL_MAILER: 'array',
    APP_CONFIG_CACHE: path.join(runtime, 'config.php'), APP_ROUTES_CACHE: path.join(runtime, 'routes.php'),
};
const prepared = spawnSync('php', ['tests/E2E/prepare.php'], { cwd: root, env: environment, windowsHide: true, encoding: 'utf8' });
if (prepared.status !== 0) {
    process.stderr.write(prepared.stderr || 'Isolated browser database preparation failed.');
    process.exit(prepared.status || 1);
}
const fixture = JSON.parse(readFileSync(path.join(runtime, 'fixture.json'), 'utf8'));
if (path.resolve(fixture.database) !== database) throw new Error('The isolated database guard did not match.');
const server = spawn('php', ['-d', `upload_tmp_dir=${path.join(runtime, 'upload-temp')}`,
    '-d', 'display_errors=0', '-d', 'display_startup_errors=0',
    '-S', '127.0.0.1:1377', '-t', 'public', 'tests/E2E/server.php'], {
    cwd: root, env: environment, windowsHide: true, stdio: ['ignore', 'pipe', 'pipe'],
});
server.stdout.pipe(process.stdout);
server.stderr.on('data', (chunk) => {
    // PHP's access log contains only isolated fixture URLs; no credentials are logged.
    if (process.env.TU_E2E_VERBOSE === '1') process.stderr.write(chunk);
});
server.once('exit', (code) => process.exit(code || 0));
for (const signal of ['SIGINT', 'SIGTERM']) process.on(signal, () => {
    server.kill();
    process.exit(0);
});
