// Show only the form group of the participant type taken from the email
// domain. Uses the same rule as User::participantTypeFromEmail(). Without
// JavaScript all groups stay visible and the server ignores the others.
(function () {
    'use strict';

    const email = document.getElementById('email');
    const groups = document.querySelectorAll('[data-participant-type]');
    const campusDomains = ['student.dummyuniversity.ac.id', 'dummyuniversity.ac.id'];

    if (!email || groups.length === 0) {
        return;
    }

    function domainOf(value) {
        return value.trim().toLowerCase().split('@').pop();
    }

    function participantType(value) {
        const domain = domainOf(value);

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

    // True while the domain could still become a campus domain.
    function mayBecomeCampus(value) {
        const domain = domainOf(value);

        return campusDomains.some(function (campusDomain) {
            return campusDomain !== domain && campusDomain.startsWith(domain);
        });
    }

    function show(type) {
        groups.forEach(function (group) {
            group.hidden = group.dataset.participantType !== type;
        });
    }

    // Show the group while typing, so it is in place before focus moves on.
    // A domain that may still become a campus domain shows nothing yet, so
    // the public group does not flash while a campus address is typed.
    function update() {
        if (!isComplete(email.value)) {
            show(null);

            return;
        }

        const type = participantType(email.value);

        show(type === 'public' && mayBecomeCampus(email.value) ? null : type);
    }

    email.addEventListener('input', update);
    update();
})();
