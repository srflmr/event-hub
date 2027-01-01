// Show the limits for students only when the event is open to students.
// Without JavaScript they stay visible and the server ignores them for
// every other choice.
(function () {
    'use strict';

    const limits = document.getElementById('audience-limits');
    const choices = document.querySelectorAll('input[name="audience"]');

    if (!limits) {
        return;
    }

    function update() {
        const chosen = document.querySelector('input[name="audience"]:checked');

        limits.hidden = chosen === null || chosen.value !== 'students';
    }

    choices.forEach(function (choice) {
        choice.addEventListener('change', update);
    });
    update();
})();
