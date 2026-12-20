@auth
<div id="qjOverlay" hidden
     role="dialog"
     aria-modal="true"
     aria-label="Quick Jump Menu"
     style="position:fixed;inset:0;z-index:10050;background:rgba(2,6,23,.58);backdrop-filter:blur(4px);display:flex;align-items:flex-start;justify-content:center;padding:12vh 16px 24px;">
    <div style="width:min(520px,100%);border-radius:14px;background:var(--dash-surface);border:1px solid var(--dash-line);box-shadow:0 24px 64px rgba(2,6,23,.42);overflow:hidden;">
        <div style="display:flex;align-items:center;gap:10px;padding:12px 16px;border-bottom:1px solid var(--dash-line);">
            <i class="fa-solid fa-magnifying-glass" style="color:var(--dash-muted);font-size:14px;"></i>
            <input type="text"
                   id="qjInput"
                   autocomplete="off"
                   placeholder="Jump to any page or module... (Esc to close)"
                   style="flex:1;background:transparent;border:0;outline:0;color:var(--dash-text);font-size:14px;padding:4px 0;">
            <kbd style="font-size:10px;font-weight:700;padding:3px 7px;border-radius:5px;border:1px solid var(--dash-line);color:var(--dash-muted);">ESC</kbd>
        </div>
        <div id="qjList" style="max-height:320px;overflow-y:auto;padding:6px;"></div>
        <div style="display:flex;justify-content:space-between;align-items:center;padding:8px 14px;border-top:1px solid var(--dash-line);font-size:11px;color:var(--dash-muted);background:var(--dash-surface-2);">
            <span><kbd style="font-weight:700;">↑↓</kbd> navigate · <kbd style="font-weight:700;">Enter</kbd> open</span>
            <span>Shortcut: <strong>Ctrl + K</strong></span>
        </div>
    </div>
</div>

<script>
(function () {
    var overlay = document.getElementById('qjOverlay');
    var input = document.getElementById('qjInput');
    var listEl = document.getElementById('qjList');
    if (!overlay || !input || !listEl) return;

    var links = [];
    var filtered = [];
    var activeIdx = 0;

    function collectLinks() {
        var seen = {};
        links = [];
        document.querySelectorAll('#sidebar a.nav-link[href]').forEach(function (a) {
            var href = a.getAttribute('href') || '';
            var label = (a.innerText || a.textContent || '').replace(/\s+/g, ' ').trim();
            if (!href || href === '#' || !label || seen[href]) return;
            seen[href] = true;
            var iconEl = a.querySelector('i');
            links.push({
                label: label,
                href: href,
                icon: iconEl ? iconEl.className : 'fa-solid fa-arrow-right',
            });
        });
    }

    function render() {
        var q = (input.value || '').trim().toLowerCase();
        filtered = links.filter(function (item) {
            return !q || item.label.toLowerCase().indexOf(q) !== -1;
        });
        if (activeIdx >= filtered.length) activeIdx = 0;
        if (filtered.length === 0) {
            listEl.innerHTML = '<div style="padding:20px;text-align:center;color:var(--dash-muted);font-size:13px;">No matching page found.</div>';
            return;
        }
        listEl.innerHTML = filtered.map(function (item, i) {
            var isSel = i === activeIdx;
            return '<a href="' + item.href.replace(/"/g, '&quot;') + '" data-qj-idx="' + i + '" '
                + 'style="display:flex;align-items:center;gap:10px;padding:10px 12px;border-radius:8px;text-decoration:none;font-size:13px;font-weight:600;'
                + 'color:' + (isSel ? '#ffffff' : 'var(--dash-text)') + ';'
                + 'background:' + (isSel ? '#2563eb' : 'transparent') + ';">'
                + '<i class="' + item.icon + '" style="width:16px;text-align:center;opacity:' + (isSel ? '1' : '0.75') + ';"></i>'
                + '<span>' + item.label.replace(/</g, '&lt;') + '</span>'
                + '</a>';
        }).join('');
    }

    function open() {
        collectLinks();
        input.value = '';
        activeIdx = 0;
        overlay.hidden = false;
        overlay.style.display = 'flex';
        render();
        setTimeout(function () { input.focus(); }, 10);
    }

    function close() {
        overlay.hidden = true;
        overlay.style.display = 'none';
    }

    // Keep hidden cleanly on initial paint
    close();

    document.addEventListener('keydown', function (e) {
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
            e.preventDefault();
            if (overlay.hidden) open(); else close();
            return;
        }
        if (overlay.hidden) return;
        if (e.key === 'Escape') {
            e.preventDefault();
            close();
        } else if (e.key === 'ArrowDown') {
            e.preventDefault();
            if (filtered.length > 0) { activeIdx = (activeIdx + 1) % filtered.length; render(); }
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            if (filtered.length > 0) { activeIdx = (activeIdx - 1 + filtered.length) % filtered.length; render(); }
        } else if (e.key === 'Enter' && filtered[activeIdx]) {
            e.preventDefault();
            window.location.href = filtered[activeIdx].href;
        }
    });

    input.addEventListener('input', function () { activeIdx = 0; render(); });
    overlay.addEventListener('click', function (e) { if (e.target === overlay) close(); });
})();
</script>
@endauth
