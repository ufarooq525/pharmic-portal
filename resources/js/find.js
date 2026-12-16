const dialog = document.querySelector('.portal-find');
if (dialog) {
    const input = dialog.querySelector('input');
    const list = dialog.querySelector('[data-found]');
    const status = dialog.querySelector('[role=status]');
    const show = () => {
        dialog.showModal();
        input.focus();
        input.select();
    };
    let pending;
    let timer;
    document.querySelector('[data-find-open]').addEventListener('click', show);
    document.addEventListener('keydown', event => {
        if (document.querySelector('#drawer:not([hidden]), dialog[open]:not(.portal-find)')) return;
        if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
            event.preventDefault();
            show();
        }
    });
    dialog.addEventListener('click', event => {
        if (event.target.closest('a,button')) dialog.close();
    });
    dialog.addEventListener('keydown', event => {
        const links = [...list.children];
        if (event.key === 'Enter' && event.target === input) links[0]?.click();
        if (!['ArrowDown', 'ArrowUp'].includes(event.key) || !links.length) return;
        event.preventDefault();
        const index = links.indexOf(event.target);
        (links[index + (event.key === 'ArrowDown' ? 1 : -1)] || input).focus();
    });
    dialog.addEventListener('close', () => {
        clearTimeout(timer);
        pending?.abort();
        list.replaceChildren();
        input.value = '';
        status.textContent = 'Enter at least two characters.';
    });
    input.addEventListener('input', () => {
        clearTimeout(timer);
        pending?.abort();
        list.replaceChildren();
        const term = input.value.trim();
        if (term.length < 2) {
            status.textContent = 'Enter at least two characters.';
            return;
        }
        status.textContent = 'Searching…';
        pending = new AbortController();
        const { signal } = pending;
        timer = setTimeout(async () => {
            try {
                const url = new URL(dialog.dataset.url);
                url.searchParams.set('q', term);
                const response = await fetch(url, { signal, headers: { Accept: 'application/json' } });
                if (!response.ok) throw new Error();
                const items = await response.json();
                if (signal.aborted) return;
                status.textContent = items.length ? 'Choose a result or press Enter to open the first.' : 'No matches.';
                for (const item of items) {
                    const link = document.createElement('a');
                    link.href = item.url;
                    link.textContent = [item.type, item.name, item.detail].filter(Boolean).join(' · ');
                    list.append(link);
                }
            } catch {
                if (!signal.aborted) status.textContent = 'Search unavailable. Try again.';
            }
        }, 180);
    });
}
