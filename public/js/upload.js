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

        text.textContent = `${file.name} (${formatSize(file.size)})`;
        icon.className = 'bi bi-image';
    });
});

// Small files read better in KB: 8 KB instead of 0 MB.
function formatSize(bytes) {
    const mb = bytes / 1024 / 1024;

    if (mb < 1) {
        return `${Math.max(1, Math.round(bytes / 1024)).toLocaleString('id-ID')} KB`;
    }

    return `${mb.toLocaleString('id-ID', { maximumFractionDigits: 1 })} MB`;
}
