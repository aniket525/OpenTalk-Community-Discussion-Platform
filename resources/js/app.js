import './bootstrap';

const THEME_STORAGE_KEY = 'adda.theme';

function getEffectiveTheme(theme) {
    if (theme === 'system') {
        return window.matchMedia && window.matchMedia('(prefers-color-scheme: light)').matches
            ? 'light'
            : 'dark';
    }
    return theme === 'light' ? 'light' : 'dark';
}

function updateThemeLabels(theme) {
    const effective = getEffectiveTheme(theme);
    const labelText = effective === 'light' ? 'Dark mode' : 'Light mode';
    document.querySelectorAll('[data-theme-label]').forEach((el) => {
        el.textContent = labelText;
    });
}

const LAYOUT_STORAGE_KEYS = {
    leftWidth: 'adda.layout.leftWidth',
    rightWidth: 'adda.layout.rightWidth',
    leftCollapsed: 'adda.layout.leftCollapsed',
    rightCollapsed: 'adda.layout.rightCollapsed',
};

const LAYOUT_DEFAULTS = {
    leftWidth: 240,
    leftMin: 176,
    leftMax: 360,
    leftSnapCollapse: 110,
    rightWidth: 300,
    rightMin: 220,
    rightMax: 440,
    rightSnapCollapse: 130,
    centerMin: 420,
    tabletCompactWidth: 76,
    tabletCenterMin: 340,
};

function clampNumber(value, min, max) {
    return Math.min(Math.max(value, min), Math.max(min, max));
}

function readStoredNumber(key, fallback) {
    try {
        const raw = window.localStorage.getItem(key);
        if (raw === null) {
            return fallback;
        }
        const parsed = Number(raw);
        return Number.isFinite(parsed) && parsed > 0 ? parsed : fallback;
    } catch (_) {
        return fallback;
    }
}

function readStoredBoolean(key, fallback = false) {
    try {
        const raw = window.localStorage.getItem(key);
        if (raw === 'true') {
            return true;
        }
        if (raw === 'false') {
            return false;
        }
        return fallback;
    } catch (_) {
        return fallback;
    }
}

const workspaceLayout = {
    leftWidth: clampNumber(readStoredNumber(LAYOUT_STORAGE_KEYS.leftWidth, LAYOUT_DEFAULTS.leftWidth), LAYOUT_DEFAULTS.leftMin, LAYOUT_DEFAULTS.leftMax),
    rightWidth: clampNumber(readStoredNumber(LAYOUT_STORAGE_KEYS.rightWidth, LAYOUT_DEFAULTS.rightWidth), LAYOUT_DEFAULTS.rightMin, LAYOUT_DEFAULTS.rightMax),
    leftCollapsed: readStoredBoolean(LAYOUT_STORAGE_KEYS.leftCollapsed, false),
    rightCollapsed: readStoredBoolean(LAYOUT_STORAGE_KEYS.rightCollapsed, false),
};

function saveWorkspaceLayout() {
    try {
        window.localStorage.setItem(LAYOUT_STORAGE_KEYS.leftWidth, String(Math.round(workspaceLayout.leftWidth)));
        window.localStorage.setItem(LAYOUT_STORAGE_KEYS.rightWidth, String(Math.round(workspaceLayout.rightWidth)));
        window.localStorage.setItem(LAYOUT_STORAGE_KEYS.leftCollapsed, workspaceLayout.leftCollapsed ? 'true' : 'false');
        window.localStorage.setItem(LAYOUT_STORAGE_KEYS.rightCollapsed, workspaceLayout.rightCollapsed ? 'true' : 'false');
    } catch (_) {}
}

function getViewportBounds() {
    const viewportW = window.innerWidth || 1280;
    const isMobile = viewportW <= 720;
    const isTablet = viewportW > 720 && viewportW <= 1100;
    const hasRightRail = Boolean(document.getElementById('adda-right-sidebar'));

    if (isMobile) {
        return { isMobile, isTablet, hasRightRail, maxLeft: LAYOUT_DEFAULTS.leftMax, maxRight: LAYOUT_DEFAULTS.rightMax };
    }

    if (isTablet) {
        const maxLeft = Math.max(160, Math.min(300, viewportW - LAYOUT_DEFAULTS.tabletCenterMin));
        return { isMobile, isTablet, hasRightRail: false, maxLeft, maxRight: 0 };
    }

    const activeRight = !hasRightRail || workspaceLayout.rightCollapsed ? 0 : workspaceLayout.rightWidth;
    const maxLeft = clampNumber(viewportW - activeRight - LAYOUT_DEFAULTS.centerMin - 2, LAYOUT_DEFAULTS.leftMin, LAYOUT_DEFAULTS.leftMax);

    const activeLeft = workspaceLayout.leftCollapsed ? 0 : clampNumber(workspaceLayout.leftWidth, LAYOUT_DEFAULTS.leftMin, maxLeft);
    const maxRight = clampNumber(viewportW - activeLeft - LAYOUT_DEFAULTS.centerMin - 2, LAYOUT_DEFAULTS.rightMin, LAYOUT_DEFAULTS.rightMax);

    return { isMobile, isTablet, hasRightRail, maxLeft, maxRight };
}

function applyWorkspaceLayout() {
    const root = document.documentElement;
    const bounds = getViewportBounds();

    const clampedLeft = clampNumber(workspaceLayout.leftWidth, LAYOUT_DEFAULTS.leftMin, bounds.maxLeft);
    const clampedRight = clampNumber(workspaceLayout.rightWidth, LAYOUT_DEFAULTS.rightMin, bounds.maxRight);

    root.style.setProperty('--adda-left-w', `${Math.round(clampedLeft)}px`);
    root.style.setProperty('--adda-right-w', `${Math.round(clampedRight)}px`);
    root.dataset.leftCollapsed = workspaceLayout.leftCollapsed ? 'true' : 'false';
    root.dataset.rightCollapsed = workspaceLayout.rightCollapsed ? 'true' : 'false';

    if (bounds.isTablet) {
        if (root.dataset.tabletExpanded === 'true' || document.body?.classList.contains('adda-sidebar-collapsed')) {
            root.style.setProperty('--adda-tablet-left-w', `${Math.round(clampNumber(workspaceLayout.leftWidth, 160, bounds.maxLeft))}px`);
        } else {
            root.style.setProperty('--adda-tablet-left-w', `${LAYOUT_DEFAULTS.tabletCompactWidth}px`);
        }
    } else {
        root.style.removeProperty('--adda-tablet-left-w');
    }

    document.querySelectorAll('[data-restore-left]').forEach((el) => {
        if (el instanceof HTMLElement) {
            el.hidden = !workspaceLayout.leftCollapsed;
        }
    });
    document.querySelectorAll('[data-restore-right]').forEach((el) => {
        if (el instanceof HTMLElement) {
            el.hidden = !workspaceLayout.rightCollapsed;
        }
    });
    document.querySelectorAll('[data-toggle-left]').forEach((el) => {
        el.setAttribute('aria-expanded', workspaceLayout.leftCollapsed ? 'false' : 'true');
    });
    document.querySelectorAll('[data-toggle-right]').forEach((el) => {
        el.setAttribute('aria-expanded', workspaceLayout.rightCollapsed ? 'false' : 'true');
    });

    const leftResizer = document.querySelector('[data-resizer="left"]');
    if (leftResizer) {
        leftResizer.setAttribute('aria-valuenow', String(workspaceLayout.leftCollapsed ? 0 : Math.round(clampedLeft)));
        leftResizer.setAttribute('aria-valuemax', String(Math.round(bounds.maxLeft)));
    }
    const rightResizer = document.querySelector('[data-resizer="right"]');
    if (rightResizer) {
        rightResizer.setAttribute('aria-valuenow', String(workspaceLayout.rightCollapsed ? 0 : Math.round(clampedRight)));
        rightResizer.setAttribute('aria-valuemax', String(Math.round(bounds.maxRight)));
    }
}

applyWorkspaceLayout();

document.addEventListener('DOMContentLoaded', () => {
    try {
        const storedTheme = window.localStorage.getItem(THEME_STORAGE_KEY);
        if ((storedTheme === 'light' || storedTheme === 'dark') && !document.cookie.includes('adda_theme=')) {
            document.documentElement.dataset.theme = storedTheme;
        }
    } catch (_) {}
    updateThemeLabels(document.documentElement.dataset.theme || 'dark');
    applyWorkspaceLayout();
    window.requestAnimationFrame(() => {
        window.requestAnimationFrame(() => {
            document.body?.classList.add('adda-transitions-ready');
        });
    });
});

window.addEventListener('resize', () => {
    applyWorkspaceLayout();
});

function closeDrawer() {
    const sidebar = document.getElementById('adda-left-sidebar');
    const backdrop = document.getElementById('adda-drawer-backdrop');
    if (sidebar) {
        sidebar.classList.remove('is-open');
    }
    if (backdrop) {
        backdrop.classList.remove('is-open');
    }
    document.querySelectorAll('[data-drawer-toggle]').forEach((btn) => {
        btn.setAttribute('aria-expanded', 'false');
    });
}

function closeLightbox() {
    const modal = document.getElementById('adda-lightbox');
    const img = document.getElementById('adda-lightbox-img');
    if (modal) {
        modal.hidden = true;
    }
    if (img instanceof HTMLImageElement) {
        img.src = '';
        img.alt = '';
    }
}

document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement)) {
        return;
    }

    const confirmMessage = form.dataset.confirm;
    if (confirmMessage && !window.confirm(confirmMessage)) {
        event.preventDefault();
        return;
    }

    const submitButtons = form.querySelectorAll('button[type="submit"]');
    submitButtons.forEach((button) => {
        if (button instanceof HTMLButtonElement && !button.disabled) {
            button.dataset.originalText = button.textContent ?? '';
            button.disabled = true;
            const loadingText = button.dataset.loadingText;
            if (loadingText) {
                button.textContent = loadingText;
            }
        }
    });

    const hasUploadFiles = Array.from(form.querySelectorAll('input[type="file"]'))
        .some((input) => input instanceof HTMLInputElement && input.files && input.files.length > 0);
    if (hasUploadFiles) {
        const cancelBtn = form.querySelector('[data-upload-cancel]');
        if (cancelBtn instanceof HTMLButtonElement) {
            cancelBtn.hidden = false;
        }
    }
});

document.addEventListener('change', (event) => {
    const input = event.target;
    if (!(input instanceof HTMLInputElement) || input.type !== 'file') {
        return;
    }

    const targetId = input.dataset.imagePreview;
    const preview = targetId ? document.getElementById(targetId) : null;
    if (preview instanceof HTMLImageElement && input.files && input.files[0]) {
        const file = input.files[0];
        if (file.type.startsWith('image/')) {
            const reader = new FileReader();
            reader.onload = (e) => {
                if (typeof e.target?.result === 'string') {
                    preview.src = e.target.result;
                    preview.hidden = false;
                }
            };
            reader.readAsDataURL(file);
        }
    }

    const root = input.closest('[data-media-upload-root]');
    if (root instanceof HTMLElement) {
        handleMediaSelection(root, input);
    }
});

const mediaSelectionStore = new WeakMap();

function formatBytes(bytes) {
    if (!Number.isFinite(bytes) || bytes <= 0) {
        return '0 KB';
    }
    if (bytes >= 1024 * 1024) {
        return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
    }
    return `${Math.max(1, Math.round(bytes / 1024))} KB`;
}

function showUploadError(root, message) {
    const errEl = root.querySelector('[data-upload-error]');
    if (errEl instanceof HTMLElement) {
        errEl.textContent = message;
        errEl.hidden = !message;
    }
}

function syncInputFiles(input, files) {
    if (typeof DataTransfer === 'undefined') {
        return;
    }
    const dt = new DataTransfer();
    files.forEach((f) => dt.items.add(f));
    input.files = dt.files;
}

function renderMediaPreviews(root, input, files) {
    const list = root.querySelector('[data-media-preview-list]');
    if (!(list instanceof HTMLElement)) {
        return;
    }

    list.innerHTML = '';
    list.hidden = files.length === 0;

    files.forEach((file, index) => {
        const card = document.createElement('div');
        card.className = 'adda-media-preview-card';

        const objectUrl = URL.createObjectURL(file);
        if (file.type.startsWith('video/')) {
            const vid = document.createElement('video');
            vid.className = 'adda-media-preview-thumb';
            vid.src = objectUrl;
            vid.controls = true;
            vid.muted = true;
            vid.preload = 'metadata';
            card.appendChild(vid);
        } else {
            const img = document.createElement('img');
            img.className = 'adda-media-preview-thumb';
            img.src = objectUrl;
            img.alt = file.name;
            img.onload = () => URL.revokeObjectURL(objectUrl);
            card.appendChild(img);
        }

        const meta = document.createElement('div');
        meta.className = 'adda-media-preview-meta';
        meta.textContent = `${file.name} (${formatBytes(file.size)})`;
        card.appendChild(meta);

        const removeBtn = document.createElement('button');
        removeBtn.type = 'button';
        removeBtn.className = 'adda-media-remove-btn';
        removeBtn.textContent = '×';
        removeBtn.setAttribute('aria-label', `Remove ${file.name}`);
        removeBtn.addEventListener('click', () => {
            const current = mediaSelectionStore.get(input) || [];
            const next = current.filter((_, i) => i !== index);
            mediaSelectionStore.set(input, next);
            syncInputFiles(input, next);
            showUploadError(root, '');
            renderMediaPreviews(root, input, next);
        });
        card.appendChild(removeBtn);

        list.appendChild(card);
    });
}

function handleMediaSelection(root, input) {
    const incoming = Array.from(input.files || []);
    if (incoming.length === 0) {
        return;
    }

    const existing = mediaSelectionStore.get(input) || [];
    const maxImages = Number(root.dataset.maxImages || '4');
    const maxVideo = Number(root.dataset.maxVideo || '1');
    const maxImageBytes = Number(root.dataset.maxImageKb || '5120') * 1024;
    const maxVideoBytes = Number(root.dataset.maxVideoKb || '51200') * 1024;
    const existingRemovedCount = root.closest('form')
        ? root.closest('form').querySelectorAll('input[name="remove_media[]"]:checked').length
        : 0;
    const keptExistingImages = Math.max(0, Number(root.dataset.existingImages || '0') - existingRemovedCount);
    const keptExistingVideos = Math.max(0, Number(root.dataset.existingVideos || '0') - existingRemovedCount);

    const imageExts = ['.jpg', '.jpeg', '.png', '.webp'];
    const videoExts = ['.mp4', '.webm', '.mov'];

    const merged = [...existing];
    let errorMessage = '';

    for (const file of incoming) {
        const lower = file.name.toLowerCase();
        const isImage = file.type.startsWith('image/') || imageExts.some((ext) => lower.endsWith(ext));
        const isVideo = file.type.startsWith('video/') || videoExts.some((ext) => lower.endsWith(ext));

        if (!isImage && !isVideo) {
            errorMessage = `Unsupported file "${file.name}". Allowed images: JPG, PNG, WEBP. Videos: MP4, WEBM, MOV.`;
            continue;
        }

        const currentHasImages = merged.some((f) => f.type.startsWith('image/') || imageExts.some((ext) => f.name.toLowerCase().endsWith(ext))) || keptExistingImages > 0;
        const currentHasVideo = merged.some((f) => f.type.startsWith('video/') || videoExts.some((ext) => f.name.toLowerCase().endsWith(ext))) || keptExistingVideos > 0;

        if ((isImage && currentHasVideo) || (isVideo && currentHasImages)) {
            errorMessage = 'You cannot mix images and videos in the same submission.';
            continue;
        }

        if (isImage && file.size > maxImageBytes) {
            errorMessage = `"${file.name}" exceeds the ${Math.round(maxImageBytes / (1024 * 1024))} MB image size limit.`;
            continue;
        }

        if (isVideo && file.size > maxVideoBytes) {
            errorMessage = `"${file.name}" exceeds the ${Math.round(maxVideoBytes / (1024 * 1024))} MB video size limit.`;
            continue;
        }

        if (isImage && (merged.length + keptExistingImages) >= maxImages) {
            errorMessage = `You can attach up to ${maxImages} images per post.`;
            continue;
        }

        if (isVideo && (merged.length + keptExistingVideos) >= maxVideo) {
            errorMessage = `You can attach up to ${maxVideo} video per post.`;
            continue;
        }

        merged.push(file);
    }

    mediaSelectionStore.set(input, merged);
    syncInputFiles(input, merged);
    showUploadError(root, errorMessage);
    renderMediaPreviews(root, input, merged);
}

document.addEventListener('click', (event) => {
    const target = event.target;
    if (!(target instanceof Element)) {
        return;
    }

    const uploadCancelBtn = target.closest('[data-upload-cancel]');
    if (uploadCancelBtn instanceof HTMLButtonElement) {
        if (typeof window.stop === 'function') {
            window.stop();
        }
        uploadCancelBtn.hidden = true;
        const form = uploadCancelBtn.closest('form');
        if (form) {
            form.querySelectorAll('button[type="submit"]').forEach((btn) => {
                if (btn instanceof HTMLButtonElement) {
                    btn.disabled = false;
                    if (btn.dataset.originalText) {
                        btn.textContent = btn.dataset.originalText;
                    }
                }
            });
        }
        return;
    }

    const toggleButton = target.closest('[data-toggle-password]');
    if (toggleButton instanceof HTMLButtonElement) {
        const inputId = toggleButton.dataset.togglePassword;
        const input = inputId ? document.getElementById(inputId) : null;
        if (input instanceof HTMLInputElement) {
            const nextIsText = input.type === 'password';
            input.type = nextIsText ? 'text' : 'password';
            toggleButton.setAttribute('aria-pressed', nextIsText ? 'true' : 'false');
            toggleButton.textContent = nextIsText ? 'Hide' : 'Show';
        }
        return;
    }

    const themeBtn = target.closest('[data-theme-toggle]');
    if (themeBtn) {
        const html = document.documentElement;
        const currentEffective = getEffectiveTheme(html.dataset.theme || 'dark');
        const next = currentEffective === 'light' ? 'dark' : 'light';
        html.dataset.theme = next;
        updateThemeLabels(next);
        try {
            window.localStorage.setItem(THEME_STORAGE_KEY, next);
        } catch (_) {}

        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
        if (csrf) {
            fetch('/theme', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                },
                body: JSON.stringify({ theme: next }),
                keepalive: true,
            }).catch(() => {});
        }
        return;
    }

    const drawerBtn = target.closest('[data-drawer-toggle]');
    if (drawerBtn) {
        const sidebar = document.getElementById('adda-left-sidebar');
        const backdrop = document.getElementById('adda-drawer-backdrop');
        if (sidebar) {
            const open = sidebar.classList.toggle('is-open');
            if (backdrop) {
                backdrop.classList.toggle('is-open', open);
            }
            drawerBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
        }
        return;
    }

    if (target.closest('[data-drawer-close]')) {
        closeDrawer();
        return;
    }

    const collapseBtn = target.closest('[data-sidebar-collapse]');
    if (collapseBtn) {
        const nextExpanded = !(document.documentElement.dataset.tabletExpanded === 'true');
        document.documentElement.dataset.tabletExpanded = nextExpanded ? 'true' : 'false';
        document.body.classList.toggle('adda-sidebar-collapsed', nextExpanded);
        workspaceLayout.leftCollapsed = false;
        applyWorkspaceLayout();
        saveWorkspaceLayout();
        return;
    }

    const toggleLeftBtn = target.closest('[data-toggle-left]');
    if (toggleLeftBtn) {
        workspaceLayout.leftCollapsed = !workspaceLayout.leftCollapsed;
        if (!workspaceLayout.leftCollapsed && workspaceLayout.leftWidth < LAYOUT_DEFAULTS.leftMin) {
            workspaceLayout.leftWidth = LAYOUT_DEFAULTS.leftWidth;
        }
        applyWorkspaceLayout();
        saveWorkspaceLayout();
        return;
    }

    const toggleRightBtn = target.closest('[data-toggle-right]');
    if (toggleRightBtn) {
        workspaceLayout.rightCollapsed = !workspaceLayout.rightCollapsed;
        if (!workspaceLayout.rightCollapsed && workspaceLayout.rightWidth < LAYOUT_DEFAULTS.rightMin) {
            workspaceLayout.rightWidth = LAYOUT_DEFAULTS.rightWidth;
        }
        applyWorkspaceLayout();
        saveWorkspaceLayout();
        return;
    }

    const lightboxTrigger = target.closest('[data-lightbox-src]');
    if (lightboxTrigger instanceof HTMLElement) {
        const modal = document.getElementById('adda-lightbox');
        const img = document.getElementById('adda-lightbox-img');
        const src = lightboxTrigger.dataset.lightboxSrc;
        if (modal && img instanceof HTMLImageElement && src) {
            img.src = src;
            img.alt = lightboxTrigger.dataset.lightboxAlt || 'Attached image';
            modal.hidden = false;
        }
        return;
    }

    if (target.closest('[data-lightbox-close]') || target.id === 'adda-lightbox') {
        closeLightbox();
        return;
    }

    const copyBtn = target.closest('[data-copy-link]');
    if (copyBtn instanceof HTMLElement) {
        const link = copyBtn.dataset.copyLink;
        if (link && navigator.clipboard) {
            navigator.clipboard.writeText(link).then(() => {
                const orig = copyBtn.textContent;
                copyBtn.textContent = 'Copied';
                setTimeout(() => {
                    copyBtn.textContent = orig;
                }, 1500);
            }).catch(() => {});
        }
        return;
    }

    const quoteBtn = target.closest('[data-quote-post-id]');
    if (quoteBtn instanceof HTMLElement) {
        const quoteInput = document.getElementById('composer-quoted-post-id');
        const quoteBanner = document.getElementById('composer-quote-banner');
        const quoteLabel = document.getElementById('composer-quote-label');
        const composerBody = document.getElementById('composer-body');
        if (quoteInput instanceof HTMLInputElement) {
            quoteInput.value = quoteBtn.dataset.quotePostId || '';
        }
        if (quoteBanner && quoteLabel) {
            quoteLabel.textContent = quoteBtn.dataset.quoteAuthor || 'Post';
            quoteBanner.hidden = false;
        }
        if (composerBody instanceof HTMLTextAreaElement) {
            composerBody.focus();
            composerBody.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    }
});

document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
        closeDrawer();
        closeLightbox();
        return;
    }

    const target = event.target;
    if (!(target instanceof HTMLElement)) {
        return;
    }

    const side = target.dataset.resizer;
    if (side !== 'left' && side !== 'right') {
        return;
    }

    const step = event.shiftKey ? 48 : 16;
    const bounds = getViewportBounds();

    if (event.key === 'Enter' || event.key === ' ') {
        event.preventDefault();
        if (side === 'left') {
            workspaceLayout.leftCollapsed = !workspaceLayout.leftCollapsed;
        } else {
            workspaceLayout.rightCollapsed = !workspaceLayout.rightCollapsed;
        }
        applyWorkspaceLayout();
        saveWorkspaceLayout();
        return;
    }

    if (event.key === 'Home') {
        event.preventDefault();
        if (side === 'left') {
            workspaceLayout.leftCollapsed = false;
            workspaceLayout.leftWidth = LAYOUT_DEFAULTS.leftWidth;
        } else {
            workspaceLayout.rightCollapsed = false;
            workspaceLayout.rightWidth = LAYOUT_DEFAULTS.rightWidth;
        }
        applyWorkspaceLayout();
        saveWorkspaceLayout();
        return;
    }

    if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
        event.preventDefault();
        const delta = event.key === 'ArrowRight' ? step : -step;
        if (side === 'left') {
            if (workspaceLayout.leftCollapsed && delta > 0) {
                workspaceLayout.leftCollapsed = false;
                workspaceLayout.leftWidth = LAYOUT_DEFAULTS.leftMin;
            } else {
                const candidate = workspaceLayout.leftWidth + delta;
                if (candidate < LAYOUT_DEFAULTS.leftSnapCollapse) {
                    workspaceLayout.leftCollapsed = true;
                } else {
                    workspaceLayout.leftCollapsed = false;
                    workspaceLayout.leftWidth = clampNumber(candidate, LAYOUT_DEFAULTS.leftMin, bounds.maxLeft);
                }
            }
        } else {
            const rightDelta = -delta;
            if (workspaceLayout.rightCollapsed && rightDelta > 0) {
                workspaceLayout.rightCollapsed = false;
                workspaceLayout.rightWidth = LAYOUT_DEFAULTS.rightMin;
            } else {
                const candidate = workspaceLayout.rightWidth + rightDelta;
                if (candidate < LAYOUT_DEFAULTS.rightSnapCollapse) {
                    workspaceLayout.rightCollapsed = true;
                } else {
                    workspaceLayout.rightCollapsed = false;
                    workspaceLayout.rightWidth = clampNumber(candidate, LAYOUT_DEFAULTS.rightMin, bounds.maxRight);
                }
            }
        }
        applyWorkspaceLayout();
        saveWorkspaceLayout();
    }
});

let activeDrag = null;

document.addEventListener('pointerdown', (event) => {
    const target = event.target;
    if (!(target instanceof HTMLElement)) {
        return;
    }
    const resizer = target.closest('[data-resizer]');
    if (!(resizer instanceof HTMLElement) || event.button !== 0) {
        return;
    }
    if (window.innerWidth <= 720) {
        return;
    }
    const side = resizer.dataset.resizer;
    const shell = document.getElementById('adda-workspace-shell');
    if (!shell || (side !== 'left' && side !== 'right')) {
        return;
    }

    event.preventDefault();
    if (typeof resizer.setPointerCapture === 'function') {
        try {
            resizer.setPointerCapture(event.pointerId);
        } catch (_) {}
    }

    resizer.classList.add('is-active');
    document.body.classList.add('adda-is-resizing');
    activeDrag = { side, resizer, shell, pointerId: event.pointerId };
});

document.addEventListener('pointermove', (event) => {
    if (!activeDrag) {
        return;
    }

    const rect = activeDrag.shell.getBoundingClientRect();
    const bounds = getViewportBounds();

    if (activeDrag.side === 'left') {
        const raw = Math.round(event.clientX - rect.left);
        if (bounds.isTablet) {
            if (raw < 44) {
                workspaceLayout.leftCollapsed = true;
            } else if (raw < 120) {
                workspaceLayout.leftCollapsed = false;
                document.documentElement.dataset.tabletExpanded = 'false';
                document.body.classList.remove('adda-sidebar-collapsed');
            } else {
                workspaceLayout.leftCollapsed = false;
                document.documentElement.dataset.tabletExpanded = 'true';
                document.body.classList.add('adda-sidebar-collapsed');
                workspaceLayout.leftWidth = clampNumber(raw, 160, bounds.maxLeft);
            }
        } else if (raw < LAYOUT_DEFAULTS.leftSnapCollapse) {
            workspaceLayout.leftCollapsed = true;
        } else {
            workspaceLayout.leftCollapsed = false;
            workspaceLayout.leftWidth = clampNumber(raw, LAYOUT_DEFAULTS.leftMin, bounds.maxLeft);
        }
    } else if (activeDrag.side === 'right' && !bounds.isTablet) {
        const raw = Math.round(rect.right - event.clientX);
        if (raw < LAYOUT_DEFAULTS.rightSnapCollapse) {
            workspaceLayout.rightCollapsed = true;
        } else {
            workspaceLayout.rightCollapsed = false;
            workspaceLayout.rightWidth = clampNumber(raw, LAYOUT_DEFAULTS.rightMin, bounds.maxRight);
        }
    }

    applyWorkspaceLayout();
});

function finishDrag() {
    if (!activeDrag) {
        return;
    }
    activeDrag.resizer.classList.remove('is-active');
    document.body.classList.remove('adda-is-resizing');
    activeDrag = null;
    saveWorkspaceLayout();
}

document.addEventListener('pointerup', finishDrag);
document.addEventListener('pointercancel', finishDrag);

document.addEventListener('dblclick', (event) => {
    const target = event.target;
    if (!(target instanceof HTMLElement)) {
        return;
    }
    const resizer = target.closest('[data-resizer]');
    if (!(resizer instanceof HTMLElement)) {
        return;
    }
    if (resizer.dataset.resizer === 'left') {
        workspaceLayout.leftCollapsed = false;
        workspaceLayout.leftWidth = LAYOUT_DEFAULTS.leftWidth;
        if (window.innerWidth <= 1100 && window.innerWidth > 720) {
            document.documentElement.dataset.tabletExpanded = 'false';
            document.body.classList.remove('adda-sidebar-collapsed');
        }
    } else if (resizer.dataset.resizer === 'right') {
        workspaceLayout.rightCollapsed = false;
        workspaceLayout.rightWidth = LAYOUT_DEFAULTS.rightWidth;
    }
    applyWorkspaceLayout();
    saveWorkspaceLayout();
});
