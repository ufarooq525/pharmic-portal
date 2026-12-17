// The form can be opened directly or loaded into a drawer.
function refresh(form) {
    const count = form.querySelectorAll('[data-pick-product]:checked').length;
    const apply = form.querySelector('[data-apply-rep]');
    apply.disabled = !count || !form.querySelector('[data-group-rep]').value;
    apply.textContent = 'Apply (' + count + ')';
    const changes = [...form.querySelectorAll('select[name]')].filter(select => select.value).length;
    const message = form.querySelector('[data-change-count]');
    if (message) message.textContent = changes === 1 ? '1 product changed' : changes + ' products changed';
}

document.addEventListener('change', event => {
    const form = event.target.closest('[data-product-reps]');
    if (form) refresh(form);
});

document.addEventListener('click', event => {
    const button = event.target.closest('[data-apply-rep]');
    if (!button) return;
    const form = button.form;
    const rep = form.querySelector('[data-group-rep]');
    form.querySelectorAll('[data-pick-product]:checked').forEach(box => {
        box.closest('[data-product-row]').querySelector('select').value = rep.value;
        box.checked = false;
    });
    rep.value = '';
    refresh(form);
});
