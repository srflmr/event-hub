// Shows the chosen file name and size in the upload area (the "Terisi" state in the mockup).
document.querySelectorAll('.eh-upload-input').forEach((input) => {
    const area = input.closest('.eh-upload');
    const text = area.querySelector('.eh-upload-text');
    const icon = area.querySelector('.bi');

    input.addEventListener('change', () => {
        const file = input.files[0];

        if (!file) {
            text.textContent = text.dataset.default;
            icon.className = 'bi bi-upload';
            return;
        }

        const size = (file.size / 1024 / 1024).toLocaleString('id-ID', { maximumFractionDigits: 1 });
        text.textContent = `${file.name} (${size} MB)`;
        icon.className = 'bi bi-image';
    });
});
