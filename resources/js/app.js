/**
 * Shared LMS UI interactions: toasts, mobile drawer, notifications,
 * accessible icon buttons, and clean form submit loading/double-click protection.
 */

function toast(message, type = 'info', timeout = 4500) {
    let root = document.getElementById('toast-root');
    if (!root) {
        root = document.createElement('div');
        root.id = 'toast-root';
        document.body.appendChild(root);
    }

    const validTypes = ['info', 'success', 'warning', 'error'];
    const safeType = validTypes.includes(type) ? type : 'info';
    const iconMap = {
        success: 'fa-circle-check',
        error: 'fa-circle-xmark',
        warning: 'fa-triangle-exclamation',
        info: 'fa-circle-info',
    };

    const el = document.createElement('div');
    el.className = `toast-${safeType}`;
    el.setAttribute('role', safeType === 'error' ? 'alert' : 'status');

    const icon = document.createElement('i');
    icon.className = `fa-solid ${iconMap[safeType]} lms-toast-icon`;
    icon.setAttribute('aria-hidden', 'true');

    const text = document.createElement('span');
    text.className = 'lms-toast-text';
    text.textContent = message;

    const close = document.createElement('button');
    close.type = 'button';
    close.className = 'lms-toast-close';
    close.setAttribute('aria-label', 'Dismiss notification');
    close.innerHTML = '<i class="fa-solid fa-xmark"></i>';

    const dismiss = () => {
        el.style.opacity = '0';
        el.style.transform = 'translateX(16px)';
        el.style.transition = 'opacity .18s ease, transform .18s ease';
        setTimeout(() => el.remove(), 200);
    };
    close.addEventListener('click', dismiss);

    el.append(icon, text, close);
    root.appendChild(el);

    setTimeout(dismiss, timeout);
}

function emptyState(title = 'Nothing here yet', description = null, icon = 'fa-inbox') {
    const wrap = document.createElement('div');
    wrap.className = 'user-empty';
    wrap.innerHTML = `<i class="fa-solid ${icon}" aria-hidden="true"></i><h3>${title}</h3>${description ? `<p>${description}</p>` : ''}`;
    return wrap;
}

// Mobile menu toggle functionality
function initMobileMenu() {
    const menuButton = document.querySelector('button[aria-label="Open menu"]');
    const sidebar = document.querySelector('aside');

    if (!menuButton || !sidebar) return;

    const toggleSidebar = () => {
        sidebar.classList.toggle('hidden');
        sidebar.classList.toggle('fixed');
        sidebar.classList.toggle('inset-0');
        sidebar.classList.toggle('z-50');

        const isOpen = !sidebar.classList.contains('hidden');
        menuButton.setAttribute('aria-label', isOpen ? 'Close menu' : 'Open menu');
        menuButton.setAttribute('aria-expanded', String(isOpen));
    };

    menuButton.addEventListener('click', toggleSidebar);

    menuButton.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            toggleSidebar();
        }
    });

    document.addEventListener('click', (e) => {
        if (window.innerWidth < 1024 &&
            !sidebar.contains(e.target) &&
            !menuButton.contains(e.target) &&
            !sidebar.classList.contains('hidden')) {
            sidebar.classList.add('hidden');
            sidebar.classList.remove('fixed', 'inset-0', 'z-50');
            menuButton.setAttribute('aria-label', 'Open menu');
            menuButton.setAttribute('aria-expanded', 'false');
        }
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && !sidebar.classList.contains('hidden')) {
            sidebar.classList.add('hidden');
            sidebar.classList.remove('fixed', 'inset-0', 'z-50');
            menuButton.setAttribute('aria-label', 'Open menu');
            menuButton.setAttribute('aria-expanded', 'false');
        }
    });
}

// Notification button and student virtual-class popup.
function initNotifications() {
    const notificationButton = document.querySelector('button[aria-label="Notifications"]');
    if (notificationButton) {
        notificationButton.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                notificationButton.click();
            }
        });
    }

    const popup = document.getElementById('studentVirtualClassPopup');
    if (!popup) return;

    const hidePopup = () => {
        popup.classList.remove('visible');
        window.setTimeout(() => popup.remove(), 220);
    };

    window.setTimeout(() => popup.classList.add('visible'), 350);
    document.getElementById('studentVirtualClassPopupClose')?.addEventListener('click', hidePopup);
    document.getElementById('studentVirtualClassPopupLater')?.addEventListener('click', hidePopup);
}

// Placeholder sidebar items functionality
function initSidebarPlaceholders() {
    const sidebarLinks = document.querySelectorAll('nav a[href="#"]');
    sidebarLinks.forEach((link) => {
        link.addEventListener('click', (e) => {
            e.preventDefault();
            const label = link.querySelector('span:last-child')?.textContent || 'This feature';
            toast(`${label} will be available in later phases`, 'info');
        });
    });
}

// Ensure icon-only action buttons always carry an accessible label.
function initIconButtonLabels() {
    document.querySelectorAll('.btn-icon[title]').forEach((btn) => {
        if (!btn.getAttribute('aria-label')) {
            btn.setAttribute('aria-label', btn.getAttribute('title'));
        }
    });
}

// Clean loading state + double-click prevention for standard write forms.
// Scoped safely so AJAX forms (which call preventDefault) and GET forms are untouched.
function initSmartFormButtons() {
    document.addEventListener('submit', (e) => {
        const form = e.target;
        if (!(form instanceof HTMLFormElement)) return;
        if (e.defaultPrevented) return;

        const method = (form.getAttribute('method') || 'GET').toUpperCase();
        if (method === 'GET') return;
        if (form.target === '_blank' || form.hasAttribute('data-no-loading')) return;

        const submitter = e.submitter instanceof HTMLElement
            ? e.submitter
            : form.querySelector('button[type="submit"], button:not([type])');

        if (!submitter || !(submitter instanceof HTMLButtonElement)) return;
        if (submitter.disabled || submitter.dataset.noLoading !== undefined) return;
        if (submitter.classList.contains('dropdown-item-button')) return;

        // Defer by 0ms so any inline submit listener that calls preventDefault() runs first.
        window.setTimeout(() => {
            if (e.defaultPrevented) return;

            // Preserve named submit button value before disabling.
            if (submitter.name && !form.querySelector(`input[type="hidden"][data-submitter-mirror="${CSS.escape(submitter.name)}"]`)) {
                const hidden = document.createElement('input');
                hidden.type = 'hidden';
                hidden.name = submitter.name;
                hidden.value = submitter.value;
                hidden.dataset.submitterMirror = submitter.name;
                form.appendChild(hidden);
            }

            if (!submitter.dataset.originalHtml) {
                submitter.dataset.originalHtml = submitter.innerHTML;
            }

            const rect = submitter.getBoundingClientRect();
            if (rect.width > 0) {
                submitter.style.minWidth = `${Math.ceil(rect.width)}px`;
            }

            submitter.disabled = true;
            submitter.classList.add('is-loading');
            submitter.setAttribute('aria-busy', 'true');

            const isLoginForm = form.action && /\/login(\b|$)/i.test(form.action) && form.querySelector('input[type="password"]');
            if (isLoginForm) {
                submitter.innerHTML = '<i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i> Signing in…';
                return;
            }

            const existingIcon = submitter.querySelector('i');
            if (existingIcon) {
                existingIcon.dataset.originalClass = existingIcon.className;
                existingIcon.className = 'fa-solid fa-spinner fa-spin';
            } else if (!submitter.classList.contains('btn-icon')) {
                const spin = document.createElement('i');
                spin.className = 'fa-solid fa-spinner fa-spin';
                spin.setAttribute('aria-hidden', 'true');
                submitter.prepend(spin);
            }
        }, 0);
    });

    // Restore buttons cleanly if the user navigates back via browser bfcache.
    window.addEventListener('pageshow', () => {
        document.querySelectorAll('button.is-loading').forEach((btn) => {
            btn.disabled = false;
            btn.classList.remove('is-loading');
            btn.removeAttribute('aria-busy');
            btn.style.minWidth = '';
            if (btn.dataset.originalHtml) {
                btn.innerHTML = btn.dataset.originalHtml;
            }
        });
        document.querySelectorAll('input[data-submitter-mirror]').forEach((el) => el.remove());
    });
}

// Clean, zero-reload pagination for dashboard panels ([data-dash-paginate]).
function initDashboardPagination() {
    document.querySelectorAll('[data-dash-paginate]').forEach((panel) => {
        if (panel.dataset.dashPaginateInit === '1') return;
        const perPage = Math.max(1, parseInt(panel.dataset.dashPaginate || '5', 10) || 5);
        const itemSelector = panel.dataset.paginateItems || '.dash-list-item';
        const items = Array.from(panel.querySelectorAll(itemSelector));
        if (items.length <= perPage) return;

        panel.dataset.dashPaginateInit = '1';
        const total = items.length;
        const totalPages = Math.ceil(total / perPage);
        let currentPage = 1;

        const pager = document.createElement('nav');
        pager.className = 'dash-pager';
        pager.setAttribute('aria-label', (panel.querySelector('h4, h3')?.textContent?.trim() || 'Panel') + ' pagination');

        const info = document.createElement('span');
        info.className = 'dash-pager-info';

        const controls = document.createElement('div');
        controls.className = 'dash-pager-controls';

        pager.append(info, controls);
        panel.appendChild(pager);

        const buildPages = (cur, last) => {
            let start = Math.max(1, cur - 1);
            let end = Math.min(last, cur + 1);
            if (cur <= 2) end = Math.min(last, 3);
            else if (cur >= last - 1) start = Math.max(1, last - 2);
            const out = [];
            if (start > 1) {
                out.push(1);
                if (start > 2) out.push('…');
            }
            for (let i = start; i <= end; i += 1) out.push(i);
            if (end < last) {
                if (end < last - 1) out.push('…');
                out.push(last);
            }
            return out;
        };

        const render = (page) => {
            currentPage = Math.min(Math.max(1, page), totalPages);
            const startIdx = (currentPage - 1) * perPage;
            const endIdx = Math.min(startIdx + perPage, total);

            items.forEach((el, idx) => {
                const visible = idx >= startIdx && idx < endIdx;
                el.hidden = !visible;
            });

            info.textContent = `Showing ${startIdx + 1}–${endIdx} of ${total}`;
            controls.innerHTML = '';

            const mkBtn = (label, targetPage, { active = false, disabled = false, ariaLabel = null, html = null } = {}) => {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'dash-pager-btn' + (active ? ' is-active' : '') + (disabled ? ' is-disabled' : '');
                if (html) btn.innerHTML = html;
                else btn.textContent = String(label);
                if (ariaLabel) btn.setAttribute('aria-label', ariaLabel);
                if (active) btn.setAttribute('aria-current', 'page');
                btn.disabled = disabled || active;
                if (!btn.disabled) {
                    btn.addEventListener('click', () => render(targetPage));
                }
                return btn;
            };

            controls.appendChild(mkBtn('Prev', currentPage - 1, {
                disabled: currentPage === 1,
                ariaLabel: 'Previous page',
                html: '<i class="fa-solid fa-chevron-left" aria-hidden="true"></i>',
            }));

            buildPages(currentPage, totalPages).forEach((p) => {
                if (p === '…') {
                    const el = document.createElement('span');
                    el.className = 'dash-pager-ellipsis';
                    el.setAttribute('aria-hidden', 'true');
                    el.textContent = '…';
                    controls.appendChild(el);
                } else {
                    controls.appendChild(mkBtn(p, p, { active: p === currentPage, ariaLabel: `Page ${p}` }));
                }
            });

            controls.appendChild(mkBtn('Next', currentPage + 1, {
                disabled: currentPage === totalPages,
                ariaLabel: 'Next page',
                html: '<i class="fa-solid fa-chevron-right" aria-hidden="true"></i>',
            }));
        };

        render(1);
    });
}

document.addEventListener('DOMContentLoaded', () => {
    initMobileMenu();
    initNotifications();
    initSidebarPlaceholders();
    initIconButtonLabels();
    initSmartFormButtons();
    initDashboardPagination();
});

// Dismissible alert delegation (components with data-dismiss)
document.addEventListener('click', (e) => {
    const dismiss = e.target.closest('[data-dismiss]');
    if (!dismiss) return;
    const alertEl = dismiss.closest('[role="alert"], [role="status"], .profile-alert, [data-alert]');
    if (alertEl) alertEl.remove();
});

window.LMS = { toast, emptyState };
