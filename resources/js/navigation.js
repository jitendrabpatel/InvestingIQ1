/**
 * Menu behaviour and scroll position: collapsible menu groups, the menu filter, section tabs,
 * "Back" links, back-to-top, and returning to the same place in a list.
 */

const readJson = (storage, key, fallback) => {
    try {
        return JSON.parse(storage.getItem(key)) ?? fallback;
    } catch {
        return fallback;
    }
};

const writeJson = (storage, key, value) => {
    try {
        storage.setItem(key, JSON.stringify(value));
    } catch {
        // Private browsing or full storage: the page still works, it just does not remember.
    }
};

/* Menu groups and filter (the sidebar and the phone drawer are separate copies). */
const GROUPS_KEY = 'menu-groups';

const applyGroupState = () => {
    const saved = readJson(window.localStorage, GROUPS_KEY, {});
    document.querySelectorAll('[data-menu-group]').forEach((group) => {
        const open = group.hasAttribute('data-current') || (saved[group.dataset.menuGroup] ?? group.dataset.defaultOpen === '1');
        group.querySelector('[data-menu-heading]')?.setAttribute('aria-expanded', String(open));
    });
};

applyGroupState();

document.querySelectorAll('[data-menu-heading]').forEach((heading) => {
    heading.addEventListener('click', () => {
        const group = heading.closest('[data-menu-group]');
        const open = heading.getAttribute('aria-expanded') !== 'true';
        heading.setAttribute('aria-expanded', String(open));
        writeJson(window.localStorage, GROUPS_KEY, { ...readJson(window.localStorage, GROUPS_KEY, {}), [group.dataset.menuGroup]: open });
    });
});

document.querySelectorAll('[data-menu]').forEach((menu) => {
    const input = menu.querySelector('[data-menu-filter]');
    const empty = menu.querySelector('[data-menu-empty]');

    const filter = () => {
        const term = input.value.trim().toLowerCase();
        let matches = 0;
        menu.querySelectorAll('[data-menu-group]').forEach((group) => {
            let inGroup = 0;
            group.querySelectorAll('[data-menu-text]').forEach((link) => {
                const match = link.dataset.menuText.includes(term);
                link.classList.toggle('hidden', !match);
                inGroup += match ? 1 : 0;
            });
            group.classList.toggle('hidden', inGroup === 0);
            if (term !== '') {
                group.querySelector('[data-menu-heading]')?.setAttribute('aria-expanded', 'true');
            }
            matches += inGroup;
        });
        empty?.classList.toggle('hidden', matches > 0);
        if (term === '') {
            applyGroupState();
        }
    };

    input?.addEventListener('input', filter);
    input?.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
            event.preventDefault();
            menu.querySelector('[data-menu-group]:not(.hidden) [data-menu-text]:not(.hidden)')?.click();
        }
    });
});

/* The sidebar keeps its own scroll position from page to page. */
const sidebar = document.getElementById('app-sidebar');
if (sidebar) {
    sidebar.scrollTop = Number(window.sessionStorage.getItem('sidebar-scroll') ?? 0);
    window.addEventListener('pagehide', () => window.sessionStorage.setItem('sidebar-scroll', String(sidebar.scrollTop)));
    sidebar.querySelector('[aria-current="page"]')?.scrollIntoView({ block: 'nearest' });
}

/* Bring the current section tab into view without moving the page. */
document.querySelectorAll('[data-section-tabs]').forEach((tabs) => {
    const active = tabs.querySelector('[data-active]');
    if (active) {
        tabs.scrollLeft += active.getBoundingClientRect().left - tabs.getBoundingClientRect().left - (tabs.clientWidth - active.offsetWidth) / 2;
    }
});

/* "Back" returns through history, so the list comes back with its filters and position. */
document.querySelectorAll('[data-back-link]').forEach((link) => {
    link.addEventListener('click', (event) => {
        if (window.history.length > 1 && document.referrer.startsWith(window.location.origin)) {
            event.preventDefault();
            window.history.back();
        }
    });
});

/* Back to top, shown once a screen or so has been scrolled past. No scroll listener is needed. */
const topButton = document.querySelector('[data-back-to-top]');
if (topButton && 'IntersectionObserver' in window) {
    const sentinel = document.createElement('div');
    sentinel.style.cssText = 'position:absolute;top:0;left:0;width:1px;height:600px;pointer-events:none;';
    document.body.prepend(sentinel);
    new IntersectionObserver(([entry]) => {
        topButton.classList.toggle('hidden', entry.isIntersecting);
        topButton.classList.toggle('flex', !entry.isIntersecting);
    }).observe(sentinel);
    topButton.addEventListener('click', () => window.scrollTo({ top: 0, behavior: 'smooth' }));
}

/*
 * Scroll position. A new page starts at the top. Going back (or forward, or reloading) returns to the
 * same place, including inside long tables and with the same phone rows opened. Changing a filter on
 * the page you are on keeps you where you were.
 */
const PANES = '.data-table-region, #matrix-scroll-wrapper';
const pageKey = () => `scroll:${window.location.pathname}${window.location.search}`;
const KEEP_KEY = 'scroll-keep';

window.history.scrollRestoration = 'manual';

window.addEventListener('pagehide', () => {
    writeJson(window.sessionStorage, pageKey(), {
        y: window.scrollY,
        panes: Array.from(document.querySelectorAll(PANES), (pane) => [pane.scrollLeft, pane.scrollTop]),
        rows: Array.from(document.querySelectorAll('tr[data-mobile-expanded]'), (row, index) => (row.dataset.mobileExpanded === 'true' ? index : null))
            .filter((index) => index !== null),
        shown: Array.from(document.querySelectorAll('[data-data-table]'), (table) => table.querySelectorAll('tbody tr:not(.row-deferred)').length),
    });
});

const keepPosition = (url) => {
    if (url.origin === window.location.origin && url.pathname === window.location.pathname && !url.searchParams.has('page')) {
        writeJson(window.sessionStorage, KEEP_KEY, { path: url.pathname, y: window.scrollY });
    }
};

document.addEventListener('click', (event) => {
    const link = event.target instanceof Element ? event.target.closest('#app-main a[href]') : null;
    if (link && event.button === 0 && !event.ctrlKey && !event.metaKey && !event.shiftKey && link.target !== '_blank' && !link.getAttribute('href').startsWith('#')) {
        keepPosition(new URL(link.href, window.location.href));
    }
});

document.addEventListener('submit', (event) => {
    const form = event.target;
    if (form instanceof HTMLFormElement && form.method.toLowerCase() === 'get' && form.closest('#app-main, [data-filter-panel]')) {
        keepPosition(new URL(form.action, window.location.href));
    }
});

// form.submit() from an "onchange" handler fires no submit event, so watch the change itself.
document.addEventListener('change', (event) => {
    const form = event.target instanceof Element ? event.target.closest('#app-main form, [data-filter-panel] form') : null;
    if (form && form.method.toLowerCase() === 'get') {
        keepPosition(new URL(form.action, window.location.href));
    }
}, true);

const jumpTo = (y) => window.scrollTo({ top: y, behavior: 'instant' });

document.addEventListener('DOMContentLoaded', () => {
    const type = performance.getEntriesByType('navigation')[0]?.type;
    const keep = readJson(window.sessionStorage, KEEP_KEY, null);
    window.sessionStorage.removeItem(KEEP_KEY);

    let y = null;
    if (type === 'back_forward' || type === 'reload') {
        const saved = readJson(window.sessionStorage, pageKey(), null);
        if (saved) {
            document.querySelectorAll('[data-data-table]').forEach((table, index) => {
                table.dispatchEvent(new CustomEvent('iq:show-rows', { detail: saved.shown?.[index] ?? 0 }));
            });
            const rows = document.querySelectorAll('tr[data-mobile-expanded]');
            saved.rows.forEach((index) => rows[index]?.querySelector('[data-mobile-row-toggle]')?.click());
            document.querySelectorAll(PANES).forEach((pane, index) => {
                const [left, top] = saved.panes[index] ?? [0, 0];
                pane.scrollTo({ left, top, behavior: 'instant' });
            });
            y = saved.y;
        }
    } else if (keep?.path === window.location.pathname && window.location.hash === '') {
        y = keep.y;
    }

    if (y !== null && y > 0) {
        jumpTo(y);
        // Charts and fonts can still change the height; settle once everything has loaded.
        window.addEventListener('load', () => jumpTo(y), { once: true });
    }
});
