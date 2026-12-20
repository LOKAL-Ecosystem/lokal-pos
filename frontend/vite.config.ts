import { fileURLToPath, URL } from 'node:url';
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import { defineConfig, loadEnv, type ProxyOptions } from 'vite';

export default defineConfig(({ mode }) => {
    const env = loadEnv(mode, process.cwd());
    const apiTarget = env.VITE_API_PROXY || 'http://127.0.0.1:8000';
    // Cookies are shared by every localhost port, so other projects' cookies would
    // ride along and can push the header past the web server's limit (400).
    // Forward only the two the API uses.
    const apiCookies = new Set([
        'XSRF-TOKEN',
        env.VITE_SESSION_COOKIE || 'lokal-pos-session',
    ]);
    const ownCookies: ProxyOptions['configure'] = (proxy) => {
        proxy.on('proxyReq', (proxyReq, req) => {
            const sent = req.headers.cookie;

            if (!sent) {
                return;
            }

            const kept = sent
                .split(';')
                .map((part) => part.trim())
                .filter((part) => apiCookies.has(part.split('=')[0] ?? ''));

            if (kept.length > 0) {
                proxyReq.setHeader('cookie', kept.join('; '));
            } else {
                proxyReq.removeHeader('cookie');
            }
        });
    };

    return {
        plugins: [react(), tailwindcss()],
        build: {
            rolldownOptions: {
                output: {
                    // Libraries change rarely, so browsers can keep them.
                    codeSplitting: {
                        groups: [{ name: 'vendor', test: /node_modules/ }],
                    },
                },
            },
        },
        resolve: {
            alias: { '@': fileURLToPath(new URL('./src', import.meta.url)) },
        },
        server: {
            port: 5173,
            // The API's stateful-domain list names this port.
            strictPort: true,
            // One origin for the browser, so session cookies need no CORS setup.
            // changeOrigin sends the target's Host header, which Herd routes by.
            proxy: {
                '/api': {
                    target: apiTarget,
                    changeOrigin: true,
                    configure: ownCookies,
                },
                '/sanctum': {
                    target: apiTarget,
                    changeOrigin: true,
                    configure: ownCookies,
                },
                // Uploaded files.
                '/storage': {
                    target: apiTarget,
                    changeOrigin: true,
                    configure: ownCookies,
                },
            },
        },
    };
});
