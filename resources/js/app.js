import { preferences, showMenuSection } from './navigation.js';

const rememberPreference = (key, value) => {
    try {
        preferences?.setItem(key, value);
    } catch {
        // Continue with this page's settings if the storage quota is exhausted.
    }
};

const root = document.documentElement;
const sidebarStorageKey = 'sidebar-collapsed';
const modalReturnFocus = new WeakMap();

window.toggleTheme = () => {
    const isDark = root.classList.toggle('dark');
    const theme = isDark ? 'dark' : 'light';
    rememberPreference('theme', theme);
    if (window.displayPrefs) {
        window.displayPrefs.theme = theme;
        root.setAttribute('data-theme', theme);
    }

    // Signed in: remember the choice on the account so every device follows it.
    if (window.displayThemeUrl) {
        fetch(window.displayThemeUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
            },
            body: JSON.stringify({ theme }),
        }).catch(() => {});
    }

    if (typeof window.showToast === 'function') {
        window.showToast(`Switched to ${isDark ? 'Dark' : 'Light'} Mode`, 'success');
    }
};

const sidebarToggle = document.querySelector('[data-sidebar-toggle]');
const setSidebarCollapsed = (collapsed) => {
    root.classList.toggle('sidebar-collapsed', collapsed);
    sidebarToggle?.setAttribute('aria-expanded', String(!collapsed));
    sidebarToggle?.setAttribute('aria-label', collapsed ? 'Expand sidebar' : 'Collapse sidebar');
};

setSidebarCollapsed(preferences?.getItem(sidebarStorageKey) === 'true');
sidebarToggle?.addEventListener('click', () => {
    const collapsed = !root.classList.contains('sidebar-collapsed');
    setSidebarCollapsed(collapsed);
    rememberPreference(sidebarStorageKey, String(collapsed));
});

const drawer = document.getElementById('mobile-nav-drawer');
const drawerPanel = drawer?.querySelector('[data-drawer-panel]');
let drawerReturnFocus;
const syncBodyScrollLock = () => {
    const modalOpen = Boolean(document.querySelector('[data-ui-modal]:not(.hidden)'));
    const mobileDrawerOpen = Boolean(drawer && !drawer.classList.contains('hidden'));
    const mobileFilterOpen = window.matchMedia('(max-width: 767px)').matches
        && Boolean(document.querySelector('[data-filter-toggle][aria-expanded="true"]'));
    document.body.classList.toggle('overflow-hidden', modalOpen || mobileDrawerOpen || mobileFilterOpen);
};

const setDrawerOpen = (open, section = 'Menu') => {
    if (!drawer || !drawerPanel) {
        return;
    }

    if (open && !drawer.classList.contains('hidden')) {
        return;
    }

    if (open) {
        showMenuSection(section);
        drawerReturnFocus = document.activeElement instanceof HTMLElement ? document.activeElement : null;
    }
    drawer.classList.toggle('hidden', !open);
    drawer.setAttribute('aria-hidden', String(!open));
    drawerPanel.classList.toggle('-translate-x-full', !open);
    syncBodyScrollLock();
    document.querySelectorAll('[data-drawer-open]').forEach((button) => {
        button.setAttribute('aria-expanded', String(open && (button.dataset.drawerOpen || 'Menu') === section));
    });

    if (open) {
        drawerPanel.querySelector('[data-drawer-close]')?.focus();
        const scroll = drawerPanel.querySelector('[data-drawer-scroll]');
        const current = scroll.querySelector('[aria-current="page"]');
        scroll.scrollTop = current?.offsetParent && section === 'Menu' ? Math.max(0, current.offsetTop - scroll.clientHeight / 2) : 0;
    } else {
        drawerReturnFocus?.focus();
        drawerReturnFocus = null;
    }
};

const installButton = drawer?.querySelector('[data-install-app]');
const fullscreenButton = drawer?.querySelector('[data-fullscreen]');
const installHelp = document.getElementById('install-help');
if (installButton && fullscreenButton && installHelp) {
    let installPrompt;
    const standalone = matchMedia('(display-mode: standalone)');
    const setHelp = (message = '') => {
        installHelp.textContent = message;
        installHelp.hidden = !message;
        installButton.setAttribute('aria-expanded', String(Boolean(message)));
    };
    const updateAppControls = () => {
        installButton.hidden = standalone.matches || Boolean(navigator.standalone);
        fullscreenButton.hidden = !document.fullscreenEnabled;
        fullscreenButton.textContent = document.fullscreenElement ? 'Exit full screen' : 'Full screen';
    };
    updateAppControls();
    standalone.addEventListener('change', updateAppControls);
    document.addEventListener('fullscreenchange', updateAppControls);
    window.addEventListener('beforeinstallprompt', (event) => {
        // Leave the browser's own installation controls available on desktop.
        if (!matchMedia('(max-width: 1023px)').matches) return;
        event.preventDefault();
        installPrompt = event;
        installButton.hidden = false;
    });
    window.addEventListener('appinstalled', () => {
        installPrompt = null;
        installButton.hidden = true;
        setHelp('InvestingIQ installed. Open it from your home screen.');
    });
    installButton.addEventListener('click', async () => {
        if (installPrompt) {
            const prompt = installPrompt;
            installPrompt = null;
            setHelp();
            try {
                await prompt.prompt();
                return;
            } catch {
                // The prompt may expire while the menu is open.
            }
        }
        if (!installHelp.hidden) {
            setHelp();
        } else if (!window.isSecureContext) {
            setHelp('Open InvestingIQ over HTTPS to install the app.');
        } else if (/iPhone|iPad|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1)) {
            setHelp('In Safari, tap Share → Add to Home Screen. Turn on Open as Web App if shown, then tap Add.');
        } else {
            setHelp('Open the browser menu and choose Add to Home screen or Install app. Choose Install if prompted, then launch InvestingIQ from the new icon.');
        }
    });
    fullscreenButton.addEventListener('click', async () => {
        try {
            if (document.fullscreenElement) {
                await document.exitFullscreen();
            } else {
                await document.documentElement.requestFullscreen({ navigationUI: 'hide' });
            }
            setDrawerOpen(false);
        } catch {
            setHelp('Full screen is unavailable in this browser. Try opening InvestingIQ from your home screen.');
        }
    });
}

document.querySelectorAll('[data-drawer-open]').forEach((button) => {
    button.addEventListener('click', () => setDrawerOpen(true, button.dataset.drawerOpen || 'Menu'));
});

document.querySelectorAll('[data-drawer-close]').forEach((button) => {
    button.addEventListener('click', () => setDrawerOpen(false));
});

window.matchMedia('(min-width: 64rem)').addEventListener('change', (event) => {
    if (event.matches && drawer && !drawer.classList.contains('hidden')) {
        setDrawerOpen(false);
        sidebarToggle?.focus();
    }
});

drawerPanel?.querySelectorAll('a').forEach((link) => {
    link.addEventListener('click', () => setDrawerOpen(false));
});

const closeModal = (modal) => {
    modal.classList.add('hidden');
    modal.classList.remove('flex');
    modal.setAttribute('aria-hidden', 'true');
    syncBodyScrollLock();
    const returnFocus = modalReturnFocus.get(modal);
    returnFocus?.setAttribute('aria-expanded', 'false');
    if (returnFocus?.isConnected) {
        returnFocus.focus();
    }
    modalReturnFocus.delete(modal);
};

const openModal = (modal, trigger) => {
    modalReturnFocus.set(modal, trigger);
    modal.classList.remove('hidden');
    modal.classList.add('flex');
    modal.setAttribute('aria-hidden', 'false');
    trigger.setAttribute('aria-expanded', 'true');
    document.body.classList.add('overflow-hidden');
    syncBodyScrollLock();
    const initialFocus = modal.querySelector('[autofocus]')
        ?? modal.querySelector('[data-global-search-input]')
        ?? modal.querySelector('section button:not([disabled]), section [href], section input:not([disabled]):not([type="hidden"]), section select:not([disabled]), section textarea:not([disabled]), section [tabindex]:not([tabindex="-1"])');
    (initialFocus instanceof HTMLElement ? initialFocus : modal).focus();
};

// Pages can open any x-ui.modal from their own scripts: window.openUiModal('modal-id', triggerElement).
window.openUiModal = (id, trigger) => {
    const modal = document.getElementById(id);
    if (modal && trigger) {
        openModal(modal, trigger);
    }
};

document.querySelectorAll('[data-modal-open]').forEach((button) => {
    button.addEventListener('click', () => {
        const modal = document.getElementById(button.dataset.modalOpen);
        if (modal) {
            openModal(modal, button);
        }
    });
});

document.querySelectorAll('[data-ui-modal]').forEach((modal) => {
    modal.querySelectorAll('[data-modal-close]').forEach((button) => {
        button.addEventListener('click', () => closeModal(modal));
    });
});

const globalSearchModal = document.getElementById('global-search-dialog');
const globalSearchForm = globalSearchModal?.querySelector('[data-global-search-form]');
const globalSearchInput = globalSearchModal?.querySelector('[data-global-search-input]');
const globalSearchResults = globalSearchModal?.querySelector('[data-global-search-results]');
const globalSearchStatus = globalSearchModal?.querySelector('[data-global-search-status]');
let globalSearchDebounceTimer;
let globalSearchController;
let activeGlobalSearchIndex = -1;

const setActiveGlobalSearchOption = (index) => {
    const options = Array.from(globalSearchResults?.querySelectorAll('[data-global-search-option]') ?? []);
    if (options.length === 0) {
        activeGlobalSearchIndex = -1;
        globalSearchInput?.removeAttribute('aria-activedescendant');
        return;
    }

    activeGlobalSearchIndex = (index + options.length) % options.length;
    options.forEach((option, optionIndex) => {
        const isActive = optionIndex === activeGlobalSearchIndex;
        option.setAttribute('aria-selected', String(isActive));
        option.classList.toggle('bg-indigo-50', isActive);
        option.classList.toggle('dark:bg-indigo-500/10', isActive);
    });

    const activeOption = options[activeGlobalSearchIndex];
    globalSearchInput?.setAttribute('aria-activedescendant', activeOption.id);
    activeOption.scrollIntoView({ block: 'nearest' });
};

const createGlobalSearchOption = (suggestion, index) => {
    if (typeof suggestion.url !== 'string') {
        throw new Error('Search result is missing its destination URL.');
    }

    const option = document.createElement('a');
    option.id = `global-search-option-${index}`;
    option.href = suggestion.url;
    option.dataset.globalSearchOption = '';
    option.setAttribute('role', 'option');
    option.setAttribute('aria-selected', 'false');
    option.setAttribute('tabindex', '-1');
    option.className = 'flex items-center justify-between gap-3 rounded-xl px-3 py-3 text-left transition hover:bg-slate-100 dark:hover:bg-slate-800';

    const content = document.createElement('span');
    content.className = 'min-w-0';

    const title = document.createElement('span');
    title.className = 'block truncate text-sm font-semibold text-slate-900 dark:text-white';
    title.textContent = suggestion.label || suggestion.value;
    content.appendChild(title);

    if (suggestion.detail) {
        const detail = document.createElement('span');
        detail.className = 'mt-0.5 block truncate text-xs text-slate-500 dark:text-slate-400';
        detail.textContent = suggestion.detail;
        content.appendChild(detail);
    }

    const metadata = document.createElement('span');
    metadata.className = 'flex shrink-0 items-center gap-2';

    const typeLabel = document.createElement('span');
    typeLabel.className = 'rounded-full bg-slate-100 px-2 py-1 text-[10px] font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300';
    typeLabel.textContent = {
        stock: 'Stock',
        fund: 'Mutual fund',
        sector: 'Sector',
        page: 'Page',
        everything: 'All results',
    }[suggestion.type] || 'Result';
    metadata.appendChild(typeLabel);

    if (suggestion.value && suggestion.value !== suggestion.label) {
        const value = document.createElement('span');
        value.className = 'max-w-28 truncate font-mono text-xs font-semibold text-slate-500 dark:text-slate-400';
        value.textContent = suggestion.value;
        metadata.appendChild(value);
    }

    option.append(content, metadata);
    option.addEventListener('mouseenter', () => setActiveGlobalSearchOption(index));

    return option;
};

globalSearchInput?.addEventListener('input', () => {
    window.clearTimeout(globalSearchDebounceTimer);
    globalSearchController?.abort();
    globalSearchResults?.replaceChildren();
    globalSearchResults?.setAttribute('aria-busy', 'false');
    globalSearchInput.setAttribute('aria-expanded', 'false');
    setActiveGlobalSearchOption(-1);

    const term = globalSearchInput.value.trim();
    if (term.length < 2) {
        if (globalSearchStatus) {
            globalSearchStatus.textContent = 'Type at least two characters to search.';
        }
        return;
    }

    if (globalSearchStatus) {
        globalSearchStatus.textContent = 'Searching stocks, sectors, mutual-fund schemes and pages...';
    }
    globalSearchResults?.setAttribute('aria-busy', 'true');

    globalSearchDebounceTimer = window.setTimeout(async () => {
        globalSearchController = new AbortController();
        const requestController = globalSearchController;
        const endpoint = new URL(globalSearchInput.dataset.searchEndpoint, window.location.origin);
        endpoint.searchParams.set('term', term);
        endpoint.searchParams.set('type', 'all');

        try {
            const response = await fetch(endpoint, {
                headers: { Accept: 'application/json' },
                signal: requestController.signal,
            });
            if (!response.ok) {
                throw new Error(`Search request failed with status ${response.status}.`);
            }

            const payload = await response.json();
            if (!Array.isArray(payload.suggestions)) {
                throw new Error('Search response did not contain a suggestions list.');
            }
            if (term !== globalSearchInput.value.trim()) {
                return;
            }

            const suggestions = payload.suggestions;
            const resultsUrl = new URL(globalSearchForm?.getAttribute('action') ?? '/search', window.location.origin);
            resultsUrl.searchParams.set('q', term);
            suggestions.push({
                type: 'everything',
                value: '',
                label: `See everything for “${term}”`,
                detail: 'Every module that has data on it, as your plan allows',
                url: resultsUrl.toString(),
            });
            globalSearchResults.replaceChildren(
                ...suggestions.map((suggestion, index) => createGlobalSearchOption(suggestion, index))
            );
            const matchCount = suggestions.length - 1;
            globalSearchInput.setAttribute('aria-expanded', 'true');
            globalSearchStatus.textContent = matchCount > 0
                ? `${matchCount} match${matchCount === 1 ? '' : 'es'} found. Use the arrow keys to navigate.`
                : 'No quick matches. Press Enter to search everywhere.';
            setActiveGlobalSearchOption(0);
        } catch (error) {
            if (error.name !== 'AbortError') {
                globalSearchStatus.textContent = 'Search could not be completed. Please try again.';
                console.error('Unable to complete global search:', error);
            }
        } finally {
            if (globalSearchController === requestController) {
                globalSearchResults?.setAttribute('aria-busy', 'false');
            }
        }
    }, 200);
});

globalSearchInput?.addEventListener('keydown', (event) => {
    const optionCount = globalSearchResults?.querySelectorAll('[data-global-search-option]').length ?? 0;
    if (event.key === 'ArrowDown' && optionCount > 0) {
        event.preventDefault();
        setActiveGlobalSearchOption(activeGlobalSearchIndex + 1);
    } else if (event.key === 'ArrowUp' && optionCount > 0) {
        event.preventDefault();
        setActiveGlobalSearchOption(activeGlobalSearchIndex - 1);
    } else if (event.key === 'Enter' && activeGlobalSearchIndex >= 0) {
        const activeOption = globalSearchResults?.querySelectorAll('[data-global-search-option]')[activeGlobalSearchIndex];
        if (activeOption) {
            event.preventDefault();
            window.location.assign(activeOption.href);
        }
    }
});

document.querySelectorAll('[data-filter-drawer]').forEach((filterDrawer) => {
    const toggle = filterDrawer.querySelector('[data-filter-toggle]');
    const panel = filterDrawer.querySelector('[data-filter-panel]');
    const backdrop = filterDrawer.querySelector('[data-filter-backdrop]');
    const closeButton = filterDrawer.querySelector('[data-filter-close]');
    const form = panel.querySelector('form');
    const apply = panel.querySelector('[data-filter-apply]');
    apply.addEventListener('click', () => form.requestSubmit());
    let draft = [];
    const restoreDraft = () => {
        for (const [field, value, checked, disabled] of draft) {
            field.value = value;
            if (field.type === 'checkbox' || field.type === 'radio') field.checked = checked;
            field.disabled = disabled;
        }
        form.querySelectorAll('#total-periods, #matrix-year, [name="period"]').forEach((field) => field.dispatchEvent(new Event('change')));
        draft = [];
    };
    const fitKeyboard = () => {
        const viewport = window.visualViewport;
        if (!viewport) return;
        panel.style.setProperty('--keyboard-height', viewport.height + 'px');
        panel.style.bottom = Math.max(0, window.innerHeight - viewport.height - viewport.offsetTop) + 'px';
    };
    const originalPanelParent = panel?.parentElement;
    const originalPanelNextSibling = panel?.nextSibling;

    const moveDrawerToViewport = () => {
        if (panel && backdrop && panel.parentElement !== document.body) {
            document.body.append(backdrop, panel);
        }
    };

    const restoreDrawerToSection = () => {
        if (!panel || !backdrop || !originalPanelParent) {
            return;
        }

        if (panel.parentElement === document.body) {
            const nextSibling = originalPanelNextSibling?.parentNode === originalPanelParent
                ? originalPanelNextSibling
                : null;
            originalPanelParent.insertBefore(panel, nextSibling);
        }

        if (backdrop.parentElement === document.body) {
            originalPanelParent.insertBefore(backdrop, panel);
        }
    };

    const setOpen = (open, restoreFocus = true) => {
        const isMobile = window.matchMedia('(max-width: 767px)').matches;
        if (open && isMobile) {
            draft = Array.from(form.querySelectorAll('input, select, textarea'), (field) => [field, field.value, field.checked, field.disabled]);
            moveDrawerToViewport();
            window.visualViewport?.addEventListener('resize', fitKeyboard);
            fitKeyboard();
        } else if (draft.length) {
            window.visualViewport?.removeEventListener('resize', fitKeyboard);
            panel.style.removeProperty('bottom');
            restoreDraft();
        }

        panel?.classList.toggle('hidden', !open);
        backdrop?.classList.toggle('hidden', !open || !isMobile);
        toggle?.setAttribute('aria-expanded', String(open));
        if (open && isMobile) {
            panel?.setAttribute('role', 'dialog');
            panel?.setAttribute('aria-modal', 'true');
            closeButton?.focus({ preventScroll: true });
        } else {
            panel?.setAttribute('role', 'region');
            panel?.removeAttribute('aria-modal');
            restoreDrawerToSection();
            if (!open && restoreFocus && toggle?.isConnected) {
                toggle.focus({ preventScroll: true });
            }
        }
        syncBodyScrollLock();
    };

    toggle.addEventListener('click', () => setOpen(toggle.getAttribute('aria-expanded') !== 'true'));
    if (panel.querySelector('[role="alert"]')) setOpen(true);
    window.addEventListener('pageshow', (event) => {
        if (event.persisted && toggle.getAttribute('aria-expanded') === 'true') setOpen(false, false);
    });
    closeButton?.addEventListener('click', () => setOpen(false));
    backdrop?.addEventListener('click', () => setOpen(false));
    panel?.addEventListener('keydown', (event) => {
        if (event.key !== 'Tab' || !panel.hasAttribute('aria-modal')) {
            return;
        }

        const focusable = Array.from(panel.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'))
            .filter((element) => element instanceof HTMLElement && element.getClientRects().length > 0);
        if (focusable.length === 0) {
            event.preventDefault();
            panel.focus();
            return;
        }

        const first = focusable[0];
        const last = focusable[focusable.length - 1];
        if (event.shiftKey && (document.activeElement === first || !panel.contains(document.activeElement))) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && (document.activeElement === last || !panel.contains(document.activeElement))) {
            event.preventDefault();
            first.focus();
        }
    });
    window.matchMedia('(min-width: 768px)').addEventListener('change', () => setOpen(false, false));
});

document.querySelectorAll('[data-export-toggle]').forEach((button) => {
    button.addEventListener('click', () => {
        button.setAttribute('aria-expanded', String(button.getAttribute('aria-expanded') !== 'true'));
    });
});

const exportCellText = (cell) => {
    const clone = cell.cloneNode(true);
    clone.querySelectorAll('[data-sort-indicator], [data-mobile-row-toggle], [data-stock-chart], .stock-metrics').forEach((indicator) => indicator.remove());

    return clone.innerText.trim().replace(/\s+/g, ' ');
};

const csvEscape = (value) => {
    const safeValue = /^[\s]*[=+\-@]/.test(value) ? `'${value}` : value;

    return `"${safeValue.replace(/"/g, '""')}"`;
};

const xmlEscape = (value) => value
    .replace(/[\u0000-\u0008\u000B\u000C\u000E-\u001F]/g, '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&apos;');

const downloadTableFile = (table, format) => {
    if (!table.tHead?.rows[0]) {
        throw new Error('Cannot export a data table without a header row.');
    }

    const headers = Array.from(table.tHead.rows[0].cells)
        .map((cell, index) => ({ index, cell, label: exportCellText(cell) }))
        .filter(({ cell, label }) => !cell.hasAttribute('data-export-ignore') && !/^(actions?|operation)$/i.test(label));
    const rows = [
        headers.map(({ label }) => label),
        ...Array.from(table.tBodies).flatMap((body) => Array.from(body.rows)
            .filter((row) => !row.matches('[data-empty-state], [data-row-group], [hidden]'))
            .map((row) => headers.map(({ index }) => exportCellText(row.cells[index] ?? document.createElement('td'))))),
    ];
    const excelRows = rows.map((row) => {
        const cells = row.map((value) => `<Cell><Data ss:Type="String">${xmlEscape(value)}</Data></Cell>`).join('');

        return `<Row>${cells}</Row>`;
    }).join('');
    const contents = format === 'csv'
        ? `\uFEFF${rows.map((row) => row.map(csvEscape).join(',')).join('\r\n')}`
        : [
            '\uFEFF<?xml version="1.0" encoding="UTF-8"?><?mso-application progid="Excel.Sheet"?>',
            '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">',
            '<Worksheet ss:Name="InvestingIQ"><Table>',
            excelRows,
            '</Table></Worksheet></Workbook>',
        ].join('');
    const fileExtension = format === 'csv' ? 'csv' : 'xls';
    const mimeType = format === 'csv'
        ? 'text/csv;charset=utf-8'
        : 'application/vnd.ms-excel;charset=utf-8';
    const blob = new Blob([contents], { type: mimeType });
    const downloadUrl = URL.createObjectURL(blob);
    const link = document.createElement('a');
    const baseFilename = table.closest('[data-data-table]')?.dataset.exportFilename || 'investingiq-data';
    const safeFilename = baseFilename.replace(/[\\/:*?"<>|]+/g, '-').replace(/^\.+|\.+$/g, '') || 'investingiq-data';

    link.href = downloadUrl;
    link.download = `${safeFilename}.${fileExtension}`;
    link.hidden = true;
    document.body.appendChild(link);
    link.click();
    link.remove();
    window.setTimeout(() => URL.revokeObjectURL(downloadUrl), 1000);
};

document.addEventListener('click', (event) => {
    const button = event.target instanceof Element
        ? event.target.closest('[data-table-export]')
        : null;
    if (!button) {
        return;
    }

    const table = button.closest('[data-data-table]')?.querySelector('table');
    if (!table) {
        throw new Error('Cannot export because the data table was not found.');
    }

    downloadTableFile(table, button.dataset.tableExport);
});

document.addEventListener('keydown', (event) => {
    if (document.querySelector('#stock-chart[open]')) return;
    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
        event.preventDefault();
        if (globalSearchModal?.classList.contains('hidden')) {
            Array.from(document.querySelectorAll('[data-global-search-open]'))
                .find((button) => button.getClientRects().length > 0)
                ?.click();
        } else {
            globalSearchInput?.focus();
            globalSearchInput?.select();
        }

        return;
    }

    const openModals = Array.from(document.querySelectorAll('[data-ui-modal]:not(.hidden)'));
    const activeModal = openModals.at(-1);
    const activeDrawer = drawer?.getAttribute('aria-hidden') === 'false' ? drawerPanel : null;
    const matrixDialog = document.querySelector('#category-list-modal:not(.hidden), #stock-timeline-modal:not(.hidden)');
    const focusRegion = activeModal?.querySelector('section') ?? activeModal ?? activeDrawer ?? matrixDialog;
    if (focusRegion && event.key === 'Tab') {
        const focusable = Array.from(focusRegion.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'))
            .filter((element) => element instanceof HTMLElement && element.getClientRects().length > 0);
        if (focusable.length === 0) {
            event.preventDefault();
            focusRegion.focus();
            return;
        }

        const first = focusable[0];
        const last = focusable[focusable.length - 1];
        if (event.shiftKey && (document.activeElement === first || !focusRegion.contains(document.activeElement))) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && (document.activeElement === last || !focusRegion.contains(document.activeElement))) {
            event.preventDefault();
            first.focus();
        }
    } else if (event.key === 'Escape') {
        if (activeModal) {
            closeModal(activeModal);
        } else if (activeDrawer) {
            setDrawerOpen(false);
        } else {
            const openFilter = Array.from(document.querySelectorAll('[data-filter-toggle][aria-expanded="true"]')).at(-1);
            if (openFilter) {
                document.getElementById(openFilter.getAttribute('aria-controls'))?.querySelector('[data-filter-close]')?.click();
            }
        }
    }
});

/**
 * Loading feedback: shimmer the data regions on GET filter submits and
 * pagination/sort links, and lock submit buttons on POST forms so a slow
 * response never looks like a dead page.
 */
const setRegionsLoading = (loading) => {
    document.querySelectorAll('[data-skeleton-region]').forEach((region) => {
        region.classList.toggle('is-loading', loading);
        region.setAttribute('aria-busy', loading ? 'true' : 'false');
    });
};

window.addEventListener('pageshow', () => {
    setRegionsLoading(false);
    document.querySelectorAll('button[data-loading]').forEach((button) => {
        button.disabled = false;
        button.textContent = button.dataset.originalLabel ?? button.textContent;
        delete button.dataset.loading;
    });
});

document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || event.defaultPrevented) {
        return;
    }

    if (form.method.toLowerCase() === 'get') {
        setRegionsLoading(true);

        return;
    }

    const button = form.querySelector('button[type="submit"][data-loading-label]');
    if (button) {
        window.setTimeout(() => {
            button.dataset.originalLabel = button.textContent;
            button.dataset.loading = 'true';
            button.textContent = button.dataset.loadingLabel;
            button.disabled = true;
        }, 0);
    }
});

document.addEventListener('click', (event) => {
    const link = event.target instanceof Element ? event.target.closest('a[href]') : null;
    if (!link || event.defaultPrevented || event.ctrlKey || event.metaKey || event.shiftKey || link.target === '_blank') {
        return;
    }

    if (link.closest('[data-skeleton-region], nav[aria-label*="Pagination"]') && !link.hasAttribute('download')) {
        const url = new URL(link.href, window.location.href);
        if (url.origin === window.location.origin && url.pathname === window.location.pathname && url.hash === '') {
            setRegionsLoading(true);
        }
    }
});

/**
 * Slow-page progress. When moving to a page takes more than a moment (MF Trends on a cold cache can
 * take tens of seconds), show a thin bar at the top and, after two seconds, a card with what is being
 * prepared, the seconds elapsed and an estimate learnt from how long that page took last time.
 */
const PAGE_LOAD_STORAGE_KEY = 'investingiq.pageLoadSeconds';
const PAGE_PROGRESS_MESSAGES = {
    '/mutual-funds/signals': {
        title: 'Preparing the Fund Flow Tracker',
        steps: ['Reading this month’s fund buying and selling', 'Comparing with earlier months', 'Finding unusual moves by sector and stock', 'Almost there, laying out the signals'],
    },
    '/mutual-funds': {
        title: 'Preparing MF Trends',
        steps: ['Reading over 3 lakh mutual-fund holdings', 'Comparing holdings month by month', 'Matching fund holdings to listed stocks', 'Ranking the stocks funds are buying and selling', 'Almost there, laying out the table'],
    },
    '/re-emergence': {
        title: 'Preparing Re-Emergence',
        steps: ['Reading the 52-week high and volume history', 'Finding stocks returning after a gap', 'Almost there'],
    },
    '/date-matrix': {
        title: 'Preparing the Date Matrix',
        steps: ['Reading day-by-day appearances', 'Building the date grid', 'Almost there'],
    },
};
const PAGE_PROGRESS_FALLBACK = { title: 'Loading the page', steps: ['Fetching the latest data', 'Working out the results', 'Almost there'] };

const readPageLoadTimes = () => {
    try {
        return JSON.parse(window.localStorage.getItem(PAGE_LOAD_STORAGE_KEY) ?? '{}') ?? {};
    } catch {
        return {};
    }
};

// Remember how long the server took to prepare this page, to estimate the next visit.
(() => {
    const [navigation] = performance.getEntriesByType('navigation');
    if (!navigation || navigation.responseStart <= 0) {
        return;
    }
    const times = readPageLoadTimes();
    times[window.location.pathname] = Math.round((navigation.responseStart - navigation.requestStart) / 100) / 10;
    try {
        window.localStorage.setItem(PAGE_LOAD_STORAGE_KEY, JSON.stringify(times));
    } catch {
        // Private browsing or full storage: estimates are a nicety.
    }
})();

const pageProgress = (() => {
    const bar = document.querySelector('[data-page-progress-bar]');
    const card = document.querySelector('[data-page-progress-card]');
    if (!bar || !card) {
        return null;
    }
    const barFill = bar.querySelector('[data-page-progress-fill]');
    const cardFill = card.querySelector('[data-page-progress-card-fill]');
    const title = card.querySelector('[data-page-progress-title]');
    const step = card.querySelector('[data-page-progress-step]');
    const elapsedLabel = card.querySelector('[data-page-progress-elapsed]');
    const etaLabel = card.querySelector('[data-page-progress-eta]');
    let timers = [];

    const stop = () => {
        timers.forEach((timer) => window.clearTimeout(timer));
        timers.forEach((timer) => window.clearInterval(timer));
        timers = [];
        bar.classList.add('hidden');
        card.classList.add('hidden');
        barFill.style.width = '0';
        cardFill.style.width = '0';
    };

    const start = (url) => {
        stop();
        const messages = Object.entries(PAGE_PROGRESS_MESSAGES).find(([path]) => url.pathname === path || url.pathname.startsWith(`${path}/`))?.[1] ?? PAGE_PROGRESS_FALLBACK;
        const remembered = Number(readPageLoadTimes()[url.pathname] ?? 0);
        // A quick last visit says nothing about a cold one, so only longer loads are used as an estimate.
        const estimate = remembered >= 3 ? remembered : null;
        const startedAt = performance.now();
        title.textContent = `${messages.title}…`;

        const tick = () => {
            const elapsed = (performance.now() - startedAt) / 1000;
            const percent = estimate
                ? (elapsed <= estimate ? (elapsed / estimate) * 90 : 90 + 7 * (1 - Math.exp(-(elapsed - estimate) / 15)))
                : 95 * (1 - Math.exp(-elapsed / 10));
            const width = `${Math.min(97, percent).toFixed(1)}%`;
            barFill.style.width = width;
            cardFill.style.width = width;
            step.textContent = messages.steps[Math.min(messages.steps.length - 1, Math.floor((percent / 100) * messages.steps.length))];
            elapsedLabel.textContent = `${Math.floor(elapsed)} s`;
            if (estimate) {
                etaLabel.textContent = elapsed <= estimate
                    ? `about ${Math.max(1, Math.ceil(estimate - elapsed))} s left (based on your last visit)`
                    : 'taking a little longer than last time…';
            } else {
                etaLabel.textContent = elapsed >= 8 ? 'a large calculation, thanks for your patience' : '';
            }
        };

        timers.push(window.setTimeout(() => {
            bar.classList.remove('hidden');
            tick();
            timers.push(window.setInterval(tick, 250));
        }, 500));
        timers.push(window.setTimeout(() => card.classList.remove('hidden'), 2000));
        // A navigation that never leaves the page (a cancelled or failed load) must not leave the card up.
        timers.push(window.setTimeout(stop, 120000));
    };

    window.addEventListener('pageshow', stop);

    return { start };
})();

const shouldShowPageProgress = (url) => url.origin === window.location.origin
    && !/(download|export)|\.(zip|csv|json|xlsx|pdf|docx)$/i.test(url.pathname)
    && !(url.pathname === window.location.pathname && url.search === window.location.search && url.hash !== '');

document.addEventListener('click', (event) => {
    const link = event.target instanceof Element ? event.target.closest('a[href]') : null;
    if (!pageProgress || !link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey
        || link.target === '_blank' || link.hasAttribute('download') || link.hasAttribute('data-no-progress')
        || /^(#|javascript:)/i.test(link.getAttribute('href') ?? '')) {
        return;
    }
    const url = new URL(link.href, window.location.href);
    if (!/^https?:$/.test(url.protocol) || !shouldShowPageProgress(url)) {
        return;
    }
    // Wait a tick: links handled by scripts (modals, tabs) cancel the navigation.
    window.setTimeout(() => {
        if (!event.defaultPrevented) {
            pageProgress.start(url);
        }
    }, 0);
});

document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!pageProgress || !(form instanceof HTMLFormElement) || form.target === '_blank' || form.hasAttribute('data-no-progress')) {
        return;
    }
    const url = new URL(event.submitter?.getAttribute('formaction') || form.action, window.location.href);
    if (!shouldShowPageProgress(url)) {
        return;
    }
    window.setTimeout(() => {
        if (!event.defaultPrevented) {
            pageProgress.start(url);
        }
    }, 0);
});

// Wait until a chart is visible, including charts inside collapsed summaries and tabs.
const charts = document.querySelectorAll('canvas[data-chart]');
if (charts.length) {
    const loadCharts = () => import('./charts.js').then(({ initCharts }) => initCharts());
    if ('IntersectionObserver' in window) {
        const observer = new IntersectionObserver((entries) => {
            if (entries.some((entry) => entry.isIntersecting)) {
                observer.disconnect();
                loadCharts();
            }
        });
        charts.forEach((chart) => observer.observe(chart));
    } else {
        loadCharts();
    }
}

/**
 * Fill missing data-label attributes from the header row so every data-table
 * converts cleanly into stacked cards on mobile without hand-labelled cells.
 */
document.querySelectorAll('[data-data-table] table').forEach((table) => {
    const headers = Array.from(table.tHead?.rows[0]?.cells ?? [])
        .map((cell) => cell.textContent.replace(/[↕↑↓]/g, '').trim().replace(/\s+/g, ' '));

    table.tBodies[0] && Array.from(table.tBodies).forEach((body) => {
        Array.from(body.rows).forEach((row) => {
            if (row.hasAttribute('data-empty-state') || row.cells.length !== headers.length) {
                return;
            }
            Array.from(row.cells).forEach((cell, index) => {
                if (!cell.hasAttribute('data-label') && headers[index]) {
                    cell.setAttribute('data-label', headers[index]);
                }
            });
        });
    });
});

/**
 * Let phone users scan stock identities first, then reveal one stock's metrics on demand.
 */
const fundsDialog = document.getElementById('watchlist-funds');
if (fundsDialog) {
    const content = fundsDialog.querySelector('[aria-live]');
    document.querySelectorAll('[data-funds-url]').forEach((button) => {
        button.addEventListener('click', async () => {
            const controller = new AbortController();
            fundsDialog.addEventListener('close', () => controller.abort(), { once: true });
            content.textContent = 'Loading schemes…';
            fundsDialog.showModal();
            try {
                const response = await fetch(button.dataset.fundsUrl, {
                    signal: controller.signal,
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    redirect: 'error',
                });
                if (!response.ok) {
                    content.textContent = response.status === 409
                        ? 'New holdings are available. Refresh the watchlist for the latest figures.'
                        : 'Unable to load schemes. Refresh the watchlist and try again.';
                    return;
                }
                content.innerHTML = await response.text();
                fundsDialog.scrollTop = 0;
            } catch (error) {
                if (!controller.signal.aborted) {
                    content.textContent = 'Could not load schemes. Check your connection and try again.';
                }
            }
        });
    });
}

// Keep the stock column labels directly below the app bar as text size or orientation changes.
const appHeader = document.querySelector('body > header');
if (appHeader) {
    new ResizeObserver(() => {
        document.documentElement.style.setProperty('--app-header-height', appHeader.offsetHeight + 'px');
    }).observe(appHeader);
}

if (document.documentElement.dataset.phoneTables !== 'scroll') {
    document.querySelectorAll('[data-data-table] .data-table-region[data-mobile-layout="expanded"]').forEach((region) => {
        const table = region.querySelector('table');
        const gapList = region.hasAttribute('data-gap-list');
        const stockIndex = gapList ? 1 : Number(region.dataset.stockColumn ?? 0);
        const columns = gapList ? [1, 6, 8] : stockIndex === 1 ? [1, 0, 2] : [0, 1, 2];
        const swipeColumns = region.dataset.swipeColumns?.split(',').map(Number);
        const markColumns = (row) => {
            columns.forEach((index, position) => {
                row.cells[index]?.setAttribute('data-preview', String(position));
            });
        };
        if (table.tHead?.rows[0]) {
            markColumns(table.tHead.rows[0]);
        }

        Array.from(table.tBodies).forEach((body) => {
            Array.from(body.rows).forEach((row) => {
                const identityCell = row.cells[stockIndex];
                if (!identityCell || row.cells[0].colSpan > 1 || row.hasAttribute('data-empty-state')) {
                    return;
                }

                markColumns(row);
                const button = document.createElement('button');
                const identity = identityCell.firstChild?.textContent.trim()
                    || identityCell.firstElementChild?.textContent.trim().replace(/\s+/g, ' ');
                if (swipeColumns) {
                    const metrics = document.createElement('dl');
                    metrics.className = 'stock-metrics';
                    metrics.tabIndex = 0;
                    metrics.setAttribute('aria-label', `More figures for ${identity}, swipe horizontally`);
                    for (const index of swipeColumns) {
                        const cell = row.cells[index];
                        const heading = table.tHead.rows[0].cells[index];
                        const metric = document.createElement('div');
                        const label = document.createElement('dt');
                        const value = document.createElement('dd');
                        label.textContent = heading.dataset.shortLabel || cell.dataset.label;
                        value.textContent = cell.textContent.trim().replace(/\s+/g, ' ');
                        if (cell.querySelector('.text-emerald-700')) {
                            value.className = 'text-emerald-700 dark:text-emerald-400';
                        } else if (cell.querySelector('.text-rose-700')) {
                            value.className = 'text-rose-700 dark:text-rose-400';
                        }
                        metric.append(label, value);
                        metrics.append(metric);
                    }
                    identityCell.append(metrics);
                }
                button.type = 'button';
                button.className = 'mobile-stock-row-toggle';
                button.dataset.mobileRowToggle = '';
                button.setAttribute('aria-expanded', 'false');
                button.setAttribute('aria-label', `Show details for ${identity || 'this stock'}`);
                button.textContent = '+';
                identityCell.append(button);
                row.dataset.mobileExpanded = 'false';

                button.addEventListener('click', () => {
                    const isExpanded = row.dataset.mobileExpanded === 'true';
                    row.dataset.mobileExpanded = String(!isExpanded);
                    button.setAttribute('aria-expanded', String(!isExpanded));
                    button.setAttribute('aria-label', `${isExpanded ? 'Show' : 'Hide'} details for ${identity || 'this stock'}`);
                    button.textContent = isExpanded ? '+' : '−';
                });
            });
        });
    });
}

/**
 * Phones stack each row as a card, so hundreds of rows would make an endless page. Show them in
 * batches: every row stays in the table (search, sort and export still see all of them).
 */
(() => {
    const BATCH = 30;
    if (document.documentElement.dataset.phoneTables === 'scroll') {
        return;
    }

    document.querySelectorAll('[data-data-table]').forEach((container) => {
        const table = container.querySelector('table');
        const rows = () => table.querySelectorAll(':scope > tbody > tr:not([data-row-group])');
        if (!table || rows().length <= BATCH) {
            return;
        }

        const more = document.createElement('button');
        more.type = 'button';
        more.dataset.rowsMore = '';
        more.className = 'mt-3 w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm font-bold text-slate-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 lg:hidden';
        container.append(more);
        let limit = BATCH;

        const apply = () => {
            let shown = 0;
            rows().forEach((row) => {
                // Rows a page filter has hidden do not count towards the batch.
                const filtered = row.hidden || row.classList.contains('hidden') || row.style.display === 'none';
                const deferred = !filtered && ++shown > limit;
                row.classList.toggle('row-deferred', deferred);
            });
            more.classList.toggle('hidden', shown <= limit);
            more.textContent = `Show ${Math.min(BATCH, shown - limit)} more (${Math.min(limit, shown)} of ${shown} shown)`;
        };

        more.addEventListener('click', () => {
            limit += BATCH;
            apply();
        });
        container.addEventListener('iq:show-rows', (event) => {
            limit = Math.max(BATCH, event.detail);
            apply();
        });
        // Sorting and filtering reorder or hide rows; apply the batch again afterwards.
        const reapply = () => window.requestAnimationFrame(apply);
        ['click', 'change', 'input'].forEach((type) => document.addEventListener(type, reapply));
        apply();
    });
})();

/**
 * Resizable columns for every data table on tablet and desktop. Drag the right edge of a column heading
 * (or focus it and use the arrow keys) to change its width; double-click the edge to reset the table.
 * Widths are remembered in this browser per page and table. Phones keep the stacked-card layout.
 */
(() => {
    const MIN_WIDTH = 56;
    const wide = window.matchMedia('(min-width: 1024px)');
    const tables = [];

    document.querySelectorAll('[data-data-table] table').forEach((table, index) => {
        const headRow = table.tHead?.rows[0];
        const headers = Array.from(headRow?.cells ?? []);
        if (!headRow || headers.length < 2 || headers.some((cell) => cell.colSpan > 1)) {
            return;
        }

        const storageKey = `iq-col-widths:${location.pathname}:${index}:${headers.length}`;
        const state = { table, headers, storageKey };
        tables.push(state);

        headers.forEach((th, column) => {
            const handle = document.createElement('span');
            handle.className = 'col-resizer';
            handle.setAttribute('role', 'separator');
            handle.setAttribute('aria-orientation', 'vertical');
            handle.setAttribute('aria-label', `Resize column ${th.textContent.replace(/[↕↑↓]/g, '').trim()}`);
            handle.tabIndex = 0;
            th.appendChild(handle);
            attach(state, handle, column);
        });
    });

    function currentWidths(state) {
        return state.headers.map((th) => Math.round(th.getBoundingClientRect().width));
    }

    function applyWidths(state, widths) {
        state.headers.forEach((th, column) => {
            th.style.width = `${widths[column]}px`;
            th.style.minWidth = `${widths[column]}px`;
        });
        state.table.style.width = `${widths.reduce((sum, width) => sum + width, 0)}px`;
        state.table.setAttribute('data-resized', '');
    }

    function clearWidths(state) {
        state.headers.forEach((th) => {
            th.style.width = '';
            th.style.minWidth = '';
        });
        state.table.style.width = '';
        state.table.removeAttribute('data-resized');
    }

    function save(state, widths) {
        try {
            window.localStorage.setItem(state.storageKey, JSON.stringify(widths));
        } catch (error) {
            // Private mode or full storage: the widths still apply until the page is left.
        }
    }

    function setColumn(state, column, width) {
        const widths = state.table.hasAttribute('data-resized')
            ? state.headers.map((th) => parseFloat(th.style.width) || th.getBoundingClientRect().width)
            : currentWidths(state);
        widths[column] = Math.max(MIN_WIDTH, Math.round(width));
        applyWidths(state, widths);

        return widths;
    }

    function attach(state, handle, column) {
        // Keep clicks on the edge from sorting the column.
        handle.addEventListener('click', (event) => {
            event.preventDefault();
            event.stopPropagation();
        });

        handle.addEventListener('dblclick', (event) => {
            event.preventDefault();
            event.stopPropagation();
            clearWidths(state);
            try {
                window.localStorage.removeItem(state.storageKey);
            } catch (error) {
                // Nothing saved to remove.
            }
        });

        handle.addEventListener('pointerdown', (event) => {
            if (event.button !== 0 || !wide.matches) {
                return;
            }
            event.preventDefault();
            event.stopPropagation();

            const startX = event.clientX;
            const startWidth = state.headers[column].getBoundingClientRect().width;
            // Freeze the other columns at their current width the first time, so only this one moves.
            if (!state.table.hasAttribute('data-resized')) {
                applyWidths(state, currentWidths(state));
            }

            handle.setPointerCapture(event.pointerId);
            handle.classList.add('is-active');
            document.documentElement.classList.add('is-resizing-columns');

            const move = (moveEvent) => {
                setColumn(state, column, startWidth + moveEvent.clientX - startX);
            };
            const stop = () => {
                handle.removeEventListener('pointermove', move);
                handle.removeEventListener('pointerup', stop);
                handle.removeEventListener('pointercancel', stop);
                handle.classList.remove('is-active');
                document.documentElement.classList.remove('is-resizing-columns');
                save(state, state.headers.map((th) => parseFloat(th.style.width) || 0));
            };
            handle.addEventListener('pointermove', move);
            handle.addEventListener('pointerup', stop);
            handle.addEventListener('pointercancel', stop);
        });

        handle.addEventListener('keydown', (event) => {
            if (!['ArrowLeft', 'ArrowRight'].includes(event.key) || !wide.matches) {
                return;
            }
            event.preventDefault();
            const step = (event.shiftKey ? 40 : 10) * (event.key === 'ArrowRight' ? 1 : -1);
            save(state, setColumn(state, column, state.headers[column].getBoundingClientRect().width + step));
        });
    }

    function restore() {
        tables.forEach((state) => {
            if (!wide.matches) {
                clearWidths(state);

                return;
            }
            try {
                const saved = JSON.parse(window.localStorage.getItem(state.storageKey) ?? 'null');
                if (Array.isArray(saved) && saved.length === state.headers.length && saved.every((width) => width >= MIN_WIDTH)) {
                    applyWidths(state, saved);
                }
            } catch (error) {
                // Unreadable saved widths: keep the automatic layout.
            }
        });
    }

    restore();
    wide.addEventListener('change', restore);
})();

const pricePanel = document.querySelector('#stock-chart, [data-chart-page]');
if (pricePanel) {
    let chartModule;
    const openChart = async (link) => {
        try {
            chartModule ??= import('./stock-chart.js').then(module => module.initStockChart(pricePanel));
            const open = await chartModule;
            open(link);
        } catch {
            if (link) {
                window.location.assign(link.href);
            } else {
                pricePanel.querySelector('[data-message]').textContent = 'Chart unavailable. Please reload this page.';
            }
        }
    };
    if (pricePanel.hasAttribute('data-chart-page')) {
        openChart();
    } else {
        document.addEventListener('click', event => {
            const link = event.target.closest('a[data-stock-chart]');
            if (!link || event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            openChart(link);
        });
    }
}
