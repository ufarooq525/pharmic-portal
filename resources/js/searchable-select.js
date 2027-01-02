/*
 * Searchable dropdowns. Any <select> with more than a handful of choices becomes a search-as-you-type
 * list (Tom Select) the first time it is opened, by click, tap or keyboard. Doing it on first use keeps
 * long tables fast (a review page has a product dropdown on every line) and works for content swapped
 * in without a reload and for forms copied into the drawer. The real <select> stays in the form and
 * gets every change, so autosubmit, validation and form="…" keep working.
 *
 * Opt out with data-native; opt in a short list with data-search.
 */
import TomSelect from 'tom-select/base';
import dropdownInput from 'tom-select/plugins/dropdown_input/plugin.js';

TomSelect.define('dropdown_input', dropdownInput);

const MIN_OPTIONS = 7;
const live = new Set();

// Lists hung on <body> outlive a page swapped in without a reload: drop those whose select is gone.
function sweep() {
    live.forEach((ts) => {
        if (!ts.input.isConnected) {
            ts.dropdown?.remove();
            live.delete(ts);
        }
    });
}

function wants(select) {
    if (!(select instanceof HTMLSelectElement) || select.multiple || select.tomselect || select.disabled) return false;
    if (select.hasAttribute('data-native') || select.closest('[data-drawer-source]')) return false;
    return select.hasAttribute('data-search') || select.options.length >= MIN_OPTIONS;
}

function enhance(select) {
    sweep();
    // Keep the box exactly as wide as the plain dropdown it replaces, so nothing around it moves.
    const height = select.offsetHeight;
    const label = select.getAttribute('aria-label') || select.labels?.[0]?.firstChild?.textContent.trim();
    const empty = [...select.options].find((o) => o.value === '');
    const salesFilter = select.closest('.sales-filter');
    // Auto-sized native selects take their width from the longest option.
    // Preserve that width when Tom Select renders only the current value.
    const autoWidth = select.classList.contains('w-auto') && select.getBoundingClientRect().width;
    const ts = new TomSelect(select, {
        plugins: ['dropdown_input'],
        allowEmptyOption: true,
        maxOptions: null,
        create: false,
        closeAfterSelect: true,
        // Apply filter searches immediately so a queued refresh cannot reopen the menu after Escape.
        refreshThrottle: salesFilter || select.hasAttribute('data-search') ? 0 : 80,
        // Focus comes back to the box after a pick; don't pop the list open again.
        openOnFocus: false,
        placeholder: empty?.textContent.trim() || 'Choose…',
        searchField: ['text', 'optgroup'],
        lockOptgroupOrder: true,
        // Anchor filter menus to the field. Table menus still need to escape scrolling containers.
        dropdownParent: salesFilter || select.closest('#drawer') ? null : 'body',
        render: {
            no_results: () => '<div class="no-results">No match. Try fewer letters.</div>',
        },
        onDropdownOpen() {
            if (salesFilter) return;
            this.dropdown.style.minWidth = `${Math.min(Math.max(this.wrapper.offsetWidth, 260), window.innerWidth - 24)}px`;
            // A list wider than its box opens leftwards when it would run off the right edge of the window.
            requestAnimationFrame(() => {
                const box = this.dropdown.getBoundingClientRect();
                const over = box.right - (window.innerWidth - 12);
                if (over > 0 && this.dropdown.parentElement === document.body) {
                    this.dropdown.style.left = `${parseFloat(this.dropdown.style.left || box.left + window.scrollX) - over}px`;
                }
            });
        },
    });
    // Tom Select copies the select's classes (size, spacing) to its wrapper; the box itself is drawn by .ts-control.
    ts.wrapper.classList.remove('field');
    if (autoWidth) ts.wrapper.style.setProperty('--select-width', `${autoWidth}px`);
    if (height) ts.control.style.minHeight = `${height}px`;
    live.add(ts);
    const search = ts.dropdown.querySelector('.dropdown-input');
    if (search) {
        if (select.id === 'inv-account') {
            const label = document.getElementById('bill-to-label');
            if (label) {
                search.id = 'bill-to-search';
                label.htmlFor = search.id;
                search.setAttribute('aria-labelledby', label.id);
                ts.control.setAttribute('aria-labelledby', label.id);
                label.addEventListener('click', event => {
                    event.preventDefault();
                    ts.open();
                    search.focus();
                });
            }
        }
        const prompt = salesFilter && empty ? 'Search ' + empty.textContent.replace(/^All /, '') : label ? 'Search ' + label : 'Type to search';
        search.setAttribute('aria-label', prompt);
        search.placeholder = prompt;
        if (label && !ts.control.hasAttribute('aria-labelledby')) ts.control.setAttribute('aria-label', label);
        for (const attr of ['aria-describedby', 'aria-invalid']) {
            if (select.hasAttribute(attr)) ts.control.setAttribute(attr, select.getAttribute(attr));
        }
    }
    return ts;
}

// Once enhanced, a press on the box always opens the list, also right after a pick (the box keeps focus
// then, and Tom Select would otherwise ignore the press because openOnFocus is off).
// The press and its click are kept from Tom Select's own handlers, which would close the list again.
let opened = null;
document.addEventListener('mousedown', (event) => {
    if (event.button !== 0) return;
    const control = event.target.closest('.ts-control');
    if (!control) return;
    const ts = [...live].find((t) => t.control === control);
    if (!ts || ts.isOpen || ts.isDisabled) return;
    event.preventDefault();
    event.stopPropagation();
    opened = control;
    ts.focus();
    ts.open();
}, true);
document.addEventListener('click', (event) => {
    if (opened && opened.contains(event.target)) {
        event.preventDefault();
        event.stopPropagation();
    }
    opened = null;
}, true);

// First use: a press or tap opens the search list straight away; Tab onto it enhances it and keeps focus.
document.addEventListener('mousedown', (event) => {
    const select = event.target.closest('select');
    if (!wants(select) || event.button !== 0) return;
    event.preventDefault();
    const ts = enhance(select);
    ts.focus();
    ts.open();
}, true);

document.addEventListener('touchstart', (event) => {
    const select = event.target.closest('select');
    if (!wants(select)) return;
    event.preventDefault();
    const ts = enhance(select);
    ts.focus();
    ts.open();
}, { capture: true, passive: false });

document.addEventListener('focusin', (event) => {
    const select = event.target;
    if (!wants(select)) return;
    const ts = enhance(select);
    ts.focus();
});
