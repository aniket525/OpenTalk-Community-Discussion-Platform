import { execFileSync, spawn } from 'node:child_process';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';

const APP_DIR = path.resolve(import.meta.dirname, '..', '..');
const EDGE_PATH = 'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe';
const APP_URL = 'http://127.0.0.1:8096';
const CDP_PORT = 9226;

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

const tempDbPath = path.join(os.tmpdir(), `adda-resizer-${Date.now()}.sqlite`);
fs.writeFileSync(tempDbPath, '');

const dbEnv = {
    ...process.env,
    DB_CONNECTION: 'sqlite',
    DB_DATABASE: tempDbPath,
    SESSION_DRIVER: 'file',
};

execFileSync('php', ['artisan', 'migrate', '--force'], { cwd: APP_DIR, env: dbEnv, stdio: 'pipe' });
execFileSync('php', ['artisan', 'db:seed', '--force'], { cwd: APP_DIR, env: dbEnv, stdio: 'pipe' });

const server = spawn('php', ['artisan', 'serve', '--host=127.0.0.1', '--port=8096'], {
    cwd: APP_DIR,
    env: dbEnv,
    stdio: 'ignore',
});

const userDataDir = fs.mkdtempSync(path.join(os.tmpdir(), 'adda-edge-resizer-'));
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

    const getMetrics = async () => {
        const res = await send('Runtime.evaluate', {
            expression: `JSON.stringify((() => {
                const left = document.getElementById('adda-left-sidebar')?.getBoundingClientRect();
                const center = document.getElementById('main-content')?.getBoundingClientRect();
                const centerInner = document.querySelector('.adda-center-inner')?.getBoundingClientRect();
                const right = document.getElementById('adda-right-sidebar')?.getBoundingClientRect();
                const leftSplitter = document.querySelector('[data-resizer="left"]')?.getBoundingClientRect();
                const rightSplitter = document.querySelector('[data-resizer="right"]')?.getBoundingClientRect();
                return {
                    innerWidth: window.innerWidth,
                    clientWidth: document.documentElement.clientWidth,
                    scrollWidth: document.documentElement.scrollWidth,
                    theme: document.documentElement.dataset.theme,
                    leftWidth: left ? Math.round(left.width) : 0,
                    centerWidth: center ? Math.round(center.width) : 0,
                    centerInnerWidth: centerInner ? Math.round(centerInner.width) : 0,
                    rightWidth: right ? Math.round(right.width) : 0,
                    leftSplitterX: leftSplitter ? Math.round(leftSplitter.left) : 0,
                    leftSplitterY: leftSplitter ? Math.round(leftSplitter.top + 120) : 0,
                    rightSplitterX: rightSplitter ? Math.round(rightSplitter.left) : 0,
                    rightSplitterY: rightSplitter ? Math.round(rightSplitter.top + 120) : 0,
                    leftCollapsed: document.documentElement.dataset.leftCollapsed,
                    rightCollapsed: document.documentElement.dataset.rightCollapsed,
                    restoreLeftVisible: !document.querySelector('[data-restore-left]')?.hidden,
                    restoreRightVisible: !document.querySelector('[data-restore-right]')?.hidden,
                    stored: {
                        leftWidth: localStorage.getItem('adda.layout.leftWidth'),
                        rightWidth: localStorage.getItem('adda.layout.rightWidth'),
                        leftCollapsed: localStorage.getItem('adda.layout.leftCollapsed'),
                        rightCollapsed: localStorage.getItem('adda.layout.rightCollapsed'),
                    },
                };
            })())`,
            returnByValue: true,
        });
        return JSON.parse(res.result.value);
    };

    const dragSplitter = async (startX, startY, endX, endY) => {
        await send('Input.dispatchMouseEvent', { type: 'mousePressed', x: startX, y: startY, button: 'left', clickCount: 1 });
        const steps = 6;
        for (let i = 1; i <= steps; i++) {
            const x = Math.round(startX + ((endX - startX) * i) / steps);
            const y = Math.round(startY + ((endY - startY) * i) / steps);
            await send('Input.dispatchMouseEvent', { type: 'mouseMoved', x, y, button: 'left', buttons: 1 });
            await sleep(20);
        }
        await send('Input.dispatchMouseEvent', { type: 'mouseReleased', x: endX, y: endY, button: 'left', clickCount: 1 });
        await sleep(250);
    };

    const doubleClick = async (x, y) => {
        await send('Input.dispatchMouseEvent', { type: 'mousePressed', x, y, button: 'left', clickCount: 1 });
        await send('Input.dispatchMouseEvent', { type: 'mouseReleased', x, y, button: 'left', clickCount: 1 });
        await send('Input.dispatchMouseEvent', { type: 'mousePressed', x, y, button: 'left', clickCount: 2 });
        await send('Input.dispatchMouseEvent', { type: 'mouseReleased', x, y, button: 'left', clickCount: 2 });
        await sleep(250);
    };

    await send('Page.enable');
    await send('Runtime.enable');

    // Desktop 1366x768 checks
    await send('Emulation.setDeviceMetricsOverride', { width: 1366, height: 768, deviceScaleFactor: 1, mobile: false });
    await navigateAndWait(`${APP_URL}/`);

    const initial = await getMetrics();
    if (initial.leftWidth !== 240 || initial.rightWidth !== 300 || initial.centerWidth < 800) {
        throw new Error(`Unexpected initial widths: ${JSON.stringify(initial)}`);
    }

    // 1. Expand left sidebar via drag to max (500px attempt -> clamped to 360px) -> center dynamically narrows
    await dragSplitter(initial.leftSplitterX, initial.leftSplitterY, 500, initial.leftSplitterY);
    const leftExpanded = await getMetrics();
    if (leftExpanded.leftWidth !== 360 || leftExpanded.centerWidth >= initial.centerWidth) {
        throw new Error(`Left expand max drag failed: ${JSON.stringify(leftExpanded)}`);
    }

    // Drag left sidebar to min (176px)
    await dragSplitter(leftExpanded.leftSplitterX, leftExpanded.leftSplitterY, 176, leftExpanded.leftSplitterY);
    const leftShrunk = await getMetrics();
    if (leftShrunk.leftWidth !== 176 || leftShrunk.centerWidth <= initial.centerWidth) {
        throw new Error(`Left min drag failed: ${JSON.stringify(leftShrunk)}`);
    }

    // 2. Expand right sidebar to max (440px) & shrink to min (220px) -> center dynamically recalculates
    await dragSplitter(leftShrunk.rightSplitterX, leftShrunk.rightSplitterY, leftShrunk.clientWidth - 520, leftShrunk.rightSplitterY);
    const rightMax = await getMetrics();
    if (rightMax.rightWidth !== 440) {
        throw new Error(`Right max drag failed: ${JSON.stringify(rightMax)}`);
    }

    await dragSplitter(rightMax.rightSplitterX, rightMax.rightSplitterY, rightMax.clientWidth - 220, rightMax.rightSplitterY);
    const rightShrunk = await getMetrics();
    if (rightShrunk.rightWidth !== 220 || rightShrunk.centerWidth <= rightMax.centerWidth) {
        throw new Error(`Right shrink drag failed: ${JSON.stringify(rightShrunk)}`);
    }

    // 3. Double-click both splitters to reset defaults
    await doubleClick(rightShrunk.leftSplitterX, rightShrunk.leftSplitterY);
    await doubleClick((await getMetrics()).rightSplitterX, (await getMetrics()).rightSplitterY);
    const resetMetrics = await getMetrics();
    if (resetMetrics.leftWidth !== 240 || resetMetrics.rightWidth !== 300) {
        throw new Error(`Double-click reset failed: ${JSON.stringify(resetMetrics)}`);
    }

    // 4. Drag left divider below collapse threshold (50px) -> collapses completely, center widens
    await dragSplitter(resetMetrics.leftSplitterX, resetMetrics.leftSplitterY, 50, resetMetrics.leftSplitterY);
    const leftCollapsedMetrics = await getMetrics();
    if (leftCollapsedMetrics.leftWidth !== 0 || !leftCollapsedMetrics.restoreLeftVisible || leftCollapsedMetrics.centerWidth <= resetMetrics.centerWidth + 200) {
        throw new Error(`Left collapse expansion failed: ${JSON.stringify(leftCollapsedMetrics)}`);
    }

    // 5. Collapse right sidebar too -> center occupies almost entire viewport
    await send('Runtime.evaluate', { expression: `document.querySelector('[data-toggle-right]')?.click();` });
    await sleep(300);
    const bothCollapsedMetrics = await getMetrics();
    if (bothCollapsedMetrics.rightWidth !== 0 || !bothCollapsedMetrics.restoreRightVisible || bothCollapsedMetrics.centerInnerWidth < bothCollapsedMetrics.clientWidth - 10) {
        throw new Error(`Both collapsed expansion failed: ${JSON.stringify(bothCollapsedMetrics)}`);
    }

    // 6. Reload page & verify localStorage persistence
    await send('Page.reload', { ignoreCache: false });
    await sleep(500);
    const reloadedMetrics = await getMetrics();
    if (reloadedMetrics.leftCollapsed !== 'true' || reloadedMetrics.rightCollapsed !== 'true' || reloadedMetrics.centerInnerWidth < reloadedMetrics.clientWidth - 10) {
        throw new Error(`Reload persistence failed: ${JSON.stringify(reloadedMetrics)}`);
    }

    // 7. Restore both via restore pills -> redistributes space between 3 columns
    await send('Runtime.evaluate', { expression: `document.querySelector('[data-restore-left]')?.click();` });
    await sleep(250);
    await send('Runtime.evaluate', { expression: `document.querySelector('[data-restore-right]')?.click();` });
    await sleep(300);
    const restoredMetrics = await getMetrics();
    if (restoredMetrics.leftWidth < 176 || restoredMetrics.rightWidth !== 300) {
        throw new Error(`Restore both failed: ${JSON.stringify(restoredMetrics)}`);
    }

    // 8. Switch to Light Mode and test keyboard resize + Home reset on splitter
    await send('Runtime.evaluate', { expression: `document.querySelector('[data-theme-toggle]')?.click();` });
    await sleep(350);
    await send('Runtime.evaluate', { expression: `document.querySelector('[data-resizer="left"]')?.focus();` });
    await send('Input.dispatchKeyEvent', { type: 'keyDown', key: 'ArrowRight', code: 'ArrowRight', windowsVirtualKeyCode: 39 });
    await send('Input.dispatchKeyEvent', { type: 'keyUp', key: 'ArrowRight', code: 'ArrowRight', windowsVirtualKeyCode: 39 });
    await sleep(250);
    const keyResized = await getMetrics();
    if (keyResized.theme !== 'light' || keyResized.leftWidth <= restoredMetrics.leftWidth) {
        throw new Error(`Keyboard/theme check failed: ${JSON.stringify(keyResized)}`);
    }

    await send('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Home', code: 'Home', windowsVirtualKeyCode: 36 });
    await send('Input.dispatchKeyEvent', { type: 'keyUp', key: 'Home', code: 'Home', windowsVirtualKeyCode: 36 });
    await sleep(250);
    const homeReset = await getMetrics();
    if (homeReset.leftWidth !== 240) {
        throw new Error(`Keyboard Home reset check failed: ${JSON.stringify(homeReset)}`);
    }

    // Reset layout cleanly & switch back to dark theme
    await send('Runtime.evaluate', { expression: `localStorage.clear(); document.querySelector('[data-theme-toggle]')?.click();` });
    await sleep(300);

    // 9. Tablet (768px) check: zero overflow and compact/resize works cleanly
    await send('Emulation.setDeviceMetricsOverride', { width: 768, height: 1024, deviceScaleFactor: 1, mobile: false });
    await navigateAndWait(`${APP_URL}/`);
    const tabletMetrics = await getMetrics();
    if (tabletMetrics.scrollWidth > tabletMetrics.innerWidth || tabletMetrics.leftWidth > 90) {
        throw new Error(`Tablet layout check failed: ${JSON.stringify(tabletMetrics)}`);
    }

    // 10. Mobile (360px) check: single column + bottom nav intact + desktop splitters hidden
    await send('Emulation.setDeviceMetricsOverride', { width: 360, height: 800, deviceScaleFactor: 1, mobile: true });
    await navigateAndWait(`${APP_URL}/`);
    const mobileMetrics = await getMetrics();
    if (mobileMetrics.scrollWidth > mobileMetrics.innerWidth || mobileMetrics.centerWidth !== 360) {
        throw new Error(`Mobile layout check failed: ${JSON.stringify(mobileMetrics)}`);
    }

    ws.close();

    console.log(JSON.stringify({
        initial: { left: initial.leftWidth, center: initial.centerWidth, right: initial.rightWidth },
        leftExpanded: { left: leftExpanded.leftWidth, center: leftExpanded.centerWidth },
        rightShrunk: { center: rightShrunk.centerWidth, right: rightShrunk.rightWidth },
        leftCollapsed: { left: leftCollapsedMetrics.leftWidth, center: leftCollapsedMetrics.centerWidth },
        bothCollapsed: { left: bothCollapsedMetrics.leftWidth, center: bothCollapsedMetrics.centerInnerWidth, right: bothCollapsedMetrics.rightWidth },
        reloadedPreserved: { leftCollapsed: reloadedMetrics.leftCollapsed, rightCollapsed: reloadedMetrics.rightCollapsed, center: reloadedMetrics.centerInnerWidth },
        restored: { left: restoredMetrics.leftWidth, center: restoredMetrics.centerWidth, right: restoredMetrics.rightWidth },
        keyboardLightMode: { theme: keyResized.theme, left: keyResized.leftWidth },
        tablet768: { scrollWidth: tabletMetrics.scrollWidth, innerWidth: tabletMetrics.innerWidth, left: tabletMetrics.leftWidth, center: tabletMetrics.centerWidth },
        mobile360: { scrollWidth: mobileMetrics.scrollWidth, innerWidth: mobileMetrics.innerWidth, center: mobileMetrics.centerWidth },
        consoleErrors,
        pageExceptions,
    }, null, 2));

    if (consoleErrors.length || pageExceptions.length) {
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
