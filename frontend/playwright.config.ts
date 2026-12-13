import { defineConfig } from '@playwright/test';
import { apiEnv, apiUrl, webUrl } from './e2e/env';

// Browser tests: the real API on a disposable database, and the real app.
export default defineConfig({
    testDir: './e2e',
    // Every file resets the one database.
    workers: 1,
    forbidOnly: Boolean(process.env.CI),
    reporter: process.env.CI ? [['list'], ['html', { open: 'never' }]] : 'list',
    use: {
        baseURL: webUrl,
        // Windows already has Edge; elsewhere use Playwright's Chromium.
        channel:
            process.env.PLAYWRIGHT_CHANNEL ??
            (process.platform === 'win32' ? 'msedge' : undefined),
        // Tests check what the screen says, not how it arrives; motion is off.
        reducedMotion: 'reduce',
        actionTimeout: 10_000,
        timezoneId: 'Asia/Jakarta',
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
    },
    // Own ports, so a running dev server is neither disturbed nor tested.
    webServer: [
        {
            command: `${process.env.PHP_BINARY ?? 'php'} -S ${new URL(apiUrl).host} ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php`,
            cwd: '../public',
            url: `${apiUrl}/up`,
            env: apiEnv,
            reuseExistingServer: false,
            stderr: 'ignore',
        },
        {
            // --bypass-lock: allowed beside the dev server on its own port.
            command: `npx vite --port ${new URL(webUrl).port} --strictPort --bypass-lock`,
            url: webUrl,
            env: { ...definedEnv(), VITE_API_PROXY: apiUrl },
            reuseExistingServer: false,
        },
    ],
});

function definedEnv() {
    return process.env as Record<string, string>;
}
