// Show only the form group of the participant type taken from the email
// domain. Uses the same rule as User::participantTypeFromEmail(). Without
// JavaScript all groups stay visible and the server ignores the others.
(function () {
    'use strict';

    const email = document.getElementById('email');
    const groups = document.querySelectorAll('[data-participant-type]');

    if (!email || groups.length === 0) {
        return;
    }

    function participantType(value) {
        const domain = value.trim().toLowerCase().split('@').pop();

        if (domain === 'student.dummyuniversity.ac.id') {
            return 'student';
        }

        if (domain === 'dummyuniversity.ac.id') {
            return 'staff';
        }

        return 'public';
    }

    // An address counts as typed once it has a name, "@" and a domain with a dot.
    function isComplete(value) {
        return /^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(value.trim());
    }

    function show(type) {
        groups.forEach(function (group) {
            group.hidden = group.dataset.participantType !== type;
        });
    }

    // While typing, show only the campus groups, so the public group does not
    // flash before a campus domain is finished.
    email.addEventListener('input', function () {
        const type = isComplete(email.value) ? participantType(email.value) : null;

        show(type === 'public' ? null : type);
    });

    // When the field is left, or the page reloads with old input, show the
    // group of any complete address, including a public one.
    function showForCompleteEmail() {
        show(isComplete(email.value) ? participantType(email.value) : null);
    }

    email.addEventListener('change', showForCompleteEmail);
    showForCompleteEmail();
})();
