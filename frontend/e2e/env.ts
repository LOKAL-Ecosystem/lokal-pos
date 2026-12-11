export const apiUrl = 'http://127.0.0.1:8765';
export const webUrl = 'http://localhost:5273';

/** Overrides .env for the API and the database reset. */
export const apiEnv: Record<string, string> = {
    ...(process.env as Record<string, string>),
    DB_DATABASE: process.env.E2E_DB_DATABASE ?? 'pos_test',
    SESSION_DRIVER: 'database',
    CACHE_STORE: 'database',
    // Tests read the emailed password link from the log.
    MAIL_MAILER: 'log',
    LOG_CHANNEL: 'single',
    FRONTEND_URL: webUrl,
    SANCTUM_STATEFUL_DOMAINS: new URL(webUrl).host,
};
