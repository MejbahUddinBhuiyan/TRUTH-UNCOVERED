import { createServer } from 'vite';

// Isolated Vite configuration: do not overwrite Laravel's public/hot file.
const server = await createServer({
    configFile: false,
    root: process.cwd(),
    publicDir: false,
    appType: 'mpa',
    server: {
        host: '127.0.0.1', port: 5175, strictPort: true,
        // Runtime databases and real persistent browser fixture profiles are
        // opaque test state. Windows locks their session files while running.
        watch: { ignored: ['**/storage/**', '**/review/**'] },
    },
});
await server.listen();
for (const signal of ['SIGINT', 'SIGTERM']) process.on(signal, async () => {
    await server.close();
    process.exit(0);
});
