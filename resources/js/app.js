import './bootstrap';

(() => {
    try {
        const match = document.cookie.match(/(?:^|; )adda_theme=([^;]+)/);
        const cookieTheme = match ? decodeURIComponent(match[1]) : null;
        if (cookieTheme === 'light' || cookieTheme === 'dark' || cookieTheme === 'system') {
            document.documentElement.dataset.theme = cookieTheme;
        }
    } catch (_) {}
})();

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
});

document.addEventListener('click', (event) => {
    const target = event.target;
    if (!(target instanceof Element)) {
        return;
    }

    const toggleButton = target.closest('[data-toggle-password]');
    if (!(toggleButton instanceof HTMLButtonElement)) {
        return;
    }

    const inputId = toggleButton.dataset.togglePassword;
    const input = inputId ? document.getElementById(inputId) : null;
    if (!(input instanceof HTMLInputElement)) {
        return;
    }

    const nextIsText = input.type === 'password';
    input.type = nextIsText ? 'text' : 'password';
    toggleButton.setAttribute('aria-pressed', nextIsText ? 'true' : 'false');
    toggleButton.textContent = nextIsText ? 'Hide' : 'Show';
});

document.addEventListener('change', (event) => {
    const input = event.target;
    if (!(input instanceof HTMLInputElement) || input.type !== 'file') {
        return;
    }

    const targetId = input.dataset.imagePreview;
    const preview = targetId ? document.getElementById(targetId) : null;
    if (!(preview instanceof HTMLImageElement) || !input.files || !input.files[0]) {
        return;
    }

    const file = input.files[0];
    if (!file.type.startsWith('image/')) {
        return;
    }

    const reader = new FileReader();
    reader.onload = (e) => {
        if (typeof e.target?.result === 'string') {
            preview.src = e.target.result;
            preview.hidden = false;
        }
    };
    reader.readAsDataURL(file);
});

document.addEventListener('click', (event) => {
    const target = event.target;
    if (!(target instanceof Element)) {
        return;
    }

    const themeBtn = target.closest('[data-theme-toggle]');
    if (themeBtn) {
        const html = document.documentElement;
        const next = html.dataset.theme === 'light' ? 'dark' : 'light';
        html.dataset.theme = next;
        document.cookie = `adda_theme=${next}; path=/; max-age=31536000; SameSite=Lax`;
        return;
    }

    const drawerBtn = target.closest('[data-drawer-toggle]');
    if (drawerBtn) {
        const sidebar = document.getElementById('adda-left-sidebar');
        if (sidebar) {
            const open = sidebar.classList.toggle('is-open');
            drawerBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
        }
        return;
    }

    const collapseBtn = target.closest('[data-sidebar-collapse]');
    if (collapseBtn) {
        document.body.classList.toggle('adda-sidebar-collapsed');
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
