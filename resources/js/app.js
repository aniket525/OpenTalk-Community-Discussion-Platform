import './bootstrap';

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
