/*
 * Small progressive enhancements on server-rendered Blade: theme toggle, auto-submitting filters,
 * password eye, one-click submit buttons, confirm prompts and the AJAX file upload.
 * Every page still works without JavaScript.
 */

import './searchable-select.js';
import './find.js';
import { setupBusiness } from './business.js';
import './product-reps.js';
import './price-fields.js';
import { setupCards } from './phone.js';
import { focusPicker, priceInvoice, setupInvoice } from './invoice.js';
import './date-fields.js';
import { refreshMatching } from './receipt-matching.js';
import { clearFieldError, showFieldError, focusField } from './inline-validation.js';

const THEME_KEY = 'pharmic-theme';

function applyTheme(theme) {
    document.documentElement.dataset.theme = theme;
    document.querySelectorAll('[data-theme-toggle]').forEach((button) => {
        button.setAttribute('aria-pressed', String(theme === 'dark'));
        const label = button.querySelector('[data-theme-label]');
        if (label) label.textContent = theme === 'dark' ? 'Light mode' : 'Dark mode';
    });
}

// A handover locks encrypted work without discarding unsent drafts.
function lockOfflineWork() {
    try { localStorage.removeItem('lotvia-offline-active'); } catch { /* Storage is disabled. */ }
}
try {
    const activeOffline = localStorage.getItem('lotvia-offline-active');
    if (activeOffline && activeOffline !== document.querySelector('meta[name="portal-user"]')?.content) lockOfflineWork();
} catch { /* Storage is disabled. */ }
document.addEventListener('submit', event => {
    if (event.target.matches('[data-lock-offline]')) lockOfflineWork();
}, true);

document.addEventListener('click', (event) => {
    const toggle = event.target.closest('[data-theme-toggle]');
    if (!toggle) return;

    const next = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
    try { localStorage.setItem(THEME_KEY, next); } catch (e) { /* private mode: theme still switches for this page */ }
    applyTheme(next);
});

// Follow the OS setting until the person picks a theme themselves.
window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', (event) => {
    let saved = null;
    try { saved = localStorage.getItem(THEME_KEY); } catch (e) { /* ignore */ }
    if (!saved) applyTheme(event.matches ? 'dark' : 'light');
});

document.addEventListener('change', (event) => {
    if (event.target.matches('[data-autosubmit]')) event.target.form?.requestSubmit();
});

applyTheme(document.documentElement.dataset.theme || 'light');

/* Password eye */
document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-password-toggle]');
    if (!button) return;

    // The input beside the button (drawer copies rename ids, so don't look it up by id).
    const input = button.parentElement.querySelector('input');
    if (!input) return;
    const show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    // The name stays "Show password"; aria-pressed alone says whether it is on.
    button.setAttribute('aria-pressed', String(show));
    button.querySelector('[data-eye="show"]')?.classList.toggle('hidden', show);
    button.querySelector('[data-eye="hide"]')?.classList.toggle('hidden', !show);
    input.focus();
});

/* Submit buttons lock after the first click, so a slow page can't post twice.
 * They use aria-disabled, not disabled: a disabled button drops keyboard focus to <body>,
 * and screen reader users lose their place and never hear the busy label. */
function lockButtons(form, busy) {
    form.querySelectorAll('button:not([type="button"]), input[type="submit"]').forEach((button) => {
        // Icon actions keep their SVG and accessible label through errors and retries.
        if (button.classList.contains('row-icon')) {
            if (busy) button.setAttribute('aria-disabled', 'true');
            else button.removeAttribute('aria-disabled');
            return;
        }
        if (busy) {
            button.dataset.idleLabel ??= button.textContent;
            const label = button.dataset.busyLabel || button.textContent.trim();
            button.replaceChildren(Object.assign(document.createElement('span'), { className: 'spinner', ariaHidden: 'true' }), document.createTextNode(' ' + label));
        } else if (button.dataset.idleLabel !== undefined) {
            button.textContent = button.dataset.idleLabel;
        }
        if (busy) button.setAttribute('aria-disabled', 'true');
        else button.removeAttribute('aria-disabled');
    });
    form.toggleAttribute('aria-busy', busy);
}

/*
 * Confirm popup for destructive forms (data-confirm="Discard this file? Nothing has been posted.").
 * The first sentence becomes the title, the rest the explanation, and the form's own button label
 * ("Revert and remove", "Cancel invoice") becomes the confirm button, so people see exactly what happens.
 * Focus starts on the safe choice. Falls back to the browser's confirm() where <dialog> is missing.
 */
const confirmDialog = document.getElementById('confirm-dialog');

function askConfirm({ title, body = '', ok = 'Confirm', cancel = 'Keep it' }) {
    if (!confirmDialog?.showModal) return Promise.resolve(window.confirm([title, body].filter(Boolean).join('\n\n')));

    confirmDialog.querySelector('[data-confirm-title]').textContent = title;
    const bodyEl = confirmDialog.querySelector('[data-confirm-body]');
    bodyEl.textContent = body;
    bodyEl.hidden = !body;
    const okButton = confirmDialog.querySelector('[data-confirm-ok]');
    const cancelButton = confirmDialog.querySelector('[data-confirm-cancel]');
    okButton.textContent = ok;
    cancelButton.textContent = cancel;

    return new Promise((resolve) => {
        const finish = (answer) => {
            okButton.removeEventListener('click', onOk);
            cancelButton.removeEventListener('click', onCancel);
            confirmDialog.removeEventListener('close', onClose);
            if (confirmDialog.open) confirmDialog.close();
            resolve(answer);
        };
        const onOk = () => finish(true);
        const onCancel = () => finish(false);
        const onClose = () => finish(false); // Escape
        okButton.addEventListener('click', onOk);
        cancelButton.addEventListener('click', onCancel);
        confirmDialog.addEventListener('close', onClose);
        confirmDialog.showModal();
        cancelButton.focus();
    });
}

function splitQuestion(text) {
    const at = text.search(/[?.!](\s|$)/);
    return at === -1 ? { title: text.trim(), body: '' } : { title: text.slice(0, at + 1).trim(), body: text.slice(at + 1).trim() };
}

// Capture phase, so these run before the upload, drawer and background-save handlers on the form itself.
document.addEventListener('submit', (event) => {
    const form = event.target;

    // A busy form ignores further submits (button clicks, Enter in a field, requestSubmit).
    const unavailable = form.id === 'invoice-form' && (!event.submitter?.value || event.submitter.hidden);
    if (unavailable || form.hasAttribute('aria-busy')) {
        event.preventDefault();
        event.stopImmediatePropagation();
        return;
    }

    // The question can sit on the form, or on one of its buttons (e.g. "Issue", not "Check figures").
    const question = event.submitter?.dataset.confirm || form.dataset.confirm;
    if (!question) return;
    if (form.dataset.confirmed) { delete form.dataset.confirmed; return; }

    event.preventDefault();
    event.stopImmediatePropagation();
    const submitter = event.submitter;
    const label = submitter?.textContent.trim() || 'Confirm';
    askConfirm({ ...splitQuestion(question), ok: label }).then((yes) => {
        if (!yes || !form.isConnected || (submitter && submitter.form !== form)) return;
        form.dataset.confirmed = '1';
        submitter && submitter.form === form ? form.requestSubmit(submitter) : form.requestSubmit();
    });
}, true);

document.addEventListener('submit', (event) => {
    const form = event.target;

    if (event.defaultPrevented || form.hasAttribute('data-upload')) return;
    // Forms in a row panel save like the drawer's: errors in the form, the page refreshed in place.
    const inPanel = Boolean(form.closest('.row-panel')) && form.method.toLowerCase() !== 'get';
    if (form.hasAttribute('data-ajax') || inPanel) {
        event.preventDefault();
        backgroundSubmit(form, inPanel);
        return;
    }
    showLoader();
    if (form.method.toLowerCase() === 'get') return;

    // After the browser has collected the form data, so the clicked button's value still posts.
    setTimeout(() => lockButtons(form, true), 0);
});

// Coming back with the browser's Back button shows the cached page: unlock it.
window.addEventListener('pageshow', (event) => {
    hideLoader();
    if (event.persisted) document.querySelectorAll('form[aria-busy]').forEach((form) => lockButtons(form, false));
});

/* Page loader: a bar across the top from the moment a link is clicked until the next page shows. */
// The page actually shown, with its filters (the address bar only shows the path; see showSoftPage).
let currentFetch = location.origin + location.pathname + location.search;
const cleanAddress = (url) => url.pathname + url.hash;
const loader = document.getElementById('page-loader');
const fetchPill = document.getElementById('fetch-pill');
let loaderTimer;
// quiet: an update within the page (a filter, a save, a page number). It shows only the thin bar at the
// top; the content stays as it is until the new one replaces it, so the screen never dims or blinks.
// Going to another page also dims the content and shows "Loading…", but only if it is slow.
let dimTimer;
function showLoader(quiet = false) {
    if (!loader) return;
    clearTimeout(loaderTimer);
    clearTimeout(dimTimer);
    // Fast pages never flash the bar; it appears only if loading takes over 150 ms.
    loaderTimer = setTimeout(() => {
        loader.dataset.active = '';
        document.body.setAttribute('aria-busy', 'true');
        document.querySelectorAll('[data-refresh]').forEach((b) => b.setAttribute('aria-busy', 'true'));
    }, 150);
    if (!quiet) {
        dimTimer = setTimeout(() => {
            document.body.dataset.dim = '';
            if (fetchPill) fetchPill.hidden = false;
        }, 600);
    }
}
function hideLoader() {
    clearTimeout(loaderTimer);
    clearTimeout(dimTimer);
    if (loader) delete loader.dataset.active;
    delete document.body.dataset.dim;
    document.body.removeAttribute('aria-busy');
    if (fetchPill) fetchPill.hidden = true;
    document.querySelectorAll('[data-refresh][aria-busy]').forEach((b) => b.removeAttribute('aria-busy'));
}

const isPageLink = (a, event) => a && a.href && !a.target && !a.hasAttribute('download')
    && a.origin === location.origin && !(a.pathname === location.pathname && a.hash)
    && !(event && (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button !== 0))
    && !/\/(file|export|print|payslip|template)(\?|$|\/)/.test(a.pathname);

document.addEventListener('click', (event) => {
    const a = event.target.closest('a');
    if (!isPageLink(a, event)) return;
    // Decide after every click handler has run: a drawer link or an in-page load takes the click over
    // (and shows its own progress), so only a real page load shows the bar here. Deciding earlier left
    // "Loading…" up for good after opening a drawer.
    setTimeout(() => { if (!event.defaultPrevented) showLoader(); }, 0);
});

/* Speed: pages are fetched while the pointer rests on their link by the speculation rules in the layout's
 * <head>. (A <link rel=prefetch> did the same, but pages opened from it lost the cross-page fade and
 * logged "Transition was aborted" errors.) */

/* AJAX upload: drag and drop, upload progress, then the four reading steps from the prototype. */
const formatSize = (bytes) => (bytes > 1048576 ? (bytes / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(bytes / 1024)) + ' KB');
const wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

function setupUpload(form) {
    const input = form.querySelector('input[type="file"]');
    const zone = form.querySelector('[data-dropzone]');
    const nameTag = form.querySelector('[data-file-name]');
    const panel = form.querySelector('[data-upload-progress]');
    const errorBox = form.querySelector('[data-upload-errors]');
    const steps = [...form.querySelectorAll('[data-step]')];
    const q = (selector) => panel.querySelector(selector);

    const showFile = () => {
        const file = input.files[0];
        nameTag.classList.toggle('hidden', !file);
        if (file) nameTag.textContent = `${file.name} · ${formatSize(file.size)}`;
    };

    const markStep = (index, state, result = '') => {
        const step = steps[index];
        const dot = step.querySelector('[data-step-dot]');
        step.classList.toggle('opacity-55', state === 'idle');
        step.querySelector('[data-step-result]').textContent = result;
        dot.className = 'flex size-7 flex-none items-center justify-center rounded-full text-[13px] font-extrabold '
            + ({ idle: 'bg-seg text-nav', now: 'bg-info-soft text-info', ok: 'bg-accent text-white', bad: 'bg-bad text-white' })[state];
        dot.textContent = state === 'ok' ? '✓' : state === 'bad' ? '✕' : String(index + 1);
        if (state === 'now') dot.replaceChildren(Object.assign(document.createElement('span'), { className: 'spinner size-3.5', ariaHidden: 'true' }));
    };

    const showErrors = (messages) => {
        errorBox.innerHTML = '';
        messages.forEach((message) => errorBox.appendChild(Object.assign(document.createElement('p'), { textContent: message, className: 'm-0' })));
        errorBox.classList.remove('hidden');
        panel.classList.add('hidden');
        zone.classList.remove('hidden');
        lockButtons(form, false);
    };

    zone.addEventListener('dragover', (event) => { event.preventDefault(); zone.dataset.over = ''; });
    zone.addEventListener('dragleave', () => delete zone.dataset.over);
    zone.addEventListener('drop', (event) => {
        event.preventDefault();
        delete zone.dataset.over;
        if (!event.dataTransfer.files.length) return;
        input.files = event.dataTransfer.files;
        showFile();
        form.requestSubmit();
    });
    input.addEventListener('change', () => { showFile(); if (input.files.length) form.requestSubmit(); });

    form.addEventListener('submit', (event) => {
        if (event.defaultPrevented) return;
        event.preventDefault();

        const file = input.files[0];
        if (!file) { input.click(); return; }
        if (!/\.pdf$/i.test(file.name)) { showErrors(['Choose the PDF file the distributor sent.']); return; }

        errorBox.classList.add('hidden');
        zone.classList.add('hidden');
        panel.classList.remove('hidden');
        q('[data-progress-file]').textContent = file.name;
        steps.forEach((_, i) => markStep(i, 'idle'));
        lockButtons(form, true);

        const xhr = new XMLHttpRequest();
        xhr.open('POST', form.action);
        xhr.setRequestHeader('Accept', 'application/json');
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');

        xhr.upload.addEventListener('progress', (e) => {
            if (!e.lengthComputable) return;
            const pct = Math.round((e.loaded / e.total) * 100);
            q('[data-progress-bar]').style.width = pct + '%';
            q('[data-progress-pct]').textContent = pct + '%';
        });
        xhr.upload.addEventListener('load', () => {
            q('[data-progress-label]').textContent = 'Uploaded · reading the file';
            q('[data-progress-pct]').textContent = '100%';
            q('[data-progress-bar]').style.width = '100%';
            markStep(0, 'now', 'Working…');
        });

        xhr.addEventListener('load', async () => {
            let body = {};
            try { body = JSON.parse(xhr.responseText); } catch (e) { /* not JSON */ }

            if (xhr.status === 419) return showErrors(['Your session expired. Reload the page and try again.']);
            if (xhr.status >= 400 || !body.redirect) {
                const messages = body.errors ? Object.values(body.errors).flat() : [body.message || 'The file could not be read. Try again, or send it to support.'];
                return showErrors(messages);
            }

            for (const [i, step] of body.steps.entries()) {
                markStep(i, 'now', 'Working…');
                await wait(380);
                markStep(i, step.ok ? 'ok' : 'bad', step.result);
            }
            q('[data-progress-label]').textContent = 'Opening the review…';
            showLoader();
            await wait(400);
            softNavigate(new URL(body.redirect, location.href));
        });
        xhr.addEventListener('error', () => showErrors(['The upload stopped. Check the connection and try again.']));

        xhr.send(new FormData(form));
    });
}

document.querySelectorAll('form[data-upload]').forEach(setupUpload);

/* Sidebar on phones and tablets */
const sidebar = document.getElementById('sidebar');
function setSidebar(open) {
    if (!sidebar) return;
    sidebar.toggleAttribute('data-open', open);
    document.querySelectorAll('[data-sidebar-open]').forEach(b => b.setAttribute('aria-expanded', String(open)));
}
document.addEventListener('click', (event) => {
    if (event.target.closest('[data-sidebar-open]')) setSidebar(true);
    else if (event.target.closest('[data-sidebar-close]')) setSidebar(false);
});

/* Collapse the sidebar to icons on wide screens; remembered on this device. */
function syncCollapseButton() {
    const collapsed = document.documentElement.classList.contains('sb-collapsed');
    const button = document.querySelector('[data-sidebar-collapse]');
    if (!button) return;
    button.setAttribute('aria-pressed', String(collapsed));
    button.title = collapsed ? 'Expand menu' : 'Collapse menu';
    button.setAttribute('aria-label', button.title);
}
document.addEventListener('click', (event) => {
    const toggle = event.target.closest('[data-sidebar-collapse]');
    if (!toggle) return;
    event.preventDefault();
    const collapsed = document.documentElement.classList.toggle('sb-collapsed');
    try { localStorage.setItem('pharmic-sidebar', collapsed ? 'collapsed' : 'open'); } catch (e) {}
    syncCollapseButton();
});
syncCollapseButton();

/*
 * Toasts: stack at the bottom, slide in, and leave on their own (errors stay longer).
 * Hovering or focusing one pauses its timer; the × closes it. The stack is a polite live region,
 * and an error toast is role="alert" so screen readers announce it straight away.
 */
const TOAST_ICONS = {
    ok: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>',
    bad: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7.5v5.5M12 16.5v.01"/></svg>',
};

function toast(message, tone = 'ok', undo = null) {
    const stack = document.getElementById('toasts');
    if (!stack || !message) return;

    const item = document.createElement('div');
    item.className = 'toast';
    item.dataset.tone = tone;
    if (tone === 'bad') item.setAttribute('role', 'alert');
    item.innerHTML = `<span class="toast-icon">${TOAST_ICONS[tone] || TOAST_ICONS.ok}</span><span class="min-w-0 flex-1"></span>`
        + '<button type="button" class="toast-close" aria-label="Dismiss"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button>';
    item.children[1].textContent = message;
    if (undo) item.insertBefore(undo, item.lastElementChild);

    const leave = () => {
        clearTimeout(item.timer);
        delete item.dataset.show;
        setTimeout(() => item.remove(), 220);
    };
    const start = () => { clearTimeout(item.timer); item.timer = setTimeout(leave, undo ? 9500 : tone === 'bad' ? 8000 : 4500); };
    item.querySelector('.toast-close').addEventListener('click', leave);
    item.addEventListener('mouseenter', () => clearTimeout(item.timer));
    item.addEventListener('mouseleave', start);
    item.addEventListener('focusin', () => clearTimeout(item.timer));
    item.addEventListener('focusout', start);

    if (undo) {
        undo.addEventListener('submit', leave);
        setTimeout(leave, 10500);
    }
    stack.appendChild(item);
    while (stack.children.length > 3) stack.firstElementChild.remove();
    requestAnimationFrame(() => requestAnimationFrame(() => { item.dataset.show = ''; }));
    start();
}

/*
 * Drawer: add and edit forms open from the right without leaving the page.
 * A link with data-drawer="#section-id" shows that section: from this page if the link is "#id",
 * otherwise fetched from the link's URL (e.g. ?edit=5). The form posts in the background:
 * validation errors show inside the drawer; on success the page content refreshes in place.
 */
const drawer = document.getElementById('drawer');
const drawerBody = document.getElementById('drawer-body');
const drawerTitle = document.getElementById('drawer-title');
let drawerReturnFocus = null;
let drawerDirty = false;
const reducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

// While the drawer is open the page behind it is inert: Tab stays in the drawer, clicks can't reach the page.
function setPageInert(inert) {
    [...document.body.children].forEach((el) => {
        if (el !== drawer && el.id !== 'toasts' && el !== confirmDialog && el.tagName !== 'SCRIPT') el.inert = inert;
    });
}

function showDrawer(title) {
    drawerTitle.textContent = title || '';
    drawerDirty = false;
    if (!drawer.hidden && drawer.hasAttribute('data-open')) return;
    clearTimeout(drawer.closeTimer);
    drawer.hidden = false;
    setPageInert(true);
    document.body.style.overflow = 'hidden';
    requestAnimationFrame(() => requestAnimationFrame(() => { drawer.dataset.open = ''; }));
}

// Placeholder rows while the form is fetched, so the drawer opens at once instead of after the request.
function drawerLoading() {
    const skeleton = document.getElementById('drawer-skeleton');
    drawerBody.replaceChildren(skeleton ? skeleton.content.cloneNode(true) : document.createTextNode('Loading…'));
    drawerBody.setAttribute('aria-busy', 'true');
    drawer.querySelector('[data-drawer-close]:not(.drawer-backdrop)')?.focus();
}

function drawerFailed(link, selector) {
    drawerBody.removeAttribute('aria-busy');
    const box = Object.assign(document.createElement('div'), { className: 'flex flex-col items-start gap-3 rounded-[14px] bg-bad-soft px-4 py-4 text-bad' });
    box.setAttribute('role', 'alert');
    box.append(
        Object.assign(document.createElement('p'), { className: 'm-0 font-bold', textContent: 'This form could not be loaded.' }),
        Object.assign(document.createElement('p'), { className: 'm-0 text-[13px]', textContent: 'Check the connection and try again, or open it as a full page.' }),
    );
    const actions = Object.assign(document.createElement('div'), { className: 'flex flex-wrap gap-2' });
    const retry = Object.assign(document.createElement('button'), { type: 'button', className: 'btn btn-sm', textContent: 'Try again' });
    retry.addEventListener('click', () => loadDrawer(link, selector));
    actions.append(retry, Object.assign(document.createElement('a'), { href: link.href, className: 'btn btn-sm', textContent: 'Open full page' }));
    box.append(actions);
    drawerBody.replaceChildren(box);
    retry.focus();
}

async function loadDrawer(link, selector) {
    drawerLoading();
    try {
        const { response, doc } = await fetchPage(link.href);
        if (!response.ok) throw new Error(String(response.status));
        const section = doc.querySelector(selector);
        section ? openDrawer(section, link.dataset.drawerTitle) : location.assign(link.href);
    } catch (e) {
        drawerFailed(link, selector);
    }
}

function openDrawer(section, title) {
    const copy = section.cloneNode(true);
    copy.removeAttribute('id');
    copy.removeAttribute('data-drawer-source');
    // The hidden original stays on the page, so give the copy's ids a prefix to keep labels working.
    copy.querySelectorAll('[id]').forEach((el) => { el.id = 'dw-' + el.id; });
    copy.querySelectorAll('label[for]').forEach((el) => { el.htmlFor = 'dw-' + el.htmlFor; });
    copy.querySelectorAll('[aria-describedby]').forEach((el) => {
        const ids = el.getAttribute('aria-describedby').split(/\s+/);
        el.setAttribute('aria-describedby', ids.map(id => copy.querySelector('#dw-' + CSS.escape(id)) ? 'dw-' + id : id).join(' '));
    });
    copy.querySelectorAll('[list]').forEach((el) => el.setAttribute('list', 'dw-' + el.getAttribute('list')));
    // Fields in a table row belong to the row's form through form="…": keep them pointing at the renamed form.
    copy.querySelectorAll('[form]').forEach((el) => el.setAttribute('form', 'dw-' + el.getAttribute('form')));
    const heading = copy.querySelector('h2, .card-title');
    // Short forms (a payment, closing a month) open in a narrow drawer: data-drawer-size="narrow".
    if (section.dataset.drawerSize) drawer.dataset.size = section.dataset.drawerSize; else delete drawer.dataset.size;
    showDrawer(title || heading?.textContent.trim() || '');
    heading?.remove();
    drawerBody.removeAttribute('aria-busy');
    drawerBody.replaceChildren(...copy.childNodes);
    drawerBody.classList.remove('drawer-enter');
    void drawerBody.offsetWidth; // restart the fade-in when content replaces the skeleton
    drawerBody.classList.add('drawer-enter');
    drawerBody.querySelectorAll('[data-matching]').forEach(box => refreshMatching(box.form));
    drawerBody.querySelectorAll('[data-receipt-mode]').forEach(mode => syncReceipt(mode.closest('form')));
    drawerBody.querySelectorAll('[data-permission-form]').forEach(refreshPermissions);
    drawerBody.querySelector('input:not([type=hidden]), select, textarea')?.focus({ preventScroll: true });
}

// Typing in the drawer marks it as changed, so closing it by accident asks first.
drawerBody?.addEventListener('input', event => {
    if (!event.target.matches('.dropdown-input')) drawerDirty = true;
});
drawerBody?.addEventListener('change', event => {
    if (event.target.matches('select')) drawerDirty = true;
});

async function closeDrawer({ force = false } = {}) {
    if (!drawer || drawer.hidden) return;
    if (drawerDirty && !force) {
        const discard = await askConfirm({ title: 'Discard your changes?', body: 'What you typed in this form has not been saved.', ok: 'Discard changes', cancel: 'Keep editing' });
        if (!discard) return;
    }
    drawerDirty = false;
    delete drawer.dataset.open;
    document.body.style.overflow = '';
    setPageInert(false);
    drawer.closeTimer = setTimeout(() => { drawer.hidden = true; drawerBody.replaceChildren(); }, reducedMotion() ? 0 : 260);

    // The link that opened the drawer may have been replaced by a refresh; fall back to the page heading.
    let target = drawerReturnFocus?.isConnected ? drawerReturnFocus : document.querySelector('#main h1');
    if (target && !drawerReturnFocus?.isConnected) target.setAttribute('tabindex', '-1');
    target?.focus({ preventScroll: true });
}

async function fetchPage(url, options = {}) {
    // The address bar shows only the page; the real address (with its filters) goes as the referrer,
    // so a save that redirects back() returns to the same filtered view.
    const response = await fetch(url, { credentials: 'same-origin', referrer: currentFetch, ...options, headers: { 'X-Requested-With': 'XMLHttpRequest', ...(options.headers || {}) } });
    return { response, doc: new DOMParser().parseFromString(await response.text(), 'text/html') };
}

// The top menu and billing list are replaced on background navigation.
document.addEventListener('keydown', event => {
    const menu = document.querySelector('.quick-menu[open]');
    if (menu && event.key === 'Escape') {
        menu.open = false;
        menu.querySelector('summary').focus();
    }
});
document.addEventListener('click', event => {
    const menu = document.querySelector('.quick-menu[open]');
    if (menu && !event.target.closest('.quick-menu summary')) menu.open = false;
    if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    const action = event.target.closest('[data-start-bill]');
    const editor = document.getElementById('new-invoice');
    // A dummy document cannot switch into a posting form. Follow the normal link instead.
    const kind = action && editor?.querySelector('input[name="kind"][value="' + action.dataset.startBill + '"]');
    if (kind && !editor.querySelector('[name=corrects]')) {
        event.preventDefault();
        editor.open = true;
        if (!kind.checked) kind.click();
        editor.scrollIntoView({block:'start'});
        const account = editor.querySelector('#inv-account');
        const field = kind.dataset.transfer === '1' || account.value ? editor.querySelector('#invoice-lines select') : account;
        focusPicker(field);
    }
    const row = event.target.closest('[data-bill-row]');
    if (!row) return;
    const paper = document.getElementById(row.getAttribute('aria-controls'));
    if (!paper) return;
    event.preventDefault();
    const desk = row.closest('.billing-desk');
    desk.querySelector('[data-selected]')?.removeAttribute('data-selected');
    desk.querySelector('[data-bill-row][aria-current]')?.removeAttribute('aria-current');
    row.setAttribute('aria-current', 'true');
    paper.setAttribute('data-selected', '');
    if (window.matchMedia('(max-width: 1150px)').matches) {
        paper.scrollIntoView({block:'start'});
        paper.focus({preventScroll:true});
    }
});

// Swap in the main content (and sidebar badges) from a freshly loaded page, without a full reload.
// Where the browser supports view transitions the old and new content cross-fade instead of jumping.
function swapPage(doc, url, afterApply, animate = true) {
    const main = doc.getElementById('main');
    if (!main) { location.assign(url); return; }

    const undo = main.querySelector('[data-undo]');
    undo?.remove();
    const status = main.querySelector('[data-flash-status]');
    const message = status?.textContent.trim();
    status?.remove();

    const apply = () => {
        document.getElementById('main').replaceWith(main);
        const nav = doc.querySelector('#sidebar nav');
        if (nav) document.querySelector('#sidebar nav')?.replaceWith(nav);
        // Keep working month and shortcuts in sync after background navigation.
        doc.querySelectorAll('[data-swap]').forEach((el) => document.querySelector(`[data-swap="${el.dataset.swap}"]`)?.replaceWith(el));
        document.title = doc.title;
        main.querySelectorAll('form[data-upload]').forEach(setupUpload);
        setupInvoice(main);
        setupCards(main);
        setupBusiness(main);
        applyStatementDetails(main);
        restoreLedgerColumns(main);
        if (savedMark) {
            main.querySelector(`[data-saved-mark="${CSS.escape(savedMark)}"]`)?.insertAdjacentHTML('beforeend', '<span class="saved-tick" role="status">✓ Saved</span>');
            savedMark = null;
        }
        afterApply?.(main);
        // The focused button or link may have been replaced; keep keyboard users on the page.
        if (!document.activeElement || document.activeElement === document.body || !document.activeElement.isConnected) {
            const heading = main.querySelector('h1');
            heading?.setAttribute('tabindex', '-1');
            heading?.focus({ preventScroll: true });
        }
    };

    const done = () => {
        if (message) toast(message, 'ok', undo);
        else main.querySelector('[role=alert]')?.scrollIntoView({ block: 'center', behavior: reducedMotion() ? 'auto' : 'smooth' });
    };

    // Not while the drawer slides out: a view transition would freeze it mid-slide.
    if (animate && document.startViewTransition && !reducedMotion() && drawer?.hidden !== false) {
        const transition = document.startViewTransition(apply);
        // Leaving the page mid-fade aborts the transition; that is fine, so don't report it as an error.
        transition.ready.catch(() => {});
        transition.updateCallbackDone.catch(() => {});
        transition.finished.then(done, done);
    }
    else { apply(); done(); }
}

document.addEventListener('click', async (event) => {
    if (event.target.closest('.row-panel [data-drawer-close]')) { closeRowPanel(); return; }
    if (event.target.closest('[data-drawer-close]')) { closeDrawer(); return; }

    if (event.target.closest('[data-panel-close]')) { closeRowPanel(); return; }
    const link = event.target.closest('[data-drawer]');
    if (!link || event.metaKey || event.ctrlKey) return;
    event.preventDefault();

    // A row's own view or edit button opens under the row, inside the table (not from inside a panel).
    const row = link.closest('table tbody tr');
    if (row && !link.hasAttribute('data-force-drawer') && !matchMedia('(max-width: 639px)').matches && !link.closest('.row-panel, #drawer')) { toggleRowPanel(link, row); return; }
    // A popover closes when an action is picked. Its trigger stays reachable by keyboard.
    const menu = link.closest('.row-menu[popover]');
    drawerReturnFocus = menu ? document.querySelector(`[popovertarget="${CSS.escape(menu.id)}"]`) : link;
    const selector = link.dataset.drawer;
    const href = link.getAttribute('href') || '';

    if (href.startsWith('#')) {
        const section = document.querySelector(selector);
        if (section) {
            openDrawer(section, link.dataset.drawerTitle);
            const type = drawerBody.querySelector('[data-payment-type]');
            if (type && link.hasAttribute('data-claim')) {
                type.value = 'discount_claim';
                syncPaymentMethod(type);
            }
        }
        return;
    }

    // Open straight away with placeholders, then fill in the form when it arrives.
    showDrawer(link.dataset.drawerTitle || link.textContent.trim().replace(/\s+/g, ' '));
    loadDrawer(link, selector);
});

document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape' || confirmDialog?.open || document.querySelector('.portal-find[open]')) return; // the popup handles its own Escape
    if (drawer && !drawer.hidden) {
        // Without this, the same key press would also close the "Discard your changes?" popup it opens.
        event.preventDefault();
        closeDrawer();
    } else if (rowPanel?.isConnected) closeRowPanel();
    else setSidebar(false);
});

/*
 * Row panels: a table row's view or edit button (the same data-drawer link) opens its section in a
 * row right under it, inside the table, instead of the side drawer. One open at a time; the button
 * again, Close, Cancel or Escape closes it. Forms in it save in the background like the drawer's:
 * field errors show in the form, and on success the page refreshes in place.
 */
let rowPanel = null;
let rowPanelLink = null;
let rowPanelRequest = 0;

function closeRowPanel({ focus = true } = {}) {
    if (!rowPanel) return;
    rowPanel.remove();
    rowPanel = null;
    rowPanelRequest++;
    rowPanelLink?.setAttribute('aria-expanded', 'false');
    if (focus && rowPanelLink?.isConnected) rowPanelLink.focus({ preventScroll: true });
    rowPanelLink = null;
}

function toggleRowPanel(link, row) {
    const same = rowPanelLink === link;
    closeRowPanel({ focus: false });
    if (same) { link.focus({ preventScroll: true }); return; }

    const columns = [...row.cells].reduce((n, cell) => n + cell.colSpan, 0);
    const title = link.dataset.drawerTitle || link.getAttribute('aria-label') || '';
    rowPanel = Object.assign(document.createElement('tr'), { className: 'row-panel' });
    rowPanel.innerHTML = `<td colspan="${columns}"><div class="row-panel-body" role="region"><div class="row-panel-head"><h3></h3><button type="button" class="btn btn-sm" data-panel-close>Close</button></div><div class="row-panel-content" aria-busy="true"><p class="m-0 text-muted">Loading…</p></div></div></td>`;
    rowPanel.querySelector('h3').textContent = title;
    rowPanel.querySelector('[role=region]').setAttribute('aria-label', title);
    row.after(rowPanel);
    rowPanelLink = link;
    link.setAttribute('aria-expanded', 'true');
    fitRowPanel();

    const request = ++rowPanelRequest;
    const href = link.getAttribute('href') || '';
    const fill = (section) => {
        if (request !== rowPanelRequest) return;
        const content = rowPanel.querySelector('.row-panel-content');
        if (!section) { content.replaceChildren(Object.assign(document.createElement('p'), { className: 'm-0 text-bad', textContent: 'This could not be loaded. Close and try again.' })); content.removeAttribute('aria-busy'); return; }
        const copy = section.cloneNode(true);
        // Same renaming as the drawer, so labels and form="…" fields keep pointing at the copy.
        copy.querySelectorAll('[id]').forEach((el) => { el.id = 'rp-' + el.id; });
        copy.querySelectorAll('label[for]').forEach((el) => { el.htmlFor = 'rp-' + el.htmlFor; });
        copy.querySelectorAll('[list]').forEach((el) => el.setAttribute('list', 'rp-' + el.getAttribute('list')));
        copy.querySelectorAll('[form]').forEach((el) => el.setAttribute('form', 'rp-' + el.getAttribute('form')));
        copy.querySelector('h2, .card-title')?.remove();
        content.removeAttribute('aria-busy');
        content.replaceChildren(...copy.childNodes);
        content.querySelectorAll('[data-permission-form]').forEach(refreshPermissions);
        (content.querySelector('input:not([type=hidden]), select, textarea') || rowPanel.querySelector('[data-panel-close]')).focus({ preventScroll: true });
        rowPanel.scrollIntoView({ block: 'nearest', behavior: reducedMotion() ? 'auto' : 'smooth' });
    };

    if (href.startsWith('#')) { fill(document.querySelector(link.dataset.drawer)); return; }
    fetchPage(link.href)
        .then(({ response, doc }) => fill(response.ok ? doc.querySelector(link.dataset.drawer) : null))
        .catch(() => fill(null));
}

// The panel spans the whole table but stays as wide as the visible part of a table that scrolls sideways.
function fitRowPanel() {
    const body = rowPanel?.querySelector('.row-panel-body');
    const scroller = rowPanel?.closest('table')?.parentElement;
    if (body && scroller) body.style.width = scroller.clientWidth + 'px';
}
window.addEventListener('resize', fitRowPanel);

// Forms inside the drawer, and forms marked data-ajax, post in the background.
drawer?.addEventListener('submit', (event) => {
    if (event.defaultPrevented) return;
    event.preventDefault();
    backgroundSubmit(event.target, true);
});

let savedMark = null;
async function backgroundSubmit(form, inDrawer = false) {
    form.querySelectorAll('input, select, textarea').forEach(clearFieldError);
    form.querySelectorAll('.field-error, [data-form-problem]').forEach((el) => el.remove());
    form.querySelectorAll('[aria-invalid]').forEach((el) => el.removeAttribute('aria-invalid'));
    lockButtons(form, true);
    if (!inDrawer) showLoader(true);

    const fail = (message) => {
        lockButtons(form, false);
        hideLoader();
        if (inDrawer) {
            // dataset can't be set with Object.assign (it is read-only), so mark the box separately.
            const box = Object.assign(document.createElement('div'), { className: 'rounded-[14px] bg-bad-soft px-3.5 py-3 font-semibold text-bad', textContent: message });
            box.dataset.formProblem = '';
            box.setAttribute('role', 'alert');
            form.prepend(box);
        } else toast(message, 'bad');
    };

    try {
        const { response, doc } = await fetchPage(form.action, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json, text/html' } });

        if (response.status === 422 && response.headers.get('content-type')?.includes('json')) {
            const body = JSON.parse(doc.body.textContent || '{}');
            let first;
            const unplaced = [];
            Object.entries(body.errors || {}).forEach(([name, messages]) => {
                const key = name.replace(/\.(\w+)/g, '[$1]');
                const input = form.querySelector(`[name="${key}"], [name="${key}[]"]`);
                if (inDrawer && input && showFieldError(input, messages[0])) first ??= input;
                else unplaced.push(messages[0]);
            });
            if (!first || unplaced.length) fail(unplaced[0] || body.message || 'Please check the form.');
            else lockButtons(form, false);
            if (first) focusField(first);
            return;
        }
        if (!response.ok) {
            if (response.status === 419) return fail('Your session expired. Reload the page and try again.');
            // A refusal the server explains (a closed month is 423 Locked): show its reason.
            let reason = null;
            if (response.headers.get('content-type')?.includes('json')) {
                try { reason = JSON.parse(doc.body.textContent || '{}').message; } catch { reason = null; }
            }
            return fail(reason && response.status < 500 ? reason + ' Nothing was saved.' : 'Something went wrong (' + response.status + '). Nothing was saved.');
        }

        // A business-rule error comes back as the page with an error box and no success message.
        const problem = doc.querySelector('#main [role=alert]');
        if (problem && !doc.querySelector('#main [data-flash-status]')) return fail(problem.textContent.trim().replace(/\s+/g, ' '));

        if (inDrawer) closeDrawer({ force: true });
        hideLoader();
        // A row that saved on its own (e.g. a customer's rep) shows a tick once the page refreshes (M7).
        savedMark = form.dataset.savedMark || null;
        // A save that lands on another page (discard a file → the imports list) is a new history entry.
        // Staying on the same page (issue an invoice, link a name): update in place, no fade.
        const next = new URL(response.url);
        const samePage = next.pathname === location.pathname;
        showSoftPage(doc, next, !samePage, samePage);
    } catch (e) {
        fail('Could not save. Check the connection and try again.');
    }
}

/*
 * The role form: the permission checklist stays consistent while you tick (ticking an action ticks
 * the "view" it needs; unticking a view unticks its actions).
 */
function refreshPermissions(form) {
    const box = form.querySelector('[data-permissions]');
    if (!box) return;

    const boxes = [...box.querySelectorAll('[data-perm]')];
    // An action someone could tick before the role changed still needs its view.
    boxes.filter((cb) => cb.checked && cb.dataset.requires).forEach((cb) => tickPermission(box, cb.dataset.requires, true));

    box.querySelectorAll('[data-perm-group]').forEach((group) => {
        const all = [...group.querySelectorAll('[data-perm]')];
        const on = all.filter((cb) => cb.checked).length;
        const count = group.querySelector('[data-perm-count]');
        count.textContent = `${on} of ${all.length}`;
        count.toggleAttribute('data-some', on > 0);
    });

    const ticked = boxes.filter((cb) => cb.checked).length;
    const summary = box.querySelector('[data-perm-summary]');
    if (summary) {
        summary.textContent = `${ticked} of ${boxes.length} ticked.`;
    }
}

function tickPermission(box, value, on) {
    const cb = box.querySelector(`[data-perm="${value}"]`);
    if (!cb || cb.disabled || cb.checked === on) return;
    cb.checked = on;
    cb.dataset.extra = on ? '1' : '0';
}

document.addEventListener('change', (event) => {
    const form = event.target.closest('[data-permission-form]');
    if (!form) return;
    const cb = event.target.closest('[data-perm]');
    if (cb) {
        const box = cb.closest('[data-permissions]');
        cb.dataset.extra = cb.checked ? '1' : '0';
        if (cb.checked && cb.dataset.requires) tickPermission(box, cb.dataset.requires, true);
        if (!cb.checked) box.querySelectorAll(`[data-requires="${cb.value}"]`).forEach((a) => tickPermission(box, a.value, false));
    }
    refreshPermissions(form);
});

document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-select-group]');
    if (!button) return;
    const group = button.closest('[data-perm-group]');
    const boxes = [...group.querySelectorAll('[data-perm]:not(:disabled)')];
    const on = boxes.some((cb) => !cb.checked);
    boxes.forEach((cb) => { cb.checked = on; cb.dataset.extra = on ? '1' : '0'; });
    drawerDirty = true;
    refreshPermissions(button.closest('[data-permission-form]'));
});

document.querySelectorAll('[data-permission-form]').forEach(refreshPermissions);

/*
 * The person form: the role decides everything. Picking one shows what it can do; "Medical rep" asks
 * which rep it is; owners and reps have no distributor limit to set.
 */
function refreshPerson(form) {
    const value = form.querySelector('[data-role-select]')?.value || '';
    const owner = JSON.parse(form.dataset.ownerRoles || '[]').includes(value);
    form.querySelectorAll('[data-role-summary]').forEach((el) => { el.hidden = el.dataset.roleSummary !== value; });
    form.querySelectorAll('[data-for-type]').forEach((el) => { el.hidden = el.dataset.forType !== (value === 'medical_rep' ? 'medical_rep' : 'staff'); });
    const limits = form.querySelector('[data-hide-for-owner]');
    if (limits) limits.hidden = owner || value === 'medical_rep';
}
document.addEventListener('change', (event) => {
    const form = event.target.closest?.('[data-person-form]');
    if (form && event.target.matches('[data-role-select]')) refreshPerson(form);
});

/*
 * Permission groups collapse (closed by default; each header shows "2 of 4" ticked) and the list can
 * be searched: matching permissions show with their group opened, the rest are hidden while searching.
 */
function showPermGroups(box) {
    const words = (box.querySelector('[data-perm-search]')?.value || '').toLowerCase().split(/\s+/).filter(Boolean);
    let matches = 0;
    box.querySelectorAll('[data-perm-group]').forEach((group) => {
        const name = group.querySelector('.perm-group-name').textContent.toLowerCase();
        let visible = 0;
        group.querySelectorAll('.perm').forEach((perm) => {
            const text = name + ' ' + perm.textContent.toLowerCase();
            perm.hidden = !words.every((w) => text.includes(w));
            if (!perm.hidden) visible++;
        });
        matches += visible;
        const open = words.length ? visible > 0 : group.dataset.open === '1';
        group.hidden = words.length > 0 && visible === 0;
        group.querySelector('[data-perm-group-body]').hidden = !open;
        group.querySelector('[data-perm-group-toggle]').setAttribute('aria-expanded', String(open));
    });
    const empty = box.querySelector('[data-perm-empty]');
    empty.hidden = !words.length || matches > 0;
    empty.textContent = empty.hidden ? '' : `No permission matches “${words.join(' ')}”.`;
    const toggleAll = box.querySelector('[data-perm-toggle-all]');
    toggleAll.hidden = words.length > 0;
    toggleAll.textContent = [...box.querySelectorAll('[data-perm-group]')].every((g) => g.dataset.open === '1') ? 'Collapse all' : 'Expand all';
}

document.addEventListener('click', (event) => {
    const toggle = event.target.closest('[data-perm-group-toggle]');
    const toggleAll = event.target.closest('[data-perm-toggle-all]');
    if (!toggle && !toggleAll) return;
    const box = event.target.closest('[data-permissions]');
    if (toggle) {
        const group = toggle.closest('[data-perm-group]');
        const open = toggle.getAttribute('aria-expanded') !== 'true';
        // Opening or closing one group while searching ends the search, so what you see matches the header.
        const search = box.querySelector('[data-perm-search]');
        if (search.value) { search.value = ''; box.querySelectorAll('[data-perm-group]').forEach((g) => { g.dataset.open = g.querySelector('[data-perm-group-toggle]').getAttribute('aria-expanded') === 'true' ? '1' : g.dataset.open; }); }
        group.dataset.open = open ? '1' : '0';
    } else {
        const open = toggleAll.textContent.trim() === 'Expand all';
        box.querySelectorAll('[data-perm-group]').forEach((g) => { g.dataset.open = open ? '1' : '0'; });
    }
    showPermGroups(box);
});

document.addEventListener('input', (event) => {
    if (event.target.matches('[data-perm-search]')) showPermGroups(event.target.closest('[data-permissions]'));
});

// Enter in the search box must not save the form; Escape clears the search before it would close the drawer.
document.addEventListener('keydown', (event) => {
    const search = event.target.closest?.('[data-perm-search]');
    if (!search) return;
    if (event.key === 'Enter') event.preventDefault();
    if (event.key === 'Escape' && search.value) {
        event.preventDefault();
        event.stopPropagation();
        search.value = '';
        showPermGroups(search.closest('[data-permissions]'));
    }
}, true);

/*
 * Clickable table rows: a row that has a main link (marked data-row-target: Edit, Open, Payslip…)
 * opens it when you click anywhere on the row. Buttons, links and form fields in the row keep
 * working as before, selecting text does not trigger it, and Ctrl/⌘-click opens a new tab.
 * Keyboard users reach the same link with Tab, so nothing depends on the row click.
 */
document.addEventListener('click', (event) => {
    const row = event.target.closest('table.data tbody tr');
    if (!row || event.button !== 0 || event.target.closest('a, button, input, select, textarea, label, summary, form, [popover]')) return;
    if (window.getSelection()?.toString().trim()) return;
    const target = row.querySelector('[data-row-target]');
    if (!target) return;
    if ((event.ctrlKey || event.metaKey) && target.href) window.open(target.href, '_blank', 'noopener');
    else target.click();
});


/*
 * Moving around without reloads. Links and GET forms in the app (sidebar, tabs, filters, search, page
 * numbers, rows) load the next page in the background and swap the content in place, with the sidebar
 * and the month shown in it. Back and Forward work the same way. Downloads, print pages, other sites and
 * anything that isn't an app page (a sign-in page, an error) get a normal page load.
 */
function isSoftTarget(url, from) {
    if (!document.getElementById('main') || url.origin !== location.origin) return false;
    if (/\/(file|export|print|payslip|template)(\/|$)|^\/(login|logout|api)(\/|$)/.test(url.pathname)) return false;
    return Boolean(from) && !from.closest('[data-drawer-source], #drawer, [data-no-soft]');
}

let softRequest = 0;

// Show the new page: scroll to its #hash, keep the place on the same page, start at the top of a new one.
function showSoftPage(doc, url, push, quiet = false, pager = null) {
    // Tabs, page numbers and filters (quiet) keep your place; a new page starts at the top.
    // The directory and an account statement share /ledger but are distinct screens.
    const ledgerChanged = url.pathname === '/ledger'
        && url.searchParams.get('account') !== new URL(currentFetch).searchParams.get('account');
    const samePage = !ledgerChanged && (quiet || url.pathname === location.pathname);
    // Filters, search, tabs and page numbers stay out of the address bar; the history entry keeps them.
    const state = { soft: true, fetch: url.origin + url.pathname + url.search };
    if (push) history.pushState(state, '', cleanAddress(url));
    else history.replaceState(state, '', cleanAddress(url));
    currentFetch = state.fetch;
    setSidebar(false);
    swapPage(doc, url.href, (main) => {
        const target = url.hash && main.querySelector('#' + CSS.escape(url.hash.slice(1)));
        const nav = pager && main.querySelector('[data-pager="' + CSS.escape(pager) + '"]');
        const results = nav?.parentElement.querySelector('.table-wrap, .bill-scroll, [data-results]');
        if (results) {
            results.scrollTop = 0;
            results.scrollIntoView({ block: 'start' });
        } else if (target) {
            target.setAttribute('tabindex', '-1');
            target.focus({ preventScroll: true });
            target.scrollIntoView({ block: 'start' });
        } else if (!samePage) {
            window.scrollTo(0, 0);
        }
        restoreSearch(main);
    }, !quiet);
}

async function softNavigate(url, push = true, quiet = false, pager = null) {
    const id = ++softRequest;
    showLoader(quiet);
    try {
        const { response, doc } = await fetchPage(url.href);
        if (id !== softRequest) return;
        if (!response.ok || !doc.getElementById('main')) { location.assign(response.ok ? response.url : url.href); return; }
        const final = new URL(response.url);
        final.hash = url.hash;
        showSoftPage(doc, final, push, quiet, pager);
    } catch (e) {
        location.assign(url.href);
    } finally {
        if (id === softRequest) hideLoader();
    }
}

document.addEventListener('click', (event) => {
    if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    const a = event.target.closest('a[href]');
    if (a?.getAttribute('href')?.startsWith('#')) return;
    if (!a || a.getAttribute('target') || a.hasAttribute('download') || a.hasAttribute('data-drawer')) return;
    // getAttribute, not .href: links inside SVG charts have no string .href.
    const url = new URL(a.getAttribute('href'), location.href);
    // Only the #hash differs: let the browser jump to it.
    const shown = new URL(currentFetch);
    if (url.pathname === shown.pathname && url.search === shown.search && url.hash) return;
    if (!isSoftTarget(url, a)) return;
    event.preventDefault();
    // Tabs, page numbers and links to the same page update the content in place: no fade, no jump.
    const inPlace = url.pathname === location.pathname || Boolean(a.closest('#main .tabs, #main nav[aria-label="Pages"]'));
    softNavigate(url, true, inPlace, a.closest('[data-pager]')?.dataset.pager);
});

document.addEventListener('submit', (event) => {
    const form = event.target;
    if (event.defaultPrevented || (form.getAttribute('method') || 'get').toLowerCase() !== 'get' || form.hasAttribute('data-upload')) return;
    const url = new URL(form.getAttribute('action') || location.href, location.href);
    if (!isSoftTarget(url, form)) return;
    event.preventDefault();
    url.search = new URLSearchParams(new FormData(form, event.submitter)).toString();
    // Typing in a search box: swap without the fade, so the list keeps up with the typing.
    const typing = document.activeElement?.matches?.('input[type="search"]') && form.contains(document.activeElement);
    rememberSearch(typing ? document.activeElement : null);
    // Filters and searches in the page update it in place; the sidebar month picker reloads the view with a fade.
    softNavigate(url, true, Boolean(form.closest('#main')));
}, true);

// A page opened with filters in its address (a link from outside, a redirect) shows the clean address too.
if (document.getElementById('main')) {
    // Refreshing (F5) keeps the history entry, filters included: show the page with them again.
    const saved = history.state?.fetch;
    history.replaceState({ ...(history.state || {}), soft: true, fetch: currentFetch }, '', cleanAddress(new URL(location.href)));
    if (saved && saved !== currentFetch && new URL(saved).pathname === location.pathname) {
        const url = new URL(saved);
        url.hash = location.hash;
        softNavigate(url, false, true);
    }
}
window.addEventListener('popstate', (event) => {
    // A Back/Forward that only changes the #hash is the browser's own jump.
    const fetchUrl = event.state?.fetch;
    if (!event.state?.soft || !fetchUrl || fetchUrl === currentFetch) return;
    const url = new URL(fetchUrl);
    url.hash = location.hash;
    softNavigate(url, false);
});

document.addEventListener('click', event => {
    const clear = event.target.closest('[data-reset-search]');
    if (!clear) return;
    const input = clear.previousElementSibling;
    input.value = '';
    input.focus();
    input.dispatchEvent(new Event('input', { bubbles: true }));
});

/* Live search: results update while you type (after a short pause), without a reload. The box keeps
 * focus and the cursor; if you kept typing while results loaded, it searches again for the newer text. */
let searchTimer;
let searchState = null;
function rememberSearch(input) {
    searchState = input ? { id: input.id, name: input.name, sent: input.value } : null;
}
function restoreSearch(main) {
    if (!searchState) return;
    const state = searchState;
    searchState = null;
    const input = (state.id && main.querySelector('#' + CSS.escape(state.id))) || main.querySelector(`input[type="search"][name="${state.name}"]`);
    if (!input) return;
    const live = state.typed ?? state.sent;
    input.value = live;
    input.focus({ preventScroll: true });
    input.setSelectionRange(live.length, live.length);
    if (live !== state.sent) queueSearch(input);
}
function queueSearch(input) {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => {
        if (input.isConnected && input.form) input.form.requestSubmit();
    }, 350);
}
document.addEventListener('input', (event) => {
    const input = event.target;
    if (!input.matches?.('#main form input[type="search"]') || (input.form?.getAttribute('method') || 'get').toLowerCase() !== 'get') return;
    // Text typed while the last search is still loading is carried over to the new page.
    if (searchState && searchState.name === input.name) searchState.typed = input.value;
    else queueSearch(input);
});

/* Refresh button in each page banner: loads the same page again in the background. */
document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-refresh]');
    if (!button) return;
    softNavigate(new URL(currentFetch), false);
});

/*
 * Ticking rows for a bulk action (customers: assign a rep to many at once). Inside [data-select-scope]:
 * [data-select-all] ticks every [data-select-row] on the page, [data-selected-count] says how many are
 * ticked, and [data-needs-selection] buttons stay disabled until at least one is.
 */
function refreshSelection(scope) {
    const rows = [...scope.querySelectorAll('[data-select-row]')];
    const ticked = rows.filter((box) => box.checked).length;
    scope.querySelectorAll('[data-selected-count]').forEach((el) => { el.textContent = ticked ? `${ticked} selected` : el.dataset.empty; });
    scope.querySelectorAll('[data-needs-selection]').forEach((button) => { button.disabled = ticked === 0; });
    const mobile = scope.querySelector('[data-mobile-select]');
    if (mobile) {
        mobile.checked = rows.length > 0 && ticked === rows.length;
        mobile.indeterminate = ticked > 0 && ticked < rows.length;
    }
    const all = scope.querySelector('[data-select-all]');
    if (all) {
        all.checked = ticked > 0 && ticked === rows.length;
        all.indeterminate = ticked > 0 && ticked < rows.length;
    }
}

document.addEventListener('change', (event) => {
    const scope = event.target.closest('[data-select-scope]');
    if (!scope) return;
    if (event.target.matches('[data-mobile-select]')) {
        const master = scope.querySelector('[data-select-all]');
        master.checked = event.target.checked;
        master.dispatchEvent(new Event('change', { bubbles: true }));
    }
    if (event.target.matches('[data-select-all]')) scope.querySelectorAll('[data-select-row]').forEach((box) => { box.checked = event.target.checked; });
    if (event.target.matches('[data-select-all], [data-select-row]')) {
        // Manual changes return to page selection. Never submit unseen IDs from a prior "all matching".
        scope.querySelectorAll('input[data-matching]').forEach(input => input.remove());
        const matching = scope.querySelector('[data-select-matching]');
        if (matching) matching.hidden = false;
        refreshSelection(scope);
    }
});

// "+ 2nd rep" and the like: shows a hidden field next to it and moves focus there.
document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-reveal]');
    if (!button) return;
    const target = button.closest('form, td, section')?.querySelector(button.dataset.reveal) || document.querySelector(button.dataset.reveal);
    if (!target) return;
    target.hidden = false;
    button.hidden = true;
    target.focus();
});

// Filter the account list locally, leaving the open statement unchanged until an account is chosen.
document.addEventListener('input', (event) => {
    const input = event.target;
    if (!input.matches('[data-find-account]')) return;
    const list = input.closest('nav').querySelector('[data-account-list]');
    const term = input.value.trim().toLowerCase();
    for (const item of list.querySelectorAll('[data-account-name]')) {
        item.hidden = !item.dataset.accountName.toLowerCase().includes(term);
    }
    list.querySelector('[data-account-empty]').hidden = Boolean(list.querySelector('[data-account-name]:not([hidden])'));
});

// Keep the unused method out of validation and submission, preserving entries if the user switches back.
function syncReceipt(form) {
    const csv = form.elements.entry.value === 'csv';
    const upload = form.querySelector('[data-receipt-file]');
    const lines = form.querySelector('[data-receipt-lines]');
    upload.disabled = upload.hidden = !csv;
    lines.disabled = lines.hidden = csv;
    upload.querySelector('input').required = csv;
    lines.querySelectorAll('[data-required]').forEach(field => field.required = !csv);
}
document.addEventListener('change', (event) => {
    if (event.target.matches('[data-receipt-mode] input')) syncReceipt(event.target.form);
});

/*
 * Rows added and removed in a form (invoices and deliveries): data-add-row="#tbody" data-template="#template" copies
 * the template, numbering its fields with a fresh index; data-remove-row takes its row out (the last
 * row is emptied instead, so there is always one to type in).
 */
let rowIndex = 1000;
document.addEventListener('click', (event) => {
    const add = event.target.closest('[data-add-row]');
    if (add) {
        const body = add.form.querySelector(add.dataset.addRow);
        const template = add.form.querySelector(add.dataset.template);
        if (!body || !template) return;
        while (document.getElementById('l-' + rowIndex + '-p')) rowIndex++;
        const index = String(rowIndex++);
        const html = template.innerHTML.replaceAll('__i__', index);
        body.insertAdjacentHTML('beforeend', html);
        body.lastElementChild.querySelectorAll('[data-required]').forEach(field => field.required = true);
        applyInvoiceKind(add.form);
        priceInvoice(add.form);
        if (add.hasAttribute('data-auto-line')) return;
        const field = body.lastElementChild?.querySelector('select, input');
        if (add.form.id === 'invoice-form') focusPicker(field);
        else field?.focus();
        return;
    }
    const remove = event.target.closest('[data-remove-row]');
    if (remove) {
        const row = remove.closest('[data-row]');
        if (!row) return;
        const form = remove.form;
        if (row.parentElement.querySelectorAll('[data-row]').length > 1) row.remove();
        else row.querySelectorAll('input, select').forEach((f) => { f.value = ''; f.tomselect?.clear(); });
        priceInvoice(form);
    }
});

document.documentElement.classList.add('bill-enhanced');
setupInvoice(document);
setupCards(document);
setupBusiness(document);
// Invoice, return invoice or transfer out: the heading and the Issue button say which one is being made.
// A transfer out posts to its own address and has no "Bill to" or bonus, and its comment is required.
function applyInvoiceKind(form) {
    const radio = form?.querySelector('input[data-kind-label]:checked');
    if (!radio) return;
    const transfer = radio.dataset.transfer === '1';
    const warranty = form.querySelector('[data-warranty]');
    if (warranty) {
        warranty.hidden = radio.value !== 'invoice';
        const checkbox = warranty.querySelector('input[name="warranty"]');
        if (checkbox) checkbox.disabled = warranty.hidden;
    }
    if (radio.dataset.action) form.action = radio.dataset.action;
    form.querySelectorAll('[data-account-only]').forEach((el) => {
        el.hidden = transfer;
        el.querySelectorAll('input, select').forEach((f) => { f.disabled = transfer; transfer ? f.tomselect?.disable() : f.tomselect?.enable(); });
    });
    form.querySelectorAll('[data-transfer-only]').forEach((el) => { el.hidden = !transfer; });
    form.querySelectorAll('[data-transfer-required]').forEach((f) => {
        f.required = transfer;
        f.placeholder = transfer ? (f.dataset.transferPlaceholder || '') : '';
    });
    form.querySelectorAll('[data-confirm-transfer]').forEach((b) => { b.dataset.confirm = transfer ? b.dataset.confirmTransfer : b.dataset.confirmAccount; });
}
// Invoice form: picking a direct customer fills in their own medical rep (it can still be changed).
document.addEventListener('change', (event) => {
    const account = event.target;
    if (account?.name !== 'account' || !account.form) return;
    const rep = account.form.querySelector('[data-invoice-rep]');
    // A direct customer's own rep, or the rep on the distributor's last invoice (it can still be changed).
    const own = account.selectedOptions?.[0]?.dataset.rep;
    if (rep) { rep.tomselect ? rep.tomselect.setValue(own || '', true) : (rep.value = own || ''); rep.dispatchEvent(new Event('change', { bubbles: true })); }
});
// Invoice form: show the chosen account's balance today (as on the accounts list), so a large one is seen before billing more.
document.addEventListener('change', (event) => {
    const account = event.target;
    if (account?.name !== 'account' || !account.form) return;
    const note = account.form.querySelector('[data-account-balance]');
    if (!note) return;
    const raw = account.selectedOptions?.[0]?.dataset.balance;
    note.hidden = raw === undefined;
    if (raw === undefined) return;
    const balance = parseFloat(raw);
    const rs = (n) => 'Rs ' + Math.abs(n).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    note.textContent = balance > 0 ? 'Outstanding today: ' + rs(balance) : (balance < 0 ? 'Paid in advance: ' + rs(balance) : 'Nothing outstanding today');
    note.classList.toggle('text-warn', balance > 0);
    note.classList.toggle('text-muted', balance <= 0);
});
// Invoice lines: picking a product fills its earliest-expiry batch in stock; a batch typed by hand keeps its own
// expiry. Both can still be changed. Returns and transfers are left blank (the goods' own batch is typed in).
document.addEventListener('change', (event) => {
    const field = event.target;
    const form = field.form;
    const row = field.closest?.('#invoice-lines tr');
    if (form?.id !== 'invoice-form' || !row) return;
    const batch = row.querySelector('[name$="[batch_number]"]');
    const expiry = row.querySelector('[name$="[expiry_date]"]');
    const product = row.querySelector('select[name$="[product_id]"]');
    if (!batch || !expiry || batch.disabled) return;
    const batches = JSON.parse(form.dataset.batches || '{}')[product.value] || [];
    // The expiry field is a date picker: set it through the picker so the shown dd-mm-yyyy updates too.
    const setExpiry = (value) => { if (expiry._flatpickr) expiry._flatpickr.setDate(value || null, false); else expiry.value = value || ''; };
    if (field === product) {
        if (product.value) batch.setAttribute('list', 'batches-' + product.value); else batch.removeAttribute('list');
        if (form.elements.kind?.value !== 'invoice' || (batch.value && !batch.dataset.auto)) return;
        batch.value = batches[0]?.batch || '';
        setExpiry(batches[0]?.expiry);
        batch.dataset.auto = batches[0] ? '1' : '';
        if (batches[0]) row.querySelector('[data-batch]').open = true;
    } else if (field === batch) {
        delete batch.dataset.auto;
        const known = batches.find((b) => b.batch === batch.value.trim());
        if (known) setExpiry(known.expiry);
    }
});
document.addEventListener('change', (event) => {
    const radio = event.target.closest?.('input[data-kind-label]');
    if (!radio) return;
    const form = radio.form;
    applyInvoiceKind(form);
    priceInvoice(form);
    form?.closest('section')?.querySelectorAll('[data-kind-text]').forEach((el) => { el.textContent = (el.dataset.kindPrefix || '') + radio.dataset.kindLabel; });
    form?.querySelectorAll('input[data-kind-label]').forEach((r) => {
        const box = r.closest('label');
        box?.classList.toggle('border-accent', r.checked);
        box?.classList.toggle('bg-soft', r.checked);
        box?.classList.toggle('border-field-line', !r.checked);
    });
});

// Print / Export menus: close when clicking elsewhere or pressing Escape.
document.addEventListener('click', (event) => {
    document.querySelectorAll('details.menu[open]').forEach((menu) => { if (!menu.contains(event.target)) menu.open = false; });
});
document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') document.querySelectorAll('details.menu[open]').forEach((menu) => { menu.open = false; });
});

// A live search over a list (Ledger accounts): hides the items whose text doesn't match.
document.addEventListener('input', (event) => {
    const input = event.target.closest?.('[data-filter-list]');
    if (!input) return;
    const list = document.querySelector(input.dataset.filterList);
    if (!list) return;
    const term = input.value.trim().toLowerCase();
    let shown = 0;
    list.querySelectorAll('[data-filter-item]').forEach((item) => {
        const match = !term || item.textContent.toLowerCase().includes(term);
        item.hidden = !match;
        if (match) shown += 1;
    });
    const empty = list.parentElement.querySelector('[data-filter-empty]');
    if (empty) empty.hidden = shown > 0;
});

// The Ledger Period control: a choice applies at once; Custom shows From and To, which apply when changed.
document.addEventListener('change', (event) => {
    const form = event.target.closest?.('[data-period-form]');
    if (!form) return;
    const custom = form.querySelector('[data-period-custom]');
    if (event.target.matches('[data-period-choice]')) {
        const isCustom = event.target.value === 'custom';
        custom.hidden = !isCustom;
        custom.querySelectorAll('input').forEach((input) => { input.disabled = !isCustom; });
        if (isCustom) { custom.querySelector('input:not([type=hidden])')?.focus(); return; }
    } else if (!custom?.contains(event.target)) {
        return;
    }
    form.requestSubmit();
});


document.addEventListener('click', event => {
    const toggle = event.target.closest('.book-filter-toggle, .register-filter-toggle');
    if (toggle) toggle.setAttribute('aria-expanded', String(toggle.getAttribute('aria-expanded') !== 'true'));
});

function syncPaymentMethod(type) {
    const method = type.form.querySelector('[data-payment-method]');
    const claim = type.value !== 'payment';
    const collector = type.form.elements.collected_by;
    if (collector) {
        collector.disabled = claim;
        if (collector.tomselect) claim ? collector.tomselect.disable() : collector.tomselect.enable();
        collector.parentElement.hidden = claim;
    }
    refreshMatching(type.form);
    method.disabled = claim;
    method.parentElement.hidden = claim;
    method.required = !claim;
    if (!claim && !method.value) method.value = 'bank';
}
document.addEventListener('change', event => {
    if (event.target.matches('[data-payment-type]')) syncPaymentMethod(event.target);
});

// Record payment or claim: what the account will owe once this amount is recorded, as it is typed.
document.addEventListener('input', (event) => {
    const input = event.target.closest?.('[data-reduces-balance]');
    if (!input) return;
    const box = input.form?.querySelector('[data-balance]');
    const out = box?.querySelector('[data-after]');
    if (!out) return;
    const amount = parseFloat(input.value);
    if (!amount || !input.validity.valid) { out.textContent = ''; return; }
    const after = parseFloat(box.dataset.balance) - amount;
    const balance = Math.abs(after).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    out.textContent = after === 0 ? 'After saving · Settled' : `After saving · Rs ${balance} ${after < 0 ? 'paid in advance' : 'outstanding'}`;
});


// New invoice: the next line appears once the last line has a product, so the form starts with one (M2).
document.addEventListener('change', (event) => {
    const select = event.target.closest?.('#invoice-lines select');
    if (!select?.value) return;
    const body = select.closest('#invoice-lines');
    const last = body.querySelector('[data-row]:last-of-type');
    if (!last?.contains(select)) return;
    const add = body.closest('form')?.querySelector('[data-add-row="#invoice-lines"]');
    if (!add) return;
    const keep = document.activeElement;
    add.setAttribute('data-auto-line', '');
    add.click();
    add.removeAttribute('data-auto-line');
    // Stay on the line being filled: Units is next, not the new empty line.
    (select.closest('[data-row]').querySelector('input[name$="[units]"]') ?? keep)?.focus();
});

// Distributor customers: tick every customer that matches the filters, not just this page (M7).
document.addEventListener('click', (event) => {
    const button = event.target.closest?.('[data-select-matching]');
    if (!button) return;
    const form = document.getElementById(button.dataset.selectMatching);
    if (!form) return;
    form.querySelectorAll('input[data-matching]').forEach((i) => i.remove());
    JSON.parse(button.dataset.ids || '[]').forEach((id) => {
        if (document.querySelector(`input[name="customers[]"][value="${id}"][form="${form.id}"]`)) return;
        form.append(Object.assign(document.createElement('input'), { type: 'hidden', name: 'customers[]', value: id }));
        form.lastElementChild.dataset.matching = '';
    });
    const scope = form.closest('[data-select-scope]');
    scope.querySelectorAll('[data-select-row]').forEach(box => { box.checked = true; });
    refreshSelection(scope);
    const count = form.querySelector('[data-selected-count]');
    if (count) count.textContent = `All ${button.dataset.total} matching ticked`;
    form.querySelector('[data-needs-selection]')?.removeAttribute('disabled');
    button.hidden = true;
});

document.addEventListener('click', (event) => {
    if (!event.target.closest('[data-expand-to-period]')) return;
    const month = document.getElementById('period');
    month?.focus();
    try { month?.showPicker?.(); } catch { /* The focussed input remains keyboard accessible. */ }
});


// Ledger statement: "Show details" brings back the full narration; remembered on this device.
function applyStatementDetails(root = document) {
    const box = root.querySelector?.('[data-stmt-details]');
    if (!box) return;
    let on = false;
    try { on = localStorage.getItem('pharmic-stmt-details') === '1'; } catch (e) { /* storage blocked: default compact */ }
    box.checked = on;
    box.closest('[data-stmt]')?.classList.toggle('stmt-compact', !on);
}
document.addEventListener('change', (event) => {
    const box = event.target.closest?.('[data-stmt-details]');
    if (!box) return;
    try { localStorage.setItem('pharmic-stmt-details', box.checked ? '1' : '0'); } catch (e) { /* not kept */ }
    box.closest('[data-stmt]')?.classList.toggle('stmt-compact', !box.checked);
});
applyStatementDetails();

// Keep the directory layout when search, pagination or Back replaces the page.
function restoreLedgerColumns(root = document) {
    const box = root.querySelector('.book-more input');
    if (!box) return;
    const key = 'pharmic-ledger-columns';
    try { box.checked = localStorage.getItem(key) === 'expanded'; } catch { /* storage unavailable */ }
    box.addEventListener('change', () => {
        try { localStorage.setItem(key, box.checked ? 'expanded' : 'compact'); } catch { /* optional preference */ }
    });
}
restoreLedgerColumns();

// Company settings: show the chosen logo before saving.
document.addEventListener('change', (event) => {
    const input = event.target.closest?.('[data-logo-input]');
    const file = input?.files?.[0];
    if (!file || !file.type.startsWith('image/')) return;
    const preview = input.form.querySelector('[data-logo-preview]');
    if (preview) preview.src = URL.createObjectURL(file);
});

// New invoice / transfer out: each product line needs units (or bonus) before the form is sent. The same
// rule the server applies, said under the line, so nobody waits for a round trip to learn it.
// Lines are sent numbered 0, 1, 2… in the order shown (rows added later carry 1000+), so the server's
// "Line 3" is the third row on screen and its message comes back under that row.
function renumberInvoiceLines(body) {
    [...body.querySelectorAll('[data-row]')].forEach((row, i) => {
        row.querySelectorAll('[name^="lines["]').forEach((el) => { el.name = el.name.replace(/^lines\[[^\]]+\]/, `lines[${i}]`); });
    });
}

function checkInvoiceLines(form) {
    const body = form?.querySelector('#invoice-lines');
    if (!body) return true;
    renumberInvoiceLines(body);
    const transfer = form.querySelector('input[name="kind"]:checked')?.value === 'transfer_out';
    let first = null;
    [...body.querySelectorAll('[data-row]')].forEach((row, index) => {
        row.querySelector('[data-line-error-js]')?.remove();
        const units = row.querySelector('input[name$="[units]"]');
        units?.removeAttribute('aria-invalid');
        if (!row.querySelector('select')?.value) return; // a blank line is left out, as on the server
        const u = parseFloat(units?.value) || 0;
        const b = transfer ? 0 : parseFloat(row.querySelector('input[name$="[bonus]"]')?.value) || 0;
        if (u + b > 0) return;
        const note = Object.assign(document.createElement('p'), {
            className: 'field-error mt-1.5',
            id: `line-${index}-js-error`,
            textContent: transfer ? `Line ${index + 1}: enter the units transferred out.` : `Line ${index + 1}: enter units or bonus.`,
        });
        note.dataset.lineErrorJs = '';
        row.querySelector('[data-line-error]')?.remove();
        row.querySelector('td')?.append(note);
        units?.setAttribute('aria-invalid', 'true');
        units?.setAttribute('aria-describedby', note.id);
        first ??= units;
    });
    if (first) {
        first.focus({ preventScroll: true });
        first.scrollIntoView({ block: 'center', behavior: 'smooth' });
        return false;
    }
    return true;
}
// Runs before the confirm dialog and before the form is sent (button click or Enter).
document.addEventListener('click', (event) => {
    const button = event.target.closest?.('button[name="action"], button[type="submit"], form button:not([type])');
    if (!button?.form?.querySelector('#invoice-lines')) return;
    if (!checkInvoiceLines(button.form)) { event.preventDefault(); event.stopImmediatePropagation(); }
}, true);
document.addEventListener('submit', (event) => {
    if (event.target.querySelector?.('#invoice-lines') && !checkInvoiceLines(event.target)) { event.preventDefault(); event.stopImmediatePropagation(); }
}, true);
// Fixing a line clears its message.
document.addEventListener('input', (event) => {
    const row = event.target.closest?.('#invoice-lines [data-row]');
    if (!row) return;
    const u = parseFloat(row.querySelector('input[name$="[units]"]')?.value) || 0;
    const b = parseFloat(row.querySelector('input[name$="[bonus]"]')?.value) || 0;
    if (u + b > 0) {
        row.querySelectorAll('[data-line-error-js], [data-line-error]').forEach((n) => n.remove());
        row.querySelector('input[name$="[units]"]')?.removeAttribute('aria-invalid');
    }
});

// A native popover stays above the table's scrolling container.
document.addEventListener('click', event => {
    const toggle = event.target.closest('button[popovertarget]');
    const menu = toggle?.popoverTargetElement;
    if (menu?.matches('.row-menu')) {
        const rect = toggle.getBoundingClientRect();
        menu.style.left = Math.max(8, rect.right - 195) + 'px';
        const below = window.innerHeight - rect.bottom > 180;
        menu.style.top = below ? rect.bottom + 4 + 'px' : 'auto';
        menu.style.bottom = below ? 'auto' : window.innerHeight - rect.top + 4 + 'px';
    }
    if (event.target.closest('a,button')) event.target.closest('.row-menu')?.hidePopover();
}, true);
