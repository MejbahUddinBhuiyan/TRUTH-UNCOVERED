import { createServer } from 'vite';

// Isolated Vite configuration: do not overwrite Laravel's public/hot file.
const server = await createServer({
    configFile: false,
    root: process.cwd(),
    publicDir: false,
    appType: 'mpa',
    server: {
        host: '127.0.0.1', port: 5175, strictPort: true,
        // Regression runs use a fixed source snapshot and need no HMR. Avoid
        // watching opaque browser/database state or keeping Windows handles open
        // during harness shutdown.
        watch: null,
    },
});
await server.listen();
for (const signal of ['SIGINT', 'SIGTERM']) process.on(signal, async () => {
    await server.close();
    process.exit(0);
});
