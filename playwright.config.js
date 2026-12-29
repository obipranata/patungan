import { defineConfig } from '@playwright/test';

const origin = 'http://127.0.0.1:8731';

export default defineConfig({
    testDir: './tests/Browser',
    workers: 1,
    timeout: 45000,
    use: {
        baseURL: origin,
        isMobile: true,
        hasTouch: true,
        locale: 'id-ID',
        video: 'on',
    },
    webServer: {
        command: 'node tests/Browser/serve.mjs',
        url: origin,
        reuseExistingServer: false,
        gracefulShutdown: { signal: 'SIGTERM', timeout: 3000 },
    },
});
