// Show only the form group of the participant type taken from the email
// domain. Uses the same rule as RegisterRequest::participantType(). Without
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

    function showMatchingGroup() {
        const type = participantType(email.value);

        groups.forEach(function (group) {
            group.hidden = group.dataset.participantType !== type;
        });
    }

    email.addEventListener('input', showMatchingGroup);
    showMatchingGroup();
})();
