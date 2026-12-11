import { fileURLToPath, URL } from 'node:url';
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import { defineConfig, loadEnv } from 'vite';

export default defineConfig(({ mode }) => {
    const env = loadEnv(mode, process.cwd());
    const apiTarget = env.VITE_API_PROXY || 'http://127.0.0.1:8000';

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
                '/api': { target: apiTarget, changeOrigin: true },
                '/sanctum': { target: apiTarget, changeOrigin: true },
                // Uploaded files.
                '/storage': { target: apiTarget, changeOrigin: true },
            },
        },
    };
});
