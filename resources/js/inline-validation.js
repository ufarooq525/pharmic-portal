/*
 * Form errors in the page, not the browser's popup ("Please select an item"). The browser still checks
 * required fields, lengths and formats; this shows its verdict under the field, in words that name it,
 * and moves focus to the first field to fix. The message clears as soon as the field is changed.
 */
const pending = new WeakMap();

function labelFor(field) {
    const shown = field._flatpickr?.altInput ?? field;
    const label = (shown.id && document.querySelector(`label[for="${CSS.escape(shown.id)}"]`)) || field.closest('label');
    const text = label && [...label.childNodes].find(node => node.nodeType === Node.TEXT_NODE && node.textContent.trim());
    return (text?.textContent || field.getAttribute('aria-label') || field.name || 'this field').replace(/\s+/g, ' ').trim().replace(/[:*]$/, '');
}

function message(field) {
    const name = labelFor(field);
    const v = field.validity;
    if (v.customError) return field.validationMessage;
    if (v.stepMismatch && field.step === '0.01') return 'Use up to two decimal places.';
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

function control(field) {
    return field.tomselect?.control ?? field._flatpickr?.altInput ?? field;
}

let sequence = 0;
export function showFieldError(field, messageText) {
    const box = anchor(field);
    if (!box.getClientRects().length || field.disabled) return false;
    const id = box.dataset.errorId || field.dataset.errorId || `inline-error-${++sequence}`;
    let note = document.getElementById(id);
    if (!note) {
        note = Object.assign(document.createElement('p'), { id, className: 'field-error' });
        note.dataset.inlineError = '';
        note.setAttribute('role', 'alert');
        box.insertAdjacentElement('afterend', note);
    }
    note.textContent = messageText;
    box.dataset.errorId = id;
    field.dataset.errorId = id;
    for (const el of new Set([field, control(field)])) {
        el.setAttribute('aria-invalid', 'true');
        const ids = new Set((el.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean));
        el.setAttribute('aria-describedby', [...ids.add(id)].join(' '));
    }
    return true;
}

export function clearFieldError(field) {
    const box = anchor(field);
    const id = box.dataset.errorId || field.dataset.errorId;
    if (!id) return;
    document.getElementById(id)?.remove();
    delete box.dataset.errorId;
    delete field.dataset.errorId;
    for (const el of new Set([field, control(field)])) {
        el.removeAttribute('aria-invalid');
        const remaining = (el.getAttribute('aria-describedby') || '').split(/\s+/).filter(item => item && item !== id);
        if (remaining.length) el.setAttribute('aria-describedby', remaining.join(' '));
        else el.removeAttribute('aria-describedby');
    }
}

export function focusField(field) {
    control(field).focus({ preventScroll: true });
    anchor(field).scrollIntoView({ block: 'center', behavior: 'instant' });
}

document.addEventListener('invalid', (event) => {
    const field = event.target;
    event.preventDefault(); // no browser popup
    if (!showFieldError(field, message(field))) return;
    // The first invalid field of this submit gets focus (the event fires once per invalid field, in order).
    const form = field.form;
    if (form && !pending.has(form)) {
        pending.set(form, true);
        focusField(field);
        queueMicrotask(() => pending.delete(form));
    }
}, true);

const recheck = (event) => {
    const field = event.target;
    if (!field?.form || !field.validity) return;
    // A Tom Select box changes its hidden <select>; a date picker writes its own visible box.
    if (field.validity.valid) clearFieldError(field);
};
document.addEventListener('input', recheck, true);
document.addEventListener('change', recheck, true);
