@php
    $hideShortcut = ! auth()->check()
        || ! auth()->user()->isStudent()
        || request()->routeIs(
            'student.assistant.*',
            'student.classes.quizzes.attempt.*',
            'student.classes.exams.attempt.*',
            'student.classes.exams.confirm',
            'student.classes.virtual_classes.room'
        );

    $chatbotSetting = null;
    if (! $hideShortcut) {
        try {
            $chatbotSetting = \App\Models\AiChatbotSetting::current();
            if (! $chatbotSetting->is_enabled) {
                $hideShortcut = true;
            }
        } catch (\Throwable) {
            $hideShortcut = true;
        }
    }
@endphp

@if(! $hideShortcut && $chatbotSetting)
@php
    $quickBotName = $chatbotSetting->bot_name ?: 'Study Assistant';
@endphp

<div class="ai-fab-root" id="studentAiShortcutRoot"
     data-store-url="{{ route('student.assistant.store') }}"
     data-full-url="{{ route('student.assistant.index') }}"
     data-bot-name="{{ $quickBotName }}">

    {{-- Quick-Chat Popover Drawer --}}
    <section class="ai-fab-drawer" id="studentAiDrawer" hidden role="dialog" aria-label="{{ $quickBotName }} quick chat">
        <header class="ai-fab-head">
            <div class="ai-fab-head-info">
                <span class="ai-fab-avatar"><i class="fa-solid fa-robot"></i></span>
                <div style="min-width:0;">
                    <strong class="ai-fab-title">{{ $quickBotName }}</strong>
                    <span class="ai-fab-sub">Quick Study Shortcut</span>
                </div>
            </div>
            <div class="ai-fab-head-actions">
                <a href="{{ route('student.assistant.index') }}" class="ai-fab-full-link" title="Open full Study Assistant">
                    <i class="fa-solid fa-up-right-from-square"></i> Full Chat
                </a>
                <button type="button" class="ai-fab-close" id="studentAiCloseBtn" aria-label="Close quick chat" title="Close (Esc)">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>
        </header>

        <div class="ai-fab-messages" id="studentAiMessages">
            <div class="ai-fab-welcome" id="studentAiWelcome">
                <p>Need quick help while studying? Ask a question here or open the full chat for study modes &amp; history.</p>
                <div class="ai-fab-chips">
                    <button type="button" class="ai-fab-chip" data-prompt="What are my upcoming deadlines and what should I prioritize first?">
                        <i class="fa-regular fa-clock"></i> My deadlines
                    </button>
                    <button type="button" class="ai-fab-chip" data-prompt="Explain my current lesson topic simply with a quick example.">
                        <i class="fa-solid fa-lightbulb"></i> Explain simply
                    </button>
                    <button type="button" class="ai-fab-chip" data-prompt="Quiz me with 3 short review questions from my enrolled courses.">
                        <i class="fa-solid fa-list-check"></i> Quick 3-item quiz
                    </button>
                    <button type="button" class="ai-fab-chip" data-prompt="Bigyan mo ako ng maikling study plan ngayong araw sa Taglish.">
                        <i class="fa-solid fa-sparkles"></i> Taglish study plan
                    </button>
                </div>
            </div>
        </div>

        <form class="ai-fab-form" id="studentAiForm" data-no-loading>
            <input type="text"
                   id="studentAiInput"
                   class="ai-fab-input"
                   maxlength="1000"
                   placeholder="Ask {{ $quickBotName }}..."
                   autocomplete="off"
                   aria-label="Quick chat message"
                   required>
            <button type="button" id="studentAiStopBtn" class="ai-fab-stop" hidden title="Stop generating" aria-label="Stop generating">
                <i class="fa-solid fa-stop"></i>
            </button>
            <button type="submit" id="studentAiSendBtn" class="ai-fab-send" title="Send message" aria-label="Send message">
                <i class="fa-solid fa-paper-plane"></i>
            </button>
        </form>
    </section>

    {{-- Floating Launcher Button --}}
    <button type="button"
            class="ai-fab-launcher"
            id="studentAiShortcutBtn"
            aria-expanded="false"
            aria-controls="studentAiDrawer"
            title="Open {{ $quickBotName }} (Alt+A)">
        <span class="ai-fab-launcher-icon"><i class="fa-solid fa-robot"></i></span>
        <span class="ai-fab-launcher-label">AI Tutor</span>
    </button>
</div>

<style>
.ai-fab-root {
    position: fixed;
    right: 20px;
    bottom: 20px;
    z-index: 950;
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    gap: 12px;
    font-family: inherit;
}

.ai-fab-launcher {
    display: inline-flex;
    align-items: center;
    gap: 9px;
    padding: 11px 18px 11px 14px;
    border-radius: 999px;
    border: 1px solid rgba(96, 165, 250, .45);
    background: linear-gradient(135deg, #2563eb 0%, #0ea5e9 100%);
    color: #ffffff;
    font-size: .86rem;
    font-weight: 750;
    cursor: pointer;
    box-shadow: 0 10px 28px rgba(37, 99, 235, .38);
    transition: transform .18s ease, box-shadow .18s ease, filter .18s ease;
}
.ai-fab-launcher:hover {
    transform: translateY(-2px);
    box-shadow: 0 14px 34px rgba(37, 99, 235, .48);
    filter: brightness(1.05);
}
.ai-fab-launcher-icon {
    width: 26px;
    height: 26px;
    border-radius: 50%;
    background: rgba(255, 255, 255, .18);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: .88rem;
}

.ai-fab-drawer {
    width: 375px;
    max-width: calc(100vw - 24px);
    height: 490px;
    max-height: calc(100vh - 110px);
    display: flex;
    flex-direction: column;
    border-radius: 16px;
    overflow: hidden;
    background: var(--dash-surface, #111b2e);
    border: 1px solid var(--dash-line, rgba(148, 163, 184, .24));
    box-shadow: 0 22px 54px rgba(2, 6, 23, .52);
    color: var(--dash-text, #eef4ff);
}
.ai-fab-drawer[hidden] { display: none !important; }
body.light-mode .ai-fab-drawer {
    background: #ffffff;
    border-color: #cbd5e1;
    color: #0f172a;
    box-shadow: 0 20px 48px rgba(15, 23, 42, .18);
}

.ai-fab-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    padding: 12px 14px;
    background: linear-gradient(135deg, rgba(37, 99, 235, .22), rgba(14, 165, 233, .14));
    border-bottom: 1px solid var(--dash-line, rgba(148, 163, 184, .18));
}
body.light-mode .ai-fab-head {
    background: linear-gradient(135deg, #eff6ff, #f0f9ff);
    border-bottom-color: #e2e8f0;
}
.ai-fab-head-info { display: flex; align-items: center; gap: 10px; min-width: 0; }
.ai-fab-avatar {
    width: 34px;
    height: 34px;
    border-radius: 10px;
    background: linear-gradient(135deg, #2563eb, #0ea5e9);
    color: #fff;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}
.ai-fab-title { display: block; font-size: .88rem; font-weight: 750; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.ai-fab-sub { display: block; font-size: .7rem; color: var(--dash-muted, #94a3b8); }
.ai-fab-head-actions { display: flex; align-items: center; gap: 6px; flex-shrink: 0; }
.ai-fab-full-link {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 5px 9px;
    border-radius: 8px;
    font-size: .72rem;
    font-weight: 700;
    text-decoration: none;
    background: rgba(59, 130, 246, .16);
    color: #60a5fa;
    border: 1px solid rgba(59, 130, 246, .3);
}
.ai-fab-full-link:hover { background: rgba(59, 130, 246, .26); }
body.light-mode .ai-fab-full-link { background: #dbeafe; color: #1d4ed8; border-color: #93c5fd; }
.ai-fab-close {
    width: 30px;
    height: 30px;
    border-radius: 8px;
    border: 1px solid transparent;
    background: transparent;
    color: var(--dash-muted, #94a3b8);
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}
.ai-fab-close:hover { background: rgba(148, 163, 184, .16); color: inherit; }

.ai-fab-messages {
    flex: 1;
    min-height: 0;
    overflow-y: auto;
    padding: 14px;
    display: flex;
    flex-direction: column;
    gap: 10px;
}
.ai-fab-welcome p {
    margin: 0 0 12px;
    font-size: .82rem;
    line-height: 1.5;
    color: var(--dash-muted, #94a3b8);
}
.ai-fab-chips {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 8px;
}
.ai-fab-chip {
    display: flex;
    align-items: center;
    gap: 6px;
    padding: 8px 10px;
    border-radius: 10px;
    border: 1px solid var(--dash-line, rgba(148, 163, 184, .22));
    background: var(--dash-surface-raised, rgba(148, 163, 184, .08));
    color: var(--dash-text, #eef4ff);
    font-size: .75rem;
    font-weight: 600;
    text-align: left;
    cursor: pointer;
    transition: border-color .15s ease, transform .15s ease;
}
.ai-fab-chip:hover { border-color: #3b82f6; transform: translateY(-1px); }
.ai-fab-chip i { color: #38bdf8; }
body.light-mode .ai-fab-chip { background: #f8fafc; color: #1e293b; border-color: #cbd5e1; }

.ai-fab-bubble {
    max-width: 88%;
    padding: 9px 12px;
    border-radius: 12px;
    font-size: .83rem;
    line-height: 1.5;
    word-break: break-word;
}
.ai-fab-bubble--user {
    align-self: flex-end;
    background: #2563eb;
    color: #ffffff;
    border-bottom-right-radius: 4px;
}
.ai-fab-bubble--assistant {
    align-self: flex-start;
    background: var(--dash-surface-raised, #1b2437);
    border: 1px solid var(--dash-line, rgba(148, 163, 184, .18));
    color: var(--dash-text, #eef4ff);
    border-bottom-left-radius: 4px;
}
body.light-mode .ai-fab-bubble--assistant { background: #f1f5f9; color: #0f172a; border-color: #e2e8f0; }
.ai-fab-bubble p { margin: 0 0 6px; }
.ai-fab-bubble p:last-child { margin-bottom: 0; }
.ai-fab-bubble ul { margin: 4px 0 6px 16px; padding: 0; }
.ai-fab-bubble code { padding: 1px 4px; border-radius: 4px; background: rgba(15, 23, 42, .3); font-size: .82em; }
body.light-mode .ai-fab-bubble code { background: #e2e8f0; }

.ai-fab-form {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 10px 12px;
    border-top: 1px solid var(--dash-line, rgba(148, 163, 184, .18));
    background: var(--dash-surface, #111b2e);
}
body.light-mode .ai-fab-form { background: #ffffff; border-top-color: #e2e8f0; }
.ai-fab-input {
    flex: 1;
    min-width: 0;
    padding: 8px 12px;
    border-radius: 10px;
    border: 1px solid var(--dash-line, rgba(148, 163, 184, .26));
    background: var(--dash-bg, #0b1322);
    color: var(--dash-text, #eef4ff);
    font-size: .84rem;
    outline: none;
}
.ai-fab-input:focus { border-color: #3b82f6; }
body.light-mode .ai-fab-input { background: #f8fafc; color: #0f172a; border-color: #cbd5e1; }
.ai-fab-send, .ai-fab-stop {
    width: 36px;
    height: 36px;
    border-radius: 10px;
    border: none;
    color: #fff;
    cursor: pointer;
    flex-shrink: 0;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}
.ai-fab-send[hidden], .ai-fab-stop[hidden] { display: none !important; }
.ai-fab-send { background: #2563eb; }
.ai-fab-send:hover:not(:disabled) { background: #1d4ed8; }
.ai-fab-stop { background: #e11d48; }
.ai-fab-stop:hover { background: #be123c; }

@media (max-width: 520px) {
    .ai-fab-root { right: 14px; bottom: 14px; }
    .ai-fab-launcher { padding: 12px; }
    .ai-fab-launcher-label { display: none; }
    .ai-fab-drawer { width: calc(100vw - 24px); height: 72vh; }
    .ai-fab-chips { grid-template-columns: 1fr; }
}
</style>

<script>
(function () {
    const root = document.getElementById('studentAiShortcutRoot');
    if (!root) return;

    const btn = document.getElementById('studentAiShortcutBtn');
    const drawer = document.getElementById('studentAiDrawer');
    const closeBtn = document.getElementById('studentAiCloseBtn');
    const messagesEl = document.getElementById('studentAiMessages');
    const form = document.getElementById('studentAiForm');
    const input = document.getElementById('studentAiInput');
    const sendBtn = document.getElementById('studentAiSendBtn');
    const stopBtn = document.getElementById('studentAiStopBtn');
    const storeUrl = root.dataset.storeUrl || '';

    let conversationId = null;
    let busy = false;
    let abortCtrl = null;

    function csrfToken() {
        return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    }

    function esc(s) {
        return String(s || '')
            .replace(/&/g, '&amp;').replace(/</g, '&lt;')
            .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function simpleMarkdown(raw) {
        let html = esc(raw)
            .replace(/`([^`\n]+)`/g, '<code>$1</code>')
            .replace(/\*\*([^*\n]+)\*\*/g, '<strong>$1</strong>');
        const lines = html.split('\n');
        const out = [];
        let inList = false;
        lines.forEach(function (line) {
            const t = line.trim();
            if (/^[-*•]\s+/.test(t)) {
                if (!inList) { out.push('<ul>'); inList = true; }
                out.push('<li>' + t.replace(/^[-*•]\s+/, '') + '</li>');
            } else {
                if (inList) { out.push('</ul>'); inList = false; }
                if (t) out.push('<p>' + line + '</p>');
            }
        });
        if (inList) out.push('</ul>');
        return out.join('') || '<p>' + esc(raw) + '</p>';
    }

    function setOpen(open) {
        drawer.hidden = !open;
        btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open) setTimeout(function () { input?.focus(); }, 60);
    }

    function setBusy(state) {
        busy = state;
        if (sendBtn) { sendBtn.hidden = state; sendBtn.disabled = state; }
        if (stopBtn) stopBtn.hidden = !state;
        if (input) input.disabled = state;
    }

    function appendBubble(role, text, loading) {
        const w = document.getElementById('studentAiWelcome');
        if (w) w.remove();
        const div = document.createElement('div');
        div.className = 'ai-fab-bubble ai-fab-bubble--' + role;
        if (loading) {
            div.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Thinking...';
        } else if (role === 'user') {
            div.textContent = text;
        } else {
            div.innerHTML = simpleMarkdown(text);
        }
        messagesEl.appendChild(div);
        messagesEl.scrollTop = messagesEl.scrollHeight;
        return div;
    }

    function send(text) {
        const msg = String(text || '').trim();
        if (!msg || busy || !storeUrl) return;

        appendBubble('user', msg, false);
        input.value = '';
        const pending = appendBubble('assistant', '', true);
        setBusy(true);

        abortCtrl = new AbortController();
        const payload = { message: msg, study_mode: 'tutor' };
        if (conversationId) payload.conversation_id = conversationId;

        fetch(storeUrl, {
            method: 'POST',
            credentials: 'same-origin',
            signal: abortCtrl.signal,
            headers: {
                'X-CSRF-TOKEN': csrfToken(),
                'Accept': 'application/json',
                'Content-Type': 'application/json',
            },
            body: JSON.stringify(payload),
        })
        .then(function (r) {
            if (r.ok) return r.json();
            return r.json().catch(function () { return null; }).then(function (b) {
                const err = new Error((b && b.message) ? b.message : ('HTTP ' + r.status));
                err.status = r.status;
                throw err;
            });
        })
        .then(function (data) {
            pending.innerHTML = simpleMarkdown((data && data.reply) || 'Sorry, I could not answer that right now.');
            if (data && data.conversation_id) conversationId = Number(data.conversation_id);
            if (data && data.csrf_token) {
                const meta = document.querySelector('meta[name="csrf-token"]');
                if (meta) meta.setAttribute('content', data.csrf_token);
            }
            messagesEl.scrollTop = messagesEl.scrollHeight;
        })
        .catch(function (err) {
            if (err && err.name === 'AbortError') {
                pending.innerHTML = '<em>Generation stopped.</em>';
            } else if (err && err.status === 419) {
                pending.textContent = 'Session expired. Refresh the page and try again.';
            } else if (err && err.status === 429) {
                pending.textContent = 'Too many messages — wait a few seconds and try again.';
            } else {
                pending.textContent = (err && err.message) ? err.message : 'Something went wrong. Please try again.';
            }
        })
        .finally(function () {
            abortCtrl = null;
            setBusy(false);
            input?.focus();
        });
    }

    btn.addEventListener('click', function () { setOpen(drawer.hidden); });
    closeBtn?.addEventListener('click', function () { setOpen(false); });
    stopBtn?.addEventListener('click', function () { if (abortCtrl) abortCtrl.abort(); });

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        send(input.value);
    });

    messagesEl.addEventListener('click', function (e) {
        const chip = e.target.closest('.ai-fab-chip');
        if (chip) send(chip.dataset.prompt || '');
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && !drawer.hidden) { setOpen(false); return; }
        if (e.altKey && (e.key === 'a' || e.key === 'A')) {
            e.preventDefault();
            setOpen(drawer.hidden);
        }
    });

    setBusy(false);
})();
</script>
@endif
