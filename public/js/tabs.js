// Brings the current tab into view when the tab row is wider than the screen,
// so the active tab is visible without scrolling the row by hand.
document.querySelectorAll('.eh-tabs').forEach((tabs) => {
    const active = tabs.querySelector('[aria-current="page"]');

    if (!active || tabs.scrollWidth <= tabs.clientWidth) {
        return;
    }

    const left = active.getBoundingClientRect().left - tabs.getBoundingClientRect().left + tabs.scrollLeft;

    tabs.scrollLeft = left - (tabs.clientWidth - active.offsetWidth) / 2;
});

// On phones a select replaces the tab row, and picking a section opens it.
// Without JavaScript the Buka button sends the form to the server instead.
document.querySelectorAll('[data-section-picker]').forEach((select) => {
    select.addEventListener('change', () => {
        window.location.assign(select.selectedOptions[0].dataset.url);
    });
});

// A page restored from the back-forward cache keeps the section picked before
// leaving, so show the current section again.
window.addEventListener('pageshow', (event) => {
    if (!event.persisted) {
        return;
    }

    document.querySelectorAll('[data-section-picker]').forEach((select) => {
        select.selectedIndex = [...select.options].findIndex((option) => option.defaultSelected);
    });
});
