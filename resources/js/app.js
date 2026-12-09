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
