/*
 * Form errors in the page, not the browser's popup ("Please select an item"). The browser still checks
 * required fields, lengths and formats; this shows its verdict under the field, in words that name it,
 * and moves focus to the first field to fix. The message clears as soon as the field is changed.
 */
const pending = new WeakMap();

function labelFor(field) {
    const shown = field._flatpickr?.altInput ?? field;
    const label = (shown.id && document.querySelector(`label[for="${CSS.escape(shown.id)}"]`)) || field.closest('label');
    return (label?.textContent || field.getAttribute('aria-label') || field.name || 'this field').replace(/\s+/g, ' ').trim().replace(/[:*]$/, '');
}

function message(field) {
    const name = labelFor(field);
    const v = field.validity;
    if (v.valueMissing) return field.tagName === 'SELECT' || field.type === 'checkbox' || field.type === 'radio' ? `Choose ${name.toLowerCase()}.` : `Enter ${name.toLowerCase()}.`;
    if (v.rangeUnderflow) return `${name} must be ${field.min} or more.`;
    if (v.rangeOverflow) return field.type === 'date' ? `${name} can’t be after ${field.max.split('-').reverse().join('-')}.` : `${name} must be ${field.max} or less.`;
    if (v.tooLong) return `${name} is too long (${field.maxLength} characters at most).`;
    if (v.typeMismatch || v.badInput || v.patternMismatch) return `Check ${name.toLowerCase()}: ${field.validationMessage}`;
    return field.validationMessage;
}

// Where the message goes: under the visible box (Tom Select's or the date picker's, when there is one).
function anchor(field) {
    return field.tomselect?.wrapper ?? field._flatpickr?.altInput ?? field;
}

function show(field) {
    const box = anchor(field);
    const id = `${field.id || field.name}-inline-error`.replace(/[^\w-]/g, '-');
    let note = document.getElementById(id);
    if (!note) {
        note = Object.assign(document.createElement('p'), { id, className: 'field-error' });
        note.dataset.inlineError = '';
        box.insertAdjacentElement('afterend', note);
    }
    note.textContent = message(field);
    for (const el of new Set([field, box])) {
        el.setAttribute('aria-invalid', 'true');
        el.setAttribute('aria-describedby', id);
    }
}

function clear(field) {
    const box = anchor(field);
    for (const el of new Set([field, box])) el.removeAttribute('aria-invalid');
    box.parentElement?.querySelectorAll(':scope > [data-inline-error]').forEach((n) => n.remove());
}

document.addEventListener('invalid', (event) => {
    const field = event.target;
    event.preventDefault(); // no browser popup
    show(field);
    // The first invalid field of this submit gets focus (the event fires once per invalid field, in order).
    const form = field.form;
    if (form && !pending.has(form)) {
        pending.set(form, true);
        const target = field.tomselect?.control_input ?? field._flatpickr?.altInput ?? field;
        target.focus({ preventScroll: true });
        anchor(field).scrollIntoView({ block: 'center', behavior: 'smooth' });
        queueMicrotask(() => pending.delete(form));
    }
}, true);

const recheck = (event) => {
    const field = event.target;
    if (!field?.form || !field.validity) return;
    // A Tom Select box changes its hidden <select>; a date picker writes its own visible box.
    if (field.validity.valid) clear(field);
};
document.addEventListener('input', recheck, true);
document.addEventListener('change', recheck, true);
