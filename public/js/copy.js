// Copies the value of a field. The button stays hidden when the browser cannot
// copy, such as on a page without HTTPS. The field can still be selected.
document.querySelectorAll('[data-copy]').forEach((button) => {
    const field = document.querySelector(button.dataset.copy);
    const label = button.querySelector('span');

    field.addEventListener('focus', () => field.select());
    button.hidden = !navigator.clipboard;

    button.addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(field.value);
            label.textContent = 'Disalin';
        } catch {
            field.focus();
        }
    });
});
