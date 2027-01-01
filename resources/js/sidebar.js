// The sidebar shell stays mounted while in-place navigation replaces its pages and badges.
const sidebar = document.getElementById('sidebar');
const desktop = matchMedia('(min-width: 1024px)');
let opener;

function revealActive() {
    const scroll = sidebar?.querySelector('[data-menu-scroll]');
    const active = scroll?.querySelector('[aria-current=page]');
    if (!active || !active.offsetHeight) return;
    const box = scroll.getBoundingClientRect();
    const link = active.getBoundingClientRect();
    if (link.top < box.top || link.bottom > box.bottom) {
        scroll.scrollTop += link.top - box.top - box.height / 2;
    }
}

export function setSidebar(open, trigger) {
    if (!sidebar) return;
    const wasOpen = sidebar.hasAttribute('data-open');
    open = open && !desktop.matches;
    sidebar.toggleAttribute('data-open', open);
    sidebar.inert = !open && !desktop.matches;
    document.querySelector('[data-workspace]').inert = open;
    document.querySelectorAll('[data-sidebar-open]').forEach(b => b.setAttribute('aria-expanded', String(open)));
    if (open) {
        opener = trigger;
        sidebar.querySelector('[data-sidebar-close]').focus();
        revealActive();
    } else if (wasOpen) {
        opener?.focus({ preventScroll: true });
    }
}

function collapse(compact) {
    document.documentElement.classList.toggle('sb-collapsed', compact);
    const button = sidebar.querySelector('[data-sidebar-collapse]');
    button.setAttribute('aria-pressed', String(compact));
    button.title = compact ? 'Expand menu' : 'Collapse menu';
    button.setAttribute('aria-label', button.title);
    try { localStorage.setItem('pharmic-sidebar', compact ? 'collapsed' : 'open'); } catch {}
    revealActive();
}

export function setupPages(nav, scrollTop = 0) {
    if (!nav) return;
    const key = 'pharmic-menu-' + nav.dataset.menuUser;
    const search = nav.querySelector('[data-menu-search]');
    const sections = [...nav.querySelectorAll('[data-section]')];
    const scroll = nav.querySelector('[data-menu-scroll]');
    const active = nav.querySelector('[aria-current=page]')?.closest('[data-section]');
    let saved = {};
    try { saved = JSON.parse(localStorage.getItem(key)) || {}; } catch {}
    for (const section of sections) {
        const name = section.dataset.section;
        const toggle = section.querySelector('.sb-heading');
        if (!toggle) continue;
        const initial = desktop.matches && (name === 'Overview' || (name === 'Sales' && active?.dataset.section === 'Overview'));
        section.dataset.open = String(section === active || (saved[name] ?? initial));
        toggle.setAttribute('aria-expanded', section.dataset.open);
        toggle.addEventListener('click', () => {
            const open = toggle.getAttribute('aria-expanded') !== 'true';
            toggle.setAttribute('aria-expanded', String(open));
            if (search?.value.trim()) return;
            section.dataset.open = String(open);
            saved[name] = open;
            try { localStorage.setItem(key, JSON.stringify(saved)); } catch {}
        });
    }
    scroll.scrollTop = scrollTop;
    revealActive();
    if (!search) return;

    function filter() {
        const terms = search.value.toLowerCase().trim().split(/\s+/).filter(Boolean);
        for (const section of sections) {
            let count = 0;
            for (const link of section.querySelectorAll('.side-link')) {
                const words = [section.dataset.section, link.title, link.dataset.keywords].join(' ').toLowerCase();
                link.hidden = !terms.every(term => words.includes(term));
                if (!link.hidden) count++;
            }
            section.hidden = !count;
            section.querySelector('.sb-heading')?.setAttribute('aria-expanded', terms.length ? 'true' : section.dataset.open);
        }
        nav.querySelector('.sb-empty').hidden = sections.some(section => !section.hidden);
        scroll.scrollTop = 0;
        if (!terms.length) revealActive();
    }
    search.addEventListener('input', filter);
    search.addEventListener('keydown', event => {
        if (event.key === 'Escape' && search.value) {
            event.stopPropagation();
            event.preventDefault();
            search.value = '';
            filter();
        } else if (event.key === 'ArrowDown' || event.key === 'Enter') {
            event.preventDefault();
            const first = [...nav.querySelectorAll('.side-link')].find(link => link.offsetHeight);
            if (event.key === 'ArrowDown') first?.focus();
            else if (search.value.trim()) first?.click();
        }
    });
}

if (sidebar) {
    const reset = () => {
        setSidebar(false);
        const search = sidebar.querySelector('[data-menu-search]');
        if (search?.value) {
            search.value = '';
            search.dispatchEvent(new Event('input'));
        }
    };
    desktop.addEventListener('change', reset);
    reset();
    collapse(document.documentElement.classList.contains('sb-collapsed'));
    setupPages(sidebar.querySelector('nav'));
    document.addEventListener('click', event => {
        const trigger = event.target.closest('[data-sidebar-open]');
        if (trigger) setSidebar(true, trigger);
        else if (event.target.closest('[data-sidebar-close]')) reset();
        else if (event.target.closest('[data-sidebar-collapse]')) {
            reset();
            collapse(!document.documentElement.classList.contains('sb-collapsed'));
        } else if (event.target.closest('[data-menu-expand]')) {
            collapse(false);
            sidebar.querySelector('[data-menu-search]').focus();
        } else if (event.target.closest('#sidebar [data-drawer]') && !desktop.matches) {
            reset();
        }
    });
}
