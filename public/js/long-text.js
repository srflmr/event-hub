// Clamps long text and shows the toggle only when the text is longer than the
// limit. The limit and the line wrapping change with the width, so the check
// runs again after a resize while the text is collapsed.
document.querySelectorAll('[data-long-text]').forEach((box) => {
    const body = box.querySelector('.eh-long-text-body');
    const toggle = box.querySelector('.eh-long-text-toggle');
    const label = toggle.querySelector('span');
    const icon = toggle.querySelector('.bi');
    let frame = 0;

    const measure = () => {
        if (toggle.getAttribute('aria-expanded') === 'true') {
            return;
        }

        box.classList.add('eh-long-text-clamped');
        toggle.hidden = body.scrollHeight <= body.clientHeight + 1;
    };

    toggle.addEventListener('click', () => {
        const expanded = toggle.getAttribute('aria-expanded') === 'true';

        toggle.setAttribute('aria-expanded', String(!expanded));
        box.classList.toggle('eh-long-text-clamped', expanded);
        label.textContent = expanded ? 'Tampilkan semua' : 'Tampilkan lebih sedikit';
        icon.classList.toggle('bi-chevron-down', expanded);
        icon.classList.toggle('bi-chevron-up', !expanded);

        // After collapsing a long text the button may be far above the screen
        if (expanded) {
            toggle.scrollIntoView({ block: 'nearest' });
        }
    });

    window.addEventListener('resize', () => {
        cancelAnimationFrame(frame);
        frame = requestAnimationFrame(measure);
    });

    measure();
});
