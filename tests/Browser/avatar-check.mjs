import { execFileSync, spawn } from 'node:child_process';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';

const APP_DIR = path.resolve(import.meta.dirname, '..', '..');
const EDGE_PATH = 'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe';
const APP_URL = 'http://127.0.0.1:8097';
const CDP_PORT = 9227;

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

const tempDbPath = path.join(os.tmpdir(), `adda-avatar-${Date.now()}.sqlite`);
fs.writeFileSync(tempDbPath, '');

const png1 = Buffer.from(
    'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
    'base64'
);
const png2 = Buffer.from(
    'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==',
    'base64'
);

const tempImgDir = fs.mkdtempSync(path.join(os.tmpdir(), 'adda-imgs-'));
const avatar1Path = path.join(tempImgDir, 'avatar-1.png');
const cover1Path = path.join(tempImgDir, 'cover-1.png');
const avatar2Path = path.join(tempImgDir, 'avatar-2.png');
const cover2Path = path.join(tempImgDir, 'cover-2.png');
fs.writeFileSync(avatar1Path, png1);
fs.writeFileSync(cover1Path, png1);
fs.writeFileSync(avatar2Path, png2);
fs.writeFileSync(cover2Path, png2);

const dbEnv = {
    ...process.env,
    DB_CONNECTION: 'sqlite',
    DB_DATABASE: tempDbPath,
    SESSION_DRIVER: 'file',
    APP_URL: 'http://localhost', // Intentionally differs from 127.0.0.1:8097 to prove origin independence
};

execFileSync('php', ['artisan', 'migrate', '--force'], { cwd: APP_DIR, env: dbEnv, stdio: 'pipe' });
execFileSync('php', ['artisan', 'db:seed', '--force'], { cwd: APP_DIR, env: dbEnv, stdio: 'pipe' });

const server = spawn('php', ['artisan', 'serve', '--host=127.0.0.1', '--port=8097'], {
    cwd: APP_DIR,
    env: dbEnv,
    stdio: 'ignore',
});

const userDataDir = fs.mkdtempSync(path.join(os.tmpdir(), 'adda-edge-av-'));
const edge = spawn(EDGE_PATH, [
    '--headless=new',
    '--disable-gpu',
    '--no-first-run',
    '--no-default-browser-check',
    `--remote-debugging-port=${CDP_PORT}`,
    `--user-data-dir=${userDataDir}`,
    'about:blank',
], { stdio: 'ignore' });

const uploadedPublicFiles = [];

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
        await sleep(300);
    };

    const loginAsAdmin = async () => {
        await navigateAndWait(`${APP_URL}/login`);
        const loadPromise = new Promise((resolve) => {
            const handler = (event) => {
                if (JSON.parse(event.data).method === 'Page.loadEventFired') {
                    ws.removeEventListener('message', handler);
                    resolve();
                }
            };
            ws.addEventListener('message', handler);
        });
        await send('Runtime.evaluate', {
            expression: `
                document.querySelector('#email').value = 'admin@adda.local';
                document.querySelector('#password').value = 'password';
                document.querySelector('form[action$="/login"]').submit();
            `,
        });
        await loadPromise;
        await sleep(350);
    };

    const uploadProfileImages = async (avPath, covPath) => {
        await navigateAndWait(`${APP_URL}/u/adda_admin/edit`);
        const doc = await send('DOM.getDocument', { depth: -1 });
        const avInput = await send('DOM.querySelector', { nodeId: doc.root.nodeId, selector: '#avatar' });
        const covInput = await send('DOM.querySelector', { nodeId: doc.root.nodeId, selector: '#cover' });
        await send('DOM.setFileInputFiles', { nodeId: avInput.nodeId, files: [avPath] });
        await send('DOM.setFileInputFiles', { nodeId: covInput.nodeId, files: [covPath] });
        await sleep(200);

        const loadPromise = new Promise((resolve) => {
            const handler = (event) => {
                if (JSON.parse(event.data).method === 'Page.loadEventFired') {
                    ws.removeEventListener('message', handler);
                    resolve();
                }
            };
            ws.addEventListener('message', handler);
        });
        await send('Runtime.evaluate', {
            expression: `document.querySelector('form[action$="/u/adda_admin"]').submit();`,
        });
        await loadPromise;
        await sleep(400);
    };

    const verifyLoadedImages = async (label) => {
        const res = await send('Runtime.evaluate', {
            expression: `JSON.stringify((() => {
                const imgs = Array.from(document.querySelectorAll('.adda-profile-cover img, .adda-avatar-lg img, .adda-user-pill img'));
                return imgs.map((img) => ({
                    alt: img.alt,
                    src: img.getAttribute('src'),
                    complete: img.complete,
                    naturalWidth: img.naturalWidth,
                    naturalHeight: img.naturalHeight,
                }));
            })())`,
            returnByValue: true,
        });
        const items = JSON.parse(res.result.value);
        for (const item of items) {
            if (!item.src || !item.complete || item.naturalWidth <= 0) {
                throw new Error(`[${label}] Broken image: ${JSON.stringify(item)}`);
            }
            const httpRes = await fetch(`${APP_URL}${item.src}`);
            if (httpRes.status !== 200 || !(httpRes.headers.get('content-type') || '').startsWith('image/')) {
                throw new Error(`[${label}] Invalid image HTTP response ${httpRes.status} for ${item.src}`);
            }
            const storageRel = item.src.replace(/^\/storage\//, '');
            const absPath = path.join(APP_DIR, 'storage', 'app', 'public', storageRel);
            if (!uploadedPublicFiles.includes(absPath)) {
                uploadedPublicFiles.push(absPath);
            }
        }
        return { label, count: items.length, srcs: items.map((i) => i.src) };
    };

    await send('Page.enable');
    await send('DOM.enable');
    await send('Runtime.enable');
    await send('Network.enable');

    // 1. Desktop login + upload avatar & cover
    await send('Emulation.setDeviceMetricsOverride', { width: 1280, height: 720, deviceScaleFactor: 1, mobile: false });
    await loginAsAdmin();
    await uploadProfileImages(avatar1Path, cover1Path);
    const firstCheck = await verifyLoadedImages('desktop-after-upload');
    if (firstCheck.count !== 3) {
        throw new Error(`Expected 3 images (cover, profile avatar, sidebar avatar), got ${firstCheck.count}`);
    }

    // 2. Refresh profile page
    await navigateAndWait(`${APP_URL}/u/adda_admin`);
    const refreshCheck = await verifyLoadedImages('desktop-after-refresh');

    // 3. Log out and log back in
    await send('Runtime.evaluate', {
        expression: `document.querySelector('form[action$="/logout"]')?.submit();`,
    });
    await sleep(500);
    await loginAsAdmin();
    await navigateAndWait(`${APP_URL}/u/adda_admin`);
    const reloginCheck = await verifyLoadedImages('desktop-after-relogin');

    // 4. Replace both images
    await uploadProfileImages(avatar2Path, cover2Path);
    const replaceCheck = await verifyLoadedImages('desktop-after-replace');
    if (replaceCheck.srcs[0] === firstCheck.srcs[0]) {
        throw new Error('Expected replacement cover URL to update');
    }

    // 5. Verify on mobile (360px)
    await send('Emulation.setDeviceMetricsOverride', { width: 360, height: 800, deviceScaleFactor: 1, mobile: true });
    await navigateAndWait(`${APP_URL}/u/adda_admin`);
    const mobileCheck = await verifyLoadedImages('mobile-360');

    ws.close();

    console.log(JSON.stringify({
        checks: [firstCheck, refreshCheck, reloginCheck, replaceCheck, mobileCheck],
        consoleErrors,
        failedResponses,
    }, null, 2));

    if (consoleErrors.length || failedResponses.length) {
        process.exitCode = 1;
    }
} finally {
    edge.kill();
    server.kill();
    await sleep(300);
    for (const filePath of uploadedPublicFiles) {
        if (fs.existsSync(filePath)) {
            fs.unlinkSync(filePath);
        }
    }
    fs.rmSync(tempImgDir, { recursive: true, force: true });
    fs.rmSync(userDataDir, { recursive: true, force: true });
    if (fs.existsSync(tempDbPath)) {
        fs.unlinkSync(tempDbPath);
    }
}
