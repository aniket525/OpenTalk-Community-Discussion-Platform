import { execFileSync, spawn } from 'node:child_process';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';

const APP_DIR = path.resolve(import.meta.dirname, '..', '..');
const EDGE_PATH = 'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe';
const APP_URL = 'http://127.0.0.1:8099';
const CDP_PORT = 9229;

const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

async function waitForHttp(url, timeoutMs = 15000) {
    const start = Date.now();
    while (Date.now() - start < timeoutMs) {
        try {
            const res = await fetch(url);
            if (res.ok) return;
        } catch {}
        await sleep(200);
    }
    throw new Error(`Timed out waiting for ${url}`);
}

const tempDbPath = path.join(os.tmpdir(), `adda-browser-${Date.now()}.sqlite`);
fs.writeFileSync(tempDbPath, '');

const dbEnv = {
    ...process.env,
    DB_CONNECTION: 'sqlite',
    DB_DATABASE: tempDbPath,
    SESSION_DRIVER: 'file',
};

execFileSync('php', ['artisan', 'migrate', '--force'], { cwd: APP_DIR, env: dbEnv, stdio: 'pipe' });
execFileSync('php', ['artisan', 'db:seed', '--force'], { cwd: APP_DIR, env: dbEnv, stdio: 'pipe' });

const server = spawn('php', ['artisan', 'serve', '--host=127.0.0.1', '--port=8099'], {
    cwd: APP_DIR,
    env: dbEnv,
    stdio: 'ignore',
});

const userDataDir = fs.mkdtempSync(path.join(os.tmpdir(), 'adda-edge-'));
const edge = spawn(EDGE_PATH, [
    '--headless=new',
    '--disable-gpu',
    '--no-first-run',
    '--no-default-browser-check',
    `--remote-debugging-port=${CDP_PORT}`,
    `--user-data-dir=${userDataDir}`,
    'about:blank',
], { stdio: 'ignore' });

try {
    await waitForHttp(`${APP_URL}/up`);
    await waitForHttp(`http://127.0.0.1:${CDP_PORT}/json/version`);

    const targets = await (await fetch(`http://127.0.0.1:${CDP_PORT}/json/list`)).json();
    const pageTarget = targets.find((t) => t.type === 'page');
    if (!pageTarget) throw new Error('No Edge page target found');

    const ws = new WebSocket(pageTarget.webSocketDebuggerUrl);
    await new Promise((resolve, reject) => {
        ws.addEventListener('open', resolve, { once: true });
        ws.addEventListener('error', reject, { once: true });
    });

    let msgId = 0;
    const pending = new Map();
    const consoleErrors = [];
    const pageExceptions = [];
    const failedResponses = [];

    ws.addEventListener('message', (event) => {
        const msg = JSON.parse(event.data);
        if (msg.id && pending.has(msg.id)) {
            const { resolve, reject } = pending.get(msg.id);
            pending.delete(msg.id);
            if (msg.error) reject(new Error(msg.error.message));
            else resolve(msg.result);
            return;
        }

        if (msg.method === 'Runtime.consoleAPICalled' && msg.params.type === 'error') {
            consoleErrors.push(msg.params.args.map((a) => a.value ?? a.description).join(' '));
        } else if (msg.method === 'Runtime.exceptionThrown') {
            pageExceptions.push(msg.params.exceptionDetails?.text || 'Uncaught exception');
        } else if (msg.method === 'Network.responseReceived') {
            const { status, url } = msg.params.response;
            if (status >= 400 && url.startsWith(APP_URL)) {
                failedResponses.push(`${status} ${url}`);
            }
        }
    });

    const send = (method, params = {}) => new Promise((resolve, reject) => {
        const id = ++msgId;
        pending.set(id, { resolve, reject });
        ws.send(JSON.stringify({ id, method, params }));
    });

    const navigateAndWait = async (url) => {
        const loadPromise = new Promise((resolve) => {
            const handler = (event) => {
                if (JSON.parse(event.data).method === 'Page.loadEventFired') {
                    ws.removeEventListener('message', handler);
                    resolve();
                }
            };
            ws.addEventListener('message', handler);
        });
        await send('Page.navigate', { url });
        await loadPromise;
        await sleep(250);
    };

    await send('Page.enable');
    await send('Runtime.enable');
    await send('Network.enable');

    const publicRoutes = [
        '/',
        '/explore',
        '/communities',
        '/communities/engineering',
        '/groups',
        '/groups/adda-systems-builders',
        '/hashtag/laravel',
        '/categories/engineering',
        '/threads/welcome-to-adda-community-guidelines',
        '/search?q=OpenTalk',
        '/u/ananya',
        '/login',
        '/register',
        '/forgot-password',
    ];

    const viewports = [
        { width: 1920, height: 1080, mobile: false },
        { width: 1600, height: 900, mobile: false },
        { width: 1366, height: 768, mobile: false },
        { width: 1280, height: 720, mobile: false },
        { width: 1024, height: 768, mobile: false },
        { width: 768, height: 1024, mobile: false },
        { width: 430, height: 932, mobile: true },
        { width: 390, height: 844, mobile: true },
        { width: 375, height: 812, mobile: true },
        { width: 360, height: 800, mobile: true },
    ];

    const report = [];
    const layoutIssues = [];

    for (const vp of viewports) {
        await send('Emulation.setDeviceMetricsOverride', {
            width: vp.width,
            height: vp.height,
            deviceScaleFactor: 1,
            mobile: vp.mobile,
        });

        const routesForVp = vp.width === 1280 || vp.width === 768 || vp.width === 360
            ? publicRoutes
            : ['/', '/explore', '/u/ananya', '/threads/welcome-to-adda-community-guidelines'];

        for (const route of routesForVp) {
            await navigateAndWait(`${APP_URL}${route}`);
            const evalRes = await send('Runtime.evaluate', {
                expression: `JSON.stringify((() => {
                    const left = document.getElementById('adda-left-sidebar');
                    const leftInner = left?.querySelector('.adda-sidebar-left-inner');
                    const right = document.querySelector('.adda-sidebar-right');
                    const isDesktop = window.innerWidth >= 1280;
                    const badScrollContainers = [];
                    if (isDesktop) {
                        for (const [name, el] of [['left', left], ['leftInner', leftInner], ['right', right]]) {
                            if (el) {
                                const ov = getComputedStyle(el).overflowY;
                                if ((ov === 'auto' || ov === 'scroll') && el.scrollHeight > el.clientHeight + 2) {
                                    badScrollContainers.push(name);
                                }
                            }
                        }
                    }
                    return {
                        title: document.title,
                        theme: document.documentElement.dataset.theme,
                        scrollWidth: document.documentElement.scrollWidth,
                        innerWidth: window.innerWidth,
                        badScrollContainers,
                    };
                })())`,
                returnByValue: true,
            });
            const data = JSON.parse(evalRes.result.value);
            report.push({ width: vp.width, route, ...data });
            if (data.badScrollContainers.length > 0) {
                layoutIssues.push({ width: vp.width, route, badScrollContainers: data.badScrollContainers });
            }
        }
    }

    // Verify theme toggle persists across reload in Chrome/Edge
    await send('Emulation.setDeviceMetricsOverride', { width: 1366, height: 768, deviceScaleFactor: 1, mobile: false });
    await navigateAndWait(`${APP_URL}/`);
    await send('Runtime.evaluate', {
        expression: `document.querySelector('[data-theme-toggle]')?.click();`,
    });
    await sleep(600);
    await send('Page.reload', { ignoreCache: false });
    await sleep(600);
    const themeCheckRes = await send('Runtime.evaluate', {
        expression: `document.documentElement.dataset.theme`,
        returnByValue: true,
    });
    const persistedTheme = themeCheckRes.result.value;

    // Reset theme back to dark
    if (persistedTheme === 'light') {
        await send('Runtime.evaluate', {
            expression: `document.querySelector('[data-theme-toggle]')?.click();`,
        });
        await sleep(500);
    }

    // Sign in as seeded local demo admin to check authenticated pages across desktop & mobile
    await send('Emulation.setDeviceMetricsOverride', { width: 1280, height: 720, deviceScaleFactor: 1, mobile: false });
    await navigateAndWait(`${APP_URL}/login`);
    await send('Runtime.evaluate', {
        expression: `
            document.querySelector('#email').value = 'admin@adda.local';
            document.querySelector('#password').value = 'password';
            document.querySelector('form[action$="/login"]').submit();
        `,
    });
    await sleep(900);

    const authRoutes = [
        '/threads/create',
        '/groups/create',
        '/messages',
        '/bookmarks',
        '/settings',
        '/settings?tab=appearance',
        '/account',
        '/u/adda_admin/edit',
        '/notifications',
        '/moderation',
        '/admin',
        '/admin/categories',
        '/admin/users',
        '/admin/settings',
        '/admin/audit-logs',
    ];

    for (const vp of [{ width: 1280, height: 720, mobile: false }, { width: 360, height: 800, mobile: true }]) {
        await send('Emulation.setDeviceMetricsOverride', {
            width: vp.width,
            height: vp.height,
            deviceScaleFactor: 1,
            mobile: vp.mobile,
        });
        for (const route of authRoutes) {
            await navigateAndWait(`${APP_URL}${route}`);
            const evalRes = await send('Runtime.evaluate', {
                expression: 'JSON.stringify({ title: document.title, scrollWidth: document.documentElement.scrollWidth, innerWidth: window.innerWidth })',
                returnByValue: true,
            });
            report.push({ width: vp.width, route, ...JSON.parse(evalRes.result.value) });
        }
    }

    ws.close();

    const overflows = report.filter((r) => r.scrollWidth > r.innerWidth);
    console.log(JSON.stringify({
        checkedVisits: report.length,
        persistedThemeAfterReload: persistedTheme,
        overflows,
        layoutIssues,
        consoleErrors,
        pageExceptions,
        failedResponses,
        titles: report.filter((r) => r.width === 1280).map((r) => ({ route: r.route, title: r.title })),
    }, null, 2));

    if (consoleErrors.length || pageExceptions.length || failedResponses.length || overflows.length || layoutIssues.length || persistedTheme !== 'light') {
        process.exitCode = 1;
    }
} finally {
    edge.kill();
    server.kill();
    await sleep(300);
    fs.rmSync(userDataDir, { recursive: true, force: true });
    if (fs.existsSync(tempDbPath)) {
        fs.unlinkSync(tempDbPath);
    }
}
