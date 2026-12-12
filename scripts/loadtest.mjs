#!/usr/bin/env node
// Load test for the Lokal POS API. No dependencies: Node 20+ and the demo data.
//
//   DB_DATABASE=pos_test node scripts/loadtest.mjs --spawn=4 --duration=30
//
// It starts N PHP workers of its own (or use --urls=http://host:port,... for a
// server that is already running), signs in as the demo cashiers and managers,
// and for the length of the run keeps them selling (quote, order, pay) and
// reading reports. Before the run it fires the double-payment and double-submit
// cases at one bill. Afterwards run `php artisan integrity:check` on the same
// database: balances must still agree with their ledgers.
//
// It writes sales into the database it is pointed at, so it refuses to run
// against the development database `pos`, and needs DB_DATABASE set when it
// starts the workers itself.

import { spawn } from 'node:child_process';
import { randomUUID } from 'node:crypto';
import { fileURLToPath } from 'node:url';
import path from 'node:path';

const args = Object.fromEntries(
    process.argv.slice(2).map((arg) => {
        const [key, value = 'true'] = arg.replace(/^--/, '').split('=');
        return [key, value];
    }),
);

const spawnCount = Number(args.spawn ?? 0);
const duration = Number(args.duration ?? 30);
const perBranch = Number(args['cashiers-per-branch'] ?? 4);
const think = Number(args.think ?? 60);
const origin = args.origin ?? 'http://localhost:5273';
const p95Limit = args['p95-limit'] ? Number(args['p95-limit']) : null;
const slugs = (args.branches ?? 'menteng,kemang,dago').split(',');
const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');

if (spawnCount > 0) {
    const db = process.env.DB_DATABASE;
    if (!db || db === 'pos') {
        console.error('Set DB_DATABASE to a disposable database (never "pos") when --spawn is used.');
        process.exit(2);
    }
}

// ---------------------------------------------------------------- servers

const children = [];
let urls = args.urls ? args.urls.split(',') : [];

if (spawnCount > 0) {
    const php = process.env.PHP_BINARY ?? 'php';
    const base = Number(args['base-port'] ?? 8771);
    for (let i = 0; i < spawnCount; i++) {
        const port = base + i;
        const child = spawn(
            php,
            ['-S', `127.0.0.1:${port}`, '../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php'],
            {
                cwd: path.join(root, 'public'),
                env: {
                    ...process.env,
                    SANCTUM_STATEFUL_DOMAINS: new URL(origin).host,
                    SESSION_DRIVER: 'database',
                    CACHE_STORE: 'database',
                    LOG_CHANNEL: 'single',
                    APP_DEBUG: 'false',
                },
                stdio: 'ignore',
            },
        );
        children.push(child);
        urls.push(`http://127.0.0.1:${port}`);
    }
}

if (urls.length === 0) {
    console.error('Give --spawn=<workers> or --urls=<comma separated base urls>.');
    process.exit(2);
}

const stopServers = () => children.forEach((child) => child.kill());
process.on('exit', stopServers);
process.on('SIGINT', () => process.exit(130));

// ---------------------------------------------------------------- http

const stats = new Map();
let turn = 0;
let unexpected = 0;
const notes = [];

function record(label, ms, status, expected) {
    const entry = stats.get(label) ?? { times: [], errors: 0, rejected: 0 };
    entry.times.push(ms);
    if (status >= 500 || status === 0) {
        entry.errors++;
        unexpected++;
    } else if (!expected.includes(status)) {
        if (status === 422) entry.rejected++;
        else {
            entry.errors++;
            unexpected++;
            if (notes.length < 8) notes.push(`${label}: unexpected ${status}`);
        }
    }
    stats.set(label, entry);
}

class Client {
    constructor(email) {
        this.email = email;
        this.jar = new Map();
    }

    cookies() {
        return [...this.jar].map(([k, v]) => `${k}=${v}`).join('; ');
    }

    async call(method, url, { body, label, expected = [200, 201, 204], key } = {}) {
        const target = urls[turn++ % urls.length] + url;
        const headers = {
            Accept: 'application/json',
            Origin: origin,
            Referer: `${origin}/`,
            Cookie: this.cookies(),
        };
        const xsrf = this.jar.get('XSRF-TOKEN');
        if (xsrf) headers['X-XSRF-TOKEN'] = decodeURIComponent(xsrf);
        if (body !== undefined) headers['Content-Type'] = 'application/json';
        if (method === 'POST') headers['Idempotency-Key'] = key ?? randomUUID();

        const started = performance.now();
        let status = 0;
        let json = null;
        try {
            const res = await fetch(target, { method, headers, body: body === undefined ? undefined : JSON.stringify(body) });
            status = res.status;
            for (const line of res.headers.getSetCookie()) {
                const [pair] = line.split(';');
                const at = pair.indexOf('=');
                this.jar.set(pair.slice(0, at), pair.slice(at + 1));
            }
            const text = await res.text();
            json = text ? JSON.parse(text) : null;
        } catch {
            status = 0;
        }
        record(label ?? `${method} ${url.replace(/\/\d+/g, '/:id').split('?')[0]}`, performance.now() - started, status, expected);
        return { status, json };
    }

    async login() {
        await this.call('GET', '/sanctum/csrf-cookie', { label: 'csrf', expected: [204] });
        const res = await this.call('POST', '/api/v1/auth/login', { body: { email: this.email, password: 'password' }, label: 'login' });
        if (res.status >= 400 || res.status === 0) throw new Error(`login failed for ${this.email}: ${res.status}`);
        const me = await this.call('GET', '/api/v1/me', { label: 'GET /me' });
        this.me = me.json?.data ?? me.json;
        return this;
    }
}

const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));
const pick = (list) => list[Math.floor(Math.random() * list.length)];

async function waitForServers() {
    for (const url of urls) {
        for (let i = 0; i < 60; i++) {
            try {
                if ((await fetch(`${url}/up`)).ok) break;
            } catch {
                /* not up yet */
            }
            if (i === 59) throw new Error(`${url} did not come up`);
            await sleep(500);
        }
    }
}

// ---------------------------------------------------------------- setup

async function cashier(branchSlug, n) {
    const client = await new Client(`kasir${n}.${branchSlug}@lokalpos.test`).login();
    const branch = client.me.branches[0].id;
    client.branch = branch;

    const current = await client.call('GET', `/api/v1/branches/${branch}/cash-sessions/current`, { label: 'GET cash-sessions/current' });
    if (!current.json?.data) {
        const registers = await client.call('GET', `/api/v1/branches/${branch}/cash-registers`, { label: 'GET cash-registers' });
        const register = registers.json?.data?.[0];
        const open = await client.call('POST', `/api/v1/branches/${branch}/cash-sessions/open`, {
            body: { cash_register_id: register.id, opening_float: '500000' },
            label: 'POST cash-sessions/open',
            expected: [200, 201, 422],
        });
        if (open.status === 422) throw new Error(`${client.email} could not open a drawer: ${JSON.stringify(open.json)}`);
    }

    const catalog = await client.call('GET', `/api/v1/branches/${branch}/catalog`, { label: 'GET catalog' });
    client.variants = catalog.json.data.products.flatMap((product) => product.variants.map((variant) => variant.id));
    const tables = await client.call('GET', `/api/v1/branches/${branch}/tables`, { label: 'GET tables' });
    client.tables = (tables.json?.data ?? []).map((table) => table.id);
    return client;
}

const day = (offset) => new Date(Date.now() - offset * 864e5).toISOString().slice(0, 10);

// ---------------------------------------------------------------- one bill, many hands

async function contention(client) {
    const branch = client.branch;
    const lines = [{ variant_id: pick(client.variants), quantity: 1 }];
    const base = { type: 'dine_in', items: lines, dining_table_id: client.tables[0] };

    const quote = await client.call('POST', `/api/v1/branches/${branch}/orders/quote`, { body: base, label: 'contention: quote' });
    const total = quote.json?.data?.total;
    const uuid = randomUUID();

    // The same order sent ten times at once is one order.
    const sent = await Promise.all(
        Array.from({ length: 10 }, () =>
            client.call('POST', `/api/v1/branches/${branch}/orders`, {
                body: { ...base, uuid, expected_total: total },
                key: uuid,
                label: 'contention: same order x10',
                expected: [200, 201, 409, 422],
            }),
        ),
    );
    const ids = new Set(sent.filter((r) => r.json?.data?.id).map((r) => r.json.data.id));
    const orderId = [...ids][0];
    check('the same order sent 10 times at once became one order', ids.size === 1, `${ids.size} distinct orders`);
    if (!orderId) return;

    // Ten different payment attempts at one bill: one wins.
    const pay = (key) =>
        client.call('POST', `/api/v1/branches/${branch}/orders/${orderId}/payments`, {
            body: { payments: [{ method: 'qris', amount: total, reference: 'LOAD-1' }], expected_total: total },
            key,
            label: 'contention: pay one bill x10',
            expected: [200, 201, 409, 422],
        });
    const paid = await Promise.all(Array.from({ length: 10 }, () => pay(randomUUID())));
    const wins = paid.filter((r) => r.status === 200 || r.status === 201).length;
    check('ten different payments at one bill: exactly one succeeded', wins === 1, `${wins} succeeded`);

    // The same payment retried: no second charge.
    const again = await pay(randomUUID());
    check('paying an already paid bill was refused', again.status === 422 || again.status === 409, `status ${again.status}`);
}

const checks = [];
function check(name, ok, detail) {
    checks.push({ name, ok, detail });
    if (!ok) unexpected++;
}

// ---------------------------------------------------------------- the load

async function sale(client) {
    const branch = client.branch;
    const lines = Array.from({ length: 1 + Math.floor(Math.random() * 3) }, () => ({ variant_id: pick(client.variants), quantity: 1 + Math.floor(Math.random() * 2) }));
    const body = { type: 'takeaway', items: lines };

    const quote = await client.call('POST', `/api/v1/branches/${branch}/orders/quote`, { body, label: 'sale: quote' });
    const total = quote.json?.data?.total;
    if (!total) return;

    const cash = Math.random() < 0.5;
    const payment = cash ? { method: 'cash', tendered: String(Math.ceil(Number(total) / 10000) * 10000) } : { method: 'qris', amount: total, reference: `LOAD-${Math.floor(Math.random() * 1e6)}` };
    const uuid = randomUUID();
    // 422 here is a business answer (for instance, not enough stock), not a failure.
    await client.call('POST', `/api/v1/branches/${branch}/orders`, {
        body: { ...body, uuid, expected_total: total, payments: [payment] },
        key: uuid,
        label: 'sale: order + payment',
        expected: [200, 201, 422],
    });
}

async function cashierLoop(client, until) {
    while (Date.now() < until) {
        const roll = Math.random();
        if (roll < 0.72) await sale(client);
        else if (roll < 0.84) await client.call('GET', `/api/v1/branches/${client.branch}/orders?state=paid&per_page=25`, { label: 'read: order history' });
        else if (roll < 0.92) await client.call('GET', `/api/v1/branches/${client.branch}/kitchen/orders`, { label: 'read: kitchen' });
        else await client.call('GET', `/api/v1/branches/${client.branch}/catalog`, { label: 'read: catalog' });
        await sleep(think * (0.5 + Math.random()));
    }
}

async function managerLoop(client, until) {
    const range = `date_from=${day(13)}&date_to=${day(0)}`;
    const reads = [
        `/api/v1/dashboard/summary?${range}`,
        `/api/v1/dashboard/sales-trend?${range}`,
        `/api/v1/dashboard/peak-hours?${range}`,
        `/api/v1/reports/profit-loss?${range}`,
        `/api/v1/reports/cash-flow?${range}`,
        `/api/v1/analytics/products?${range}`,
        `/api/v1/analytics/branches?${range}`,
        `/api/v1/branches/${client.me.branches[0].id}/inventory`,
        `/api/v1/notifications`,
    ];
    while (Date.now() < until) {
        await client.call('GET', pick(reads));
        await sleep(think * 6 * (0.5 + Math.random()));
    }
}

// ---------------------------------------------------------------- run

const percentile = (sorted, q) => sorted[Math.min(sorted.length - 1, Math.floor(q * sorted.length))];

try {
    await waitForServers();
    console.log(`Servers: ${urls.length} (${urls.join(', ')})`);

    const cashiers = [];
    for (const slug of slugs) for (let n = 1; n <= Math.min(perBranch, 2); n++) cashiers.push(await cashier(slug, n));
    const managers = [];
    for (const slug of slugs) managers.push(await new Client(`manager.${slug}@lokalpos.test`).login());

    // More virtual cashiers than accounts: several hands share a drawer.
    const hands = [];
    for (const client of cashiers) for (let i = 0; i < Math.ceil(perBranch / 2); i++) hands.push(client);
    console.log(`Virtual users: ${hands.length} cashiers, ${managers.length} managers, ${duration}s`);

    await contention(cashiers[0]);

    stats.delete('csrf');
    const started = Date.now();
    const until = started + duration * 1000;
    await Promise.all([...hands.map((client) => cashierLoop(client, until)), ...managers.map((client) => managerLoop(client, until))]);
    const seconds = (Date.now() - started) / 1000;

    const rows = [...stats.entries()].map(([label, entry]) => {
        const sorted = entry.times.toSorted((a, b) => a - b);
        return { label, n: sorted.length, errors: entry.errors, rejected: entry.rejected, p50: percentile(sorted, 0.5), p95: percentile(sorted, 0.95), p99: percentile(sorted, 0.99), max: sorted.at(-1) };
    });
    rows.sort((a, b) => b.n - a.n);

    const pad = (value, width) => String(value).padEnd(width);
    console.log(`\n${pad('request', 34)}${pad('count', 8)}${pad('errors', 8)}${pad('rejected', 10)}${pad('p50', 8)}${pad('p95', 8)}${pad('p99', 8)}max (ms)`);
    for (const row of rows) {
        console.log(`${pad(row.label, 34)}${pad(row.n, 8)}${pad(row.errors, 8)}${pad(row.rejected, 10)}${pad(Math.round(row.p50), 8)}${pad(Math.round(row.p95), 8)}${pad(Math.round(row.p99), 8)}${Math.round(row.max)}`);
    }
    const total = rows.reduce((sum, row) => sum + row.n, 0);
    console.log(`\n${total} requests in ${seconds.toFixed(1)}s = ${(total / seconds).toFixed(1)} requests/s, ${unexpected} unexpected failure(s)`);

    console.log('\nChecks');
    for (const item of checks) console.log(`${item.ok ? 'ok  ' : 'FAIL'}  ${item.name}${item.ok ? '' : ` (${item.detail})`}`);
    for (const note of notes) console.log(`note: ${note}`);

    let slow = false;
    if (p95Limit !== null) {
        for (const row of rows.filter((r) => r.label.startsWith('sale') || r.label.startsWith('read'))) {
            if (row.p95 > p95Limit) {
                console.log(`FAIL  p95 of "${row.label}" is ${Math.round(row.p95)} ms, over the ${p95Limit} ms limit`);
                slow = true;
            }
        }
    }

    console.log('\nNow run `php artisan integrity:check` against the same database.');
    process.exitCode = unexpected > 0 || slow ? 1 : 0;
} catch (error) {
    console.error(error.message);
    process.exitCode = 1;
} finally {
    stopServers();
}
