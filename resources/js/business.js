// All sections remain readable without JavaScript and printable together in presentation mode.
export function setupBusiness(root) {
    const overview = root.querySelector('[data-business]');
    if (!overview) return;

    const slides = [...overview.querySelectorAll('.biz-panel')];
    const pager = overview.querySelector('.biz-pager');
    let index = pager ? 0 : 1;

    function show(next, move = false) {
        if (!slides[next]) return;
        index = next;
        slides.forEach((slide, i) => { slide.classList.toggle('biz-inactive', i !== index); });
        overview.querySelectorAll('[data-topic]').forEach(link => {
            if (link.hash === '#' + slides[index].id) link.setAttribute('aria-current', 'true');
            else link.removeAttribute('aria-current');
        });
        if (pager) {
            pager.querySelector('[data-counter]').textContent = (index + 1) + ' / ' + slides.length;
            pager.querySelector('[data-step="-1"]').disabled = index === 0;
            pager.querySelector('[data-step="1"]').disabled = index === slides.length - 1;
        }
        if (!move) return;
        slides[index].focus({ preventScroll: true });
        if (pager) window.scrollTo(0, 0);
        else slides[index].scrollIntoView({ block: 'nearest' });
    }

    overview.addEventListener('click', event => {
        const link = event.target.closest('[data-topic]');
        if (link && !event.ctrlKey && !event.metaKey && !event.shiftKey) {
            event.preventDefault();
            show(slides.findIndex(slide => link.hash === '#' + slide.id), true);
        }
        const step = event.target.closest('[data-step]');
        if (step) show(index + Number(step.dataset.step), true);
        if (event.target.closest('[data-biz-print]')) window.print();
    });
    if (pager) {
        document.addEventListener('keydown', event => {
            if (event.altKey || event.ctrlKey || event.metaKey) return;
            if (event.key === 'ArrowLeft') show(index - 1, true);
            if (event.key === 'ArrowRight') show(index + 1, true);
            if (event.key === 'Escape') overview.querySelector('.biz-actions a').click();
        });
    }
    const target = slides.findIndex(slide => '#' + slide.id === location.hash);
    show(target < 0 ? index : target);
}
