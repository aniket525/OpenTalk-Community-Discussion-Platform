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

    if (form.hasAttribute('data-comment-vote-form')) {
        event.preventDefault();
        handleCommentVoteSubmit(form, event.submitter);
        return;
    }

    if (form.hasAttribute('data-comment-ajax-form')) {
        event.preventDefault();
        handleCommentAjaxSubmit(form);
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
        return;
    }

    const postReplyToggleBtn = target.closest('[data-post-reply-toggle]');
    if (postReplyToggleBtn instanceof HTMLButtonElement) {
        const postId = postReplyToggleBtn.dataset.postReplyToggle;
        const username = postReplyToggleBtn.dataset.replyUsername || '';
        const panel = postId ? document.getElementById(`post-reply-panel-${postId}`) : null;
        if (panel instanceof HTMLElement) {
            const banner = panel.querySelector('[data-post-reply-banner]');
            const targetLabel = panel.querySelector('[data-reply-target]');
            const bodyInput = panel.querySelector('input[name="body"], textarea[name="body"]');
            if (targetLabel && username) {
                targetLabel.textContent = `@${username}`;
            }
            if (banner instanceof HTMLElement) {
                banner.hidden = false;
            }
            panel.classList.add('is-replying-active');
            postReplyToggleBtn.setAttribute('aria-expanded', 'true');
            panel.scrollIntoView({ behavior: 'smooth', block: 'center' });
            insertMentionIntoField(bodyInput, username);
        }
        return;
    }

    const postReplyCancelBtn = target.closest('[data-post-reply-cancel]');
    if (postReplyCancelBtn instanceof HTMLButtonElement) {
        const postId = postReplyCancelBtn.dataset.postReplyCancel;
        const panel = postId ? document.getElementById(`post-reply-panel-${postId}`) : null;
        const toggleBtn = postId ? document.querySelector(`[data-post-reply-toggle="${postId}"]`) : null;
        if (panel instanceof HTMLElement) {
            clearAutoMentionIfUnmodified(panel.querySelector('input[name="body"], textarea[name="body"]'));
            const banner = panel.querySelector('[data-post-reply-banner]');
            const errEl = panel.querySelector('[data-comment-error]');
            if (banner instanceof HTMLElement) {
                banner.hidden = true;
            }
            if (errEl instanceof HTMLElement) {
                errEl.hidden = true;
                errEl.textContent = '';
            }
            panel.classList.remove('is-replying-active');
        }
        if (toggleBtn instanceof HTMLButtonElement) {
            toggleBtn.setAttribute('aria-expanded', 'false');
            toggleBtn.focus();
        }
        return;
    }

    const replyToggleBtn = target.closest('[data-comment-reply-toggle]');
    if (replyToggleBtn instanceof HTMLButtonElement) {
        const commentId = replyToggleBtn.dataset.commentReplyToggle;
        const username = replyToggleBtn.dataset.replyUsername || '';
        const panel = commentId ? document.getElementById(`comment-reply-panel-${commentId}`) : null;
        if (panel instanceof HTMLElement) {
            const nextHidden = !panel.hidden;
            panel.hidden = nextHidden;
            replyToggleBtn.setAttribute('aria-expanded', nextHidden ? 'false' : 'true');
            if (!nextHidden) {
                const errEl = panel.querySelector('[data-comment-error]');
                if (errEl instanceof HTMLElement) {
                    errEl.hidden = true;
                    errEl.textContent = '';
                }
                const textarea = panel.querySelector('textarea[name="body"]');
                insertMentionIntoField(textarea, username);
            } else {
                clearAutoMentionIfUnmodified(panel.querySelector('textarea[name="body"]'));
            }
        }
        return;
    }

    const discussionRepliesBtn = target.closest('[data-discussion-replies-toggle]');
    if (discussionRepliesBtn instanceof HTMLButtonElement) {
        const postId = discussionRepliesBtn.dataset.discussionRepliesToggle;
        const container = postId ? document.getElementById(`post-comments-${postId}`) : null;
        if (container instanceof HTMLElement) {
            const expanded = container.hidden;
            const count = Number(discussionRepliesBtn.dataset.repliesCount || 0);
            setRepliesToggleState(discussionRepliesBtn, container, expanded, count);
        }
        return;
    }

    const commentRepliesBtn = target.closest('[data-comment-replies-toggle]');
    if (commentRepliesBtn instanceof HTMLButtonElement) {
        const commentId = commentRepliesBtn.dataset.commentRepliesToggle;
        const container = commentId ? document.getElementById(`comment-replies-${commentId}`) : null;
        if (container instanceof HTMLElement) {
            const expanded = container.hidden;
            const count = Number(commentRepliesBtn.dataset.repliesCount || 0);
            setRepliesToggleState(commentRepliesBtn, container, expanded, count);
        }
        return;
    }

    const replyCancelBtn = target.closest('[data-comment-reply-cancel]');
    if (replyCancelBtn instanceof HTMLButtonElement) {
        const commentId = replyCancelBtn.dataset.commentReplyCancel;
        const panel = commentId ? document.getElementById(`comment-reply-panel-${commentId}`) : null;
        const toggleBtn = commentId ? document.querySelector(`[data-comment-reply-toggle="${commentId}"]`) : null;
        if (panel instanceof HTMLElement) {
            clearAutoMentionIfUnmodified(panel.querySelector('textarea[name="body"]'));
            panel.hidden = true;
            const errEl = panel.querySelector('[data-comment-error]');
            if (errEl instanceof HTMLElement) {
                errEl.hidden = true;
                errEl.textContent = '';
            }
        }
        if (toggleBtn instanceof HTMLButtonElement) {
            toggleBtn.setAttribute('aria-expanded', 'false');
            toggleBtn.focus();
        }
    }
});

function insertMentionIntoField(field, username) {
    if (!(field instanceof HTMLInputElement || field instanceof HTMLTextAreaElement)) {
        return;
    }

    const cleanHandle = (username || '').replace(/^@+/, '').trim();
    if (cleanHandle === '') {
        field.focus();
        return;
    }

    const mention = `@${cleanHandle}`;
    const escaped = cleanHandle.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    const alreadyPresent = new RegExp(`(?:^|\\s)@${escaped}(?:\\b|\\s|$)`, 'i').test(field.value);

    if (!alreadyPresent) {
        const current = field.value;
        if (current.trim() === '') {
            field.value = `${mention} `;
        } else {
            field.value = `${mention} ${current.replace(/^\s+/, '')}`;
        }
        field.dataset.autoMention = mention;
    }

    field.focus();
    const len = field.value.length;
    if (typeof field.setSelectionRange === 'function') {
        field.setSelectionRange(len, len);
    }
}

function clearAutoMentionIfUnmodified(field) {
    if (!(field instanceof HTMLInputElement || field instanceof HTMLTextAreaElement)) {
        return;
    }

    const autoMention = (field.dataset.autoMention || '').trim();
    if (autoMention === '') {
        return;
    }

    if (field.value.trim() === autoMention) {
        field.value = '';
    }
    delete field.dataset.autoMention;
}

async function handleCommentAjaxSubmit(form) {
    if (form.dataset.submitting === 'true') {
        return;
    }

    const submitBtn = form.querySelector('button[type="submit"]');
    const bodyField = form.querySelector('[name="body"]');
    const errorEl = form.querySelector('[data-comment-error]');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    if (errorEl instanceof HTMLElement) {
        errorEl.hidden = true;
        errorEl.textContent = '';
    }

    form.dataset.submitting = 'true';
    if (submitBtn instanceof HTMLButtonElement) {
        submitBtn.dataset.originalText = submitBtn.textContent ?? '';
        submitBtn.disabled = true;
        if (submitBtn.dataset.loadingText) {
            submitBtn.textContent = submitBtn.dataset.loadingText;
        }
    }

    try {
        const response = await fetch(form.action, {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrf,
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: new FormData(form),
        });

        const payload = await response.json().catch(() => ({}));

        if (!response.ok) {
            const firstErr = payload?.errors
                ? Object.values(payload.errors).flat()[0]
                : (payload?.message || 'Unable to post reply.');
            if (errorEl instanceof HTMLElement) {
                errorEl.textContent = String(firstErr);
                errorEl.hidden = false;
            }
            return;
        }

        const containerId = form.dataset.targetContainer;
        const container = containerId ? document.getElementById(containerId) : null;
        if (container instanceof HTMLElement && typeof payload.html === 'string') {
            container.hidden = false;
            container.insertAdjacentHTML('beforeend', payload.html);
        }

        const postId = payload?.post_id;
        const postCommentsCount = typeof payload?.post_comments_count === 'number' ? payload.post_comments_count : null;
        if (postId && postCommentsCount !== null) {
            document.querySelectorAll(`[data-post-reply-count="${postId}"]`).forEach((el) => {
                el.textContent = String(postCommentsCount);
            });

            const discussionBar = document.querySelector(`[data-discussion-replies-bar="${postId}"]`);
            if (discussionBar instanceof HTMLElement) {
                discussionBar.hidden = postCommentsCount <= 0;
            }

            const discussionBtn = document.querySelector(`[data-discussion-replies-toggle="${postId}"]`);
            const postCommentsEl = document.getElementById(`post-comments-${postId}`);
            if (discussionBtn instanceof HTMLButtonElement && postCommentsEl instanceof HTMLElement) {
                setRepliesToggleState(discussionBtn, postCommentsEl, true, postCommentsCount);
            }

            const postArticle = document.getElementById(`post-${postId}`);
            if (postArticle?.classList.contains('adda-post--opening')) {
                const summaryEl = document.querySelector('[data-thread-replies-summary]');
                if (summaryEl instanceof HTMLElement) {
                    const currentSummaryCount = Number.parseInt(summaryEl.textContent || '0', 10);
                    if (!Number.isNaN(currentSummaryCount)) {
                        const nextTotal = currentSummaryCount + 1;
                        summaryEl.textContent = `${nextTotal} ${nextTotal === 1 ? 'reply' : 'replies'}`;
                    }
                }
            }
        }

        const parentId = payload?.parent_id;
        const parentRepliesCount = typeof payload?.parent_replies_count === 'number' ? payload.parent_replies_count : null;
        if (parentId && parentRepliesCount !== null) {
            document.querySelectorAll(`[data-comment-reply-count="${parentId}"]`).forEach((el) => {
                el.textContent = String(parentRepliesCount);
            });

            const commentRepliesBtn = document.querySelector(`[data-comment-replies-toggle="${parentId}"]`);
            const commentRepliesEl = document.getElementById(`comment-replies-${parentId}`);
            if (commentRepliesBtn instanceof HTMLButtonElement && commentRepliesEl instanceof HTMLElement) {
                setRepliesToggleState(commentRepliesBtn, commentRepliesEl, true, parentRepliesCount);
            }
        }

        if (bodyField instanceof HTMLInputElement || bodyField instanceof HTMLTextAreaElement) {
            bodyField.value = '';
            delete bodyField.dataset.autoMention;
        }

        const postPanel = form.closest('.adda-post-composer-box');
        if (postPanel instanceof HTMLElement) {
            const banner = postPanel.querySelector('[data-post-reply-banner]');
            if (banner instanceof HTMLElement) {
                banner.hidden = true;
            }
            postPanel.classList.remove('is-replying-active');
        }

        const panel = form.closest('.adda-comment-reply-panel');
        if (panel instanceof HTMLElement) {
            panel.hidden = true;
            const parentId = form.querySelector('input[name="parent_id"]')?.value;
            const toggleBtn = parentId ? document.querySelector(`[data-comment-reply-toggle="${parentId}"]`) : null;
            if (toggleBtn instanceof HTMLButtonElement) {
                toggleBtn.setAttribute('aria-expanded', 'false');
            }
        }
    } catch (_) {
        if (errorEl instanceof HTMLElement) {
            errorEl.textContent = 'Network error. Please try again.';
            errorEl.hidden = false;
        }
    } finally {
        form.dataset.submitting = 'false';
        if (submitBtn instanceof HTMLButtonElement) {
            submitBtn.disabled = false;
            if (submitBtn.dataset.originalText) {
                submitBtn.textContent = submitBtn.dataset.originalText;
            }
        }
    }
}

async function handleCommentVoteSubmit(form, submitter) {
    if (form.dataset.submitting === 'true') {
        return;
    }

    const voteType = submitter instanceof HTMLButtonElement ? Number(submitter.value) : 0;
    if (voteType !== 1 && voteType !== -1) {
        return;
    }

    const buttons = Array.from(form.querySelectorAll('button[data-vote-btn]'));
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    form.dataset.submitting = 'true';
    buttons.forEach((btn) => {
        btn.disabled = true;
    });

    try {
        const response = await fetch(form.action, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrf,
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({ vote_type: voteType }),
        });

        if (!response.ok) {
            return;
        }

        const data = await response.json();
        const likesEl = form.querySelector('[data-likes-count]');
        const dislikesEl = form.querySelector('[data-dislikes-count]');
        const likeBtn = form.querySelector('[data-vote-btn="1"]');
        const dislikeBtn = form.querySelector('[data-vote-btn="-1"]');

        if (likesEl && typeof data.likes_count === 'number') {
            likesEl.textContent = String(data.likes_count);
        }
        if (dislikesEl && typeof data.dislikes_count === 'number') {
            dislikesEl.textContent = String(data.dislikes_count);
        }
        if (likeBtn instanceof HTMLButtonElement) {
            const active = data.user_vote === 1;
            likeBtn.classList.toggle('is-liked', active);
            likeBtn.setAttribute('aria-pressed', active ? 'true' : 'false');
        }
        if (dislikeBtn instanceof HTMLButtonElement) {
            const active = data.user_vote === -1;
            dislikeBtn.classList.toggle('is-disliked', active);
            dislikeBtn.setAttribute('aria-pressed', active ? 'true' : 'false');
        }
    } catch (_) {
        // Ignore transient failures gracefully
    } finally {
        form.dataset.submitting = 'false';
        buttons.forEach((btn) => {
            btn.disabled = false;
        });
    }
}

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

function setRepliesToggleState(button, container, expanded, count) {
    const safeCount = Math.max(0, Number(count) || 0);
    button.dataset.repliesCount = String(safeCount);
    button.hidden = safeCount <= 0;
    container.hidden = !expanded;
    button.setAttribute('aria-expanded', expanded ? 'true' : 'false');
    button.textContent = expanded ? `Hide replies (${safeCount})` : `Show replies (${safeCount})`;
}

function expandTargetCommentFromHash() {
    const hash = window.location.hash || '';
    if (!/^#comment-\d+$/.test(hash)) {
        return;
    }

    const targetComment = document.querySelector(hash);
    if (!(targetComment instanceof HTMLElement)) {
        return;
    }

    let cursor = targetComment.parentElement;
    while (cursor instanceof HTMLElement) {
        if (cursor.classList.contains('adda-comment-children')) {
            const commentId = cursor.id.replace('comment-replies-', '');
            const btn = document.querySelector(`[data-comment-replies-toggle="${commentId}"]`);
            if (btn instanceof HTMLButtonElement) {
                setRepliesToggleState(btn, cursor, true, Number(btn.dataset.repliesCount || 0));
            } else {
                cursor.hidden = false;
            }
        } else if (cursor.classList.contains('adda-comment-list')) {
            const postId = cursor.id.replace('post-comments-', '');
            const btn = document.querySelector(`[data-discussion-replies-toggle="${postId}"]`);
            if (btn instanceof HTMLButtonElement) {
                setRepliesToggleState(btn, cursor, true, Number(btn.dataset.repliesCount || 0));
            } else {
                cursor.hidden = false;
            }
        }
        cursor = cursor.parentElement;
    }

    targetComment.scrollIntoView({ behavior: 'smooth', block: 'center' });
}

document.addEventListener('DOMContentLoaded', expandTargetCommentFromHash);
window.addEventListener('hashchange', expandTargetCommentFromHash);
