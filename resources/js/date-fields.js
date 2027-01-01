/*
 * Date fields show and accept dd-mm-yyyy, the format of every table and printed statement, whatever the
 * browser's own locale. The form still submits yyyy-mm-dd, so nothing on the server changes.
 *
 * Every <input type="date"> is enhanced when it appears (first load, soft navigation, drawer, row panel).
 * Forms waiting in [data-drawer-source] are left alone: the drawer copies them and the copy is enhanced.
 */
import flatpickr from 'flatpickr';
import 'flatpickr/dist/flatpickr.css';

function enhance(input) {
    if (input.dataset.dateReady || input.closest('[data-drawer-source]')) return;
    input.dataset.dateReady = '1';
    const id = input.id;
    // Flatpickr can roll 31 February into March. Never post the rolled-over date.
    let invalidText = '';
    function reflectTypedDate(dates, value, instance) {
        const shown = instance.altInput;
        if (dates.length) invalidText = '';
        if (invalidText) shown.value = invalidText;
        shown.setCustomValidity(invalidText ? 'Enter a valid date in dd-mm-yyyy format.' : '');
    }
    const fp = flatpickr(input, {
        dateFormat: 'Y-m-d',
        altInput: true,
        altFormat: 'd-m-Y',
        allowInput: true,
        disableMobile: true,
        minDate: input.min || null,
        maxDate: input.max || null,
        parseDate(text, format) {
            const parsed = flatpickr.parseDate(text, format);
            if (format !== 'd-m-Y') return parsed;
            const parts = text.trim().match(/^(\d{1,2})[-/.](\d{1,2})[-/.](\d{4})$/);
            const valid = parts && parsed && parsed.getDate() === Number(parts[1])
                && parsed.getMonth() + 1 === Number(parts[2]) && parsed.getFullYear() === Number(parts[3]);
            invalidText = valid ? '' : text;
            return valid ? parsed : undefined;
        },
        onChange: reflectTypedDate,
        onClose: reflectTypedDate,
        // Keep the drawer's or panel's own stacking: open inside it rather than on <body>.
        appendTo: input.closest('#drawer, .row-panel') || undefined,
        onReady(_, __, instance) {
            const shown = instance.altInput;
            shown.placeholder = 'dd-mm-yyyy';
            shown.inputMode = 'numeric';
            // A numeric phone keypad may have no dash key. Keep flatpickr's ISO form value.
            shown.addEventListener('input', () => {
                invalidText = '';
                shown.setCustomValidity('');
                if (/^\d{8}$/.test(shown.value)) {
                    shown.value = shown.value.replace(/^(\d{2})(\d{2})(\d{4})$/, '$1-$2-$3');
                }
            });
            shown.addEventListener('keydown', event => {
                if (event.key !== 'Escape' || !instance.isOpen) return;
                event.preventDefault();
                event.stopPropagation();
                instance.close();
            });
            shown.required = input.required;
            shown.disabled = input.disabled;
            // The visible box takes the field's id, so its <label for> and error links still point at it.
            if (id) { input.id = `${id}-value`; shown.id = id; }
            for (const attr of ['aria-invalid', 'aria-describedby', 'aria-label', 'aria-labelledby']) {
                if (input.hasAttribute(attr)) shown.setAttribute(attr, input.getAttribute(attr));
            }
        },
    });
    // Enabling or disabling the real field (e.g. the Ledger's Custom period) follows through to the box.
    new MutationObserver(() => { if (fp.altInput) fp.altInput.disabled = input.disabled; })
        .observe(input, { attributes: true, attributeFilter: ['disabled'] });
}

function scan(root) {
    if (root.matches?.('input[type=date]')) enhance(root);
    root.querySelectorAll?.('input[type=date]').forEach(enhance);
}

scan(document);
new MutationObserver((records) => records.forEach((r) => r.addedNodes.forEach((node) => node.nodeType === 1 && scan(node))))
    .observe(document.body, { childList: true, subtree: true });

// A date outside the working month is allowed (late paperwork happens) but said out loud, next to the field.
const monthNames = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
function checkMonth(input) {
    const month = input.dataset.workingMonth;
    if (!month) return;
    const holder = input.parentElement;
    let note = holder.querySelector(':scope > [data-outside-month]');
    const outside = input.value && !input.value.startsWith(month);
    if (!outside) { note?.remove(); return; }
    if (!note) {
        note = Object.assign(document.createElement('p'), { className: 'm-0 text-[12px] font-semibold text-warn' });
        note.dataset.outsideMonth = '';
        note.setAttribute('role', 'status');
        holder.append(note);
    }
    const [y, m] = input.value.split('-');
    const [wy, wm] = month.split('-');
    note.textContent = `This date is in ${monthNames[+m - 1]} ${y}, not the working month (${monthNames[+wm - 1]} ${wy}). It will count in ${monthNames[+m - 1]}.`;
}
document.addEventListener('change', (event) => { if (event.target.matches?.('input[data-working-month]')) checkMonth(event.target); });
