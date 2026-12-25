// Puts a submit button into its busy state when a POST form is sent: the label
// stays, a spinner appears before it and the form cannot be sent a second time.
(function () {
    'use strict';

    const busyButton = 'form[method="POST" i] button[type="submit"].btn:not(.btn-link)';
    const spinner = '<span class="spinner-border spinner-border-sm" aria-hidden="true"></span>';

    document.addEventListener('submit', (event) => {
        const form = event.target;

        if (form.dataset.busy === 'true') {
            event.preventDefault();
            return;
        }

        const button = event.submitter;

        if (!button || !button.matches(busyButton)) {
            return;
        }

        form.dataset.busy = 'true';
        button.classList.add('eh-btn-busy');
        button.setAttribute('aria-disabled', 'true');
        button.insertAdjacentHTML('afterbegin', spinner);
    });

    // The browser may restore this page from its back-forward cache with the
    // busy state still on, so clear it when the page is shown again.
    window.addEventListener('pageshow', (event) => {
        if (!event.persisted) {
            return;
        }

        document.querySelectorAll('form[data-busy]').forEach((form) => {
            delete form.dataset.busy;
        });

        document.querySelectorAll('.eh-btn-busy').forEach((button) => {
            button.classList.remove('eh-btn-busy');
            button.removeAttribute('aria-disabled');
            button.querySelector('.spinner-border')?.remove();
        });
    });
})();
