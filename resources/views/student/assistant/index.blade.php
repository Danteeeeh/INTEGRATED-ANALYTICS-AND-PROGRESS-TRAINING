@extends('layouts.student')
@section('title', $setting->bot_name ?: 'Study Assistant')
@php($activeNav = 'assistant')

@section('page-title-bar')
<div class="page-title-bar">
    <h2 class="page-title">
        <i class="fa-solid fa-robot"></i>
        {{ $setting->bot_name ?: 'Study Assistant' }}
    </h2>
    <div class="page-actions" style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
        @if($llmConfig['configured'])
            <span class="ai-mode-pill ai-mode-pill--llm" title="Connected to external LLM provider">
                <i class="fa-solid fa-sparkles"></i>
                {{ $llmConfig['provider_label'] }} · {{ $llmConfig['model'] }}
            </span>
        @else
            <span class="ai-mode-pill ai-mode-pill--local" title="Answering from live LMS data, lessons, and study notes">
                <i class="fa-solid fa-database"></i>
                Local LMS Mode
            </span>
        @endif
        <a href="{{ route('student.ai-trainer.index') }}" class="btn btn-secondary btn-sm">
            <i class="fa-solid fa-sliders"></i> Train Your AI
        </a>
    </div>
</div>
@endsection

@section('content')
<div class="gpt-shell" id="gptShell"
     data-store-url="{{ route('student.assistant.store') }}"
     data-show-url-template="{{ route('student.assistant.conversations.show', ['conversation' => '__ID__']) }}"
     data-delete-url-template="{{ route('student.assistant.conversations.destroy', ['conversation' => '__ID__']) }}"
     data-active-conversation="{{ $activeConversation?->id ?? '' }}">

    {{-- Left Sidebar: Conversation History + Course Focus --}}
    <aside class="gpt-sidebar" id="gptSidebar">
        <div class="gpt-sidebar-top">
            <button type="button" id="newChatBtn" class="gpt-new-btn">
                <i class="fa-solid fa-plus"></i> New Chat
            </button>
            <div class="gpt-course-scope">
                <label for="courseScopeSelect" class="gpt-scope-label">
                    <i class="fa-solid fa-book-open"></i> Course focus
                </label>
                <select id="courseScopeSelect" class="gpt-scope-select">
                    <option value="">All enrolled courses</option>
                    @foreach($courses as $course)
                        <option value="{{ $course->id }}" @selected($activeConversation?->course_id === $course->id)>
                            {{ $course->code }} — {{ \Illuminate\Support\Str::limit($course->title, 28) }}
                        </option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="gpt-thread-heading">Recent Chats</div>
        <div class="gpt-thread-list" id="threadList">
            @forelse($conversations as $conv)
                <div class="gpt-thread-item {{ $activeConversation?->id === $conv->id ? 'is-active' : '' }}"
                     data-conversation-id="{{ $conv->id }}">
                    <button type="button" class="gpt-thread-open" data-conversation-id="{{ $conv->id }}">
                        <span class="gpt-thread-title">{{ $conv->title }}</span>
                        <span class="gpt-thread-meta">
                            @if($conv->course)
                                <span class="gpt-thread-course">{{ $conv->course->code }}</span>
                            @endif
                            <span>{{ $conv->last_message_at?->diffForHumans(short: true) ?? $conv->created_at?->diffForHumans(short: true) }}</span>
                        </span>
                    </button>
                    <button type="button"
                            class="gpt-thread-delete"
                            data-conversation-id="{{ $conv->id }}"
                            title="Delete chat"
                            aria-label="Delete chat">
                        <i class="fa-solid fa-trash-can"></i>
                    </button>
                </div>
            @empty
                <div class="gpt-thread-empty" id="threadEmptyState">
                    No saved chats yet. Start a conversation!
                </div>
            @endforelse
        </div>
    </aside>

    {{-- Main Chat Canvas --}}
    <section class="gpt-main">
        <header class="gpt-main-head">
            <div class="gpt-main-head-left">
                <button type="button" class="gpt-mobile-menu-btn" id="toggleSidebarBtn" aria-label="Toggle chat history">
                    <i class="fa-solid fa-bars"></i>
                </button>
                <div>
                    <h3 id="chatHeaderTitle">{{ $activeConversation?->title ?? ($setting->bot_name ?: 'LMS Study Assistant') }}</h3>
                    <p class="gpt-main-sub">
                        Grounded in your enrolled courses, published lessons, deadlines, school guides &amp; study notes
                    </p>
                </div>
            </div>
        </header>

        <div id="chatBox" class="gpt-messages">
            @if($activeConversation && $activeConversation->messages->isNotEmpty())
                @foreach($activeConversation->messages as $msg)
                    <div class="gpt-msg gpt-msg--{{ $msg->role }}">
                        <div class="gpt-avatar">
                            <i class="fa-solid {{ $msg->role === 'user' ? 'fa-user' : 'fa-robot' }}"></i>
                        </div>
                        <div class="gpt-msg-body">
                            <div class="gpt-msg-meta">
                                <strong>{{ $msg->role === 'user' ? 'You' : ($setting->bot_name ?: 'Study Assistant') }}</strong>
                                @if($msg->role === 'assistant' && $msg->model)
                                    <span class="gpt-model-tag">{{ $msg->model }}</span>
                                @endif
                            </div>
                            <div class="gpt-msg-content" data-raw-markdown="{{ $msg->content }}"></div>
                            @php($msgSources = $msg->metadata['sources'] ?? [])
                            @if($msg->role === 'assistant' && !empty($msgSources))
                                <div class="gpt-sources">
                                    @foreach($msgSources as $src)
                                        <span class="gpt-source-chip">
                                            <i class="fa-solid {{ ($src['type'] ?? '') === 'lesson' ? 'fa-book-open' : (($src['type'] ?? '') === 'note' ? 'fa-note-sticky' : 'fa-graduation-cap') }}"></i>
                                            {{ $src['label'] ?? '' }}
                                        </span>
                                    @endforeach
                                </div>
                            @endif
                            @if($msg->role === 'assistant')
                                <div class="gpt-msg-actions">
                                    <button type="button" class="gpt-copy-btn" data-copy-text="{{ $msg->content }}">
                                        <i class="fa-regular fa-copy"></i> Copy
                                    </button>
                                </div>
                            @endif
                        </div>
                    </div>
                @endforeach
            @else
                <div class="gpt-welcome" id="welcomePane">
                    <div class="gpt-welcome-icon"><i class="fa-solid fa-robot"></i></div>
                    <h3>{{ $setting->bot_name ?: 'LMS Study Assistant' }}</h3>
                    <p>{{ $setting->welcome_message ?: \App\Models\AiChatbotSetting::defaultWelcomeMessage() }}</p>

                    <div class="gpt-prompts-grid">
                        @foreach($suggestedPrompts as $prompt)
                            <button type="button" class="gpt-prompt-card" data-prompt="{{ $prompt }}">
                                <i class="fa-regular fa-comment-dots"></i>
                                <span>{{ $prompt }}</span>
                            </button>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>

        <form id="chatForm" class="gpt-composer">
            @csrf
            <div class="gpt-composer-inner">
                <textarea id="message"
                          name="message"
                          rows="1"
                          maxlength="2000"
                          placeholder="Ask anything about your lessons, deadlines, or study topics... (Enter to send, Shift+Enter for new line)"
                          class="gpt-textarea"
                          @disabled(! $setting->is_enabled)
                          required></textarea>
                <button type="submit" id="chatSubmit" class="gpt-send-btn" @disabled(! $setting->is_enabled) title="Send message">
                    <i class="fa-solid fa-paper-plane"></i>
                </button>
            </div>
            <div class="gpt-composer-foot">
                <span>AI can make mistakes. Official grades and enrollments are managed by Academic Affairs (AA).</span>
                <span id="charCounter">0 / 2000</span>
            </div>
        </form>
    </section>
</div>

<script>
(function () {
    const shell = document.getElementById('gptShell');
    const sidebar = document.getElementById('gptSidebar');
    const toggleSidebarBtn = document.getElementById('toggleSidebarBtn');
    const box = document.getElementById('chatBox');
    const form = document.getElementById('chatForm');
    const input = document.getElementById('message');
    const submitBtn = document.getElementById('chatSubmit');
    const newChatBtn = document.getElementById('newChatBtn');
    const courseScopeSelect = document.getElementById('courseScopeSelect');
    const threadList = document.getElementById('threadList');
    const headerTitle = document.getElementById('chatHeaderTitle');
    const charCounter = document.getElementById('charCounter');

    const storeUrl = shell.dataset.storeUrl;
    const showUrlTemplate = shell.dataset.showUrlTemplate;
    const deleteUrlTemplate = shell.dataset.deleteUrlTemplate;
    const botName = @json($setting->bot_name ?: 'Study Assistant');
    const welcomeText = @json($setting->welcome_message ?: \App\Models\AiChatbotSetting::defaultWelcomeMessage());
    const suggestedPrompts = @json($suggestedPrompts);

    let activeConversationId = shell.dataset.activeConversation ? Number(shell.dataset.activeConversation) : null;
    let isBusy = false;

    function csrfToken() {
        const meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    }

    function escapeHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    // Safe Markdown renderer (escapes HTML first, then formats code blocks, headings, lists, bold/italic/inline code)
    function renderMarkdown(raw) {
        const text = String(raw || '');
        const codeBlocks = [];

        let safe = text.replace(/```([a-zA-Z0-9_+-]*)\n?([\s\S]*?)```/g, function (_, lang, code) {
            const idx = codeBlocks.length;
            const langLabel = lang ? '<div class="gpt-code-lang">' + escapeHtml(lang) + '</div>' : '';
            codeBlocks.push('<pre class="gpt-code-block">' + langLabel + '<code>' + escapeHtml(code.replace(/\n$/, '')) + '</code></pre>');
            return '@@CODEBLOCK_' + idx + '@@';
        });

        safe = escapeHtml(safe);

        // Inline code
        safe = safe.replace(/`([^`\n]+)`/g, '<code class="gpt-inline-code">$1</code>');
        // Bold & italic
        safe = safe.replace(/\*\*([^*\n]+)\*\*/g, '<strong>$1</strong>');
        safe = safe.replace(/(^|[\s(])\*([^*\n]+)\*(?=[\s).,!?:;]|$)/g, '$1<em>$2</em>');
        safe = safe.replace(/(^|[\s(])_([^_\n]+)_(?=[\s).,!?:;]|$)/g, '$1<em>$2</em>');

        const lines = safe.split('\n');
        const out = [];
        let inUl = false;
        let inOl = false;

        function closeLists() {
            if (inUl) { out.push('</ul>'); inUl = false; }
            if (inOl) { out.push('</ol>'); inOl = false; }
        }

        lines.forEach(function (line) {
            const trimmed = line.trim();
            if (/^@@CODEBLOCK_\d+@@$/.test(trimmed)) {
                closeLists();
                out.push(trimmed);
                return;
            }
            if (/^###\s+(.+)$/.test(trimmed)) {
                closeLists();
                out.push('<h4>' + trimmed.replace(/^###\s+/, '') + '</h4>');
                return;
            }
            if (/^##\s+(.+)$/.test(trimmed)) {
                closeLists();
                out.push('<h3>' + trimmed.replace(/^##\s+/, '') + '</h3>');
                return;
            }
            if (/^[-*•]\s+(.+)$/.test(trimmed)) {
                if (inOl) { out.push('</ol>'); inOl = false; }
                if (!inUl) { out.push('<ul>'); inUl = true; }
                out.push('<li>' + trimmed.replace(/^[-*•]\s+/, '') + '</li>');
                return;
            }
            if (/^\d+\.\s+(.+)$/.test(trimmed)) {
                if (inUl) { out.push('</ul>'); inUl = false; }
                if (!inOl) { out.push('<ol>'); inOl = true; }
                out.push('<li>' + trimmed.replace(/^\d+\.\s+/, '') + '</li>');
                return;
            }
            closeLists();
            if (trimmed === '') {
                out.push('<div class="gpt-spacer"></div>');
            } else {
                out.push('<p>' + line + '</p>');
            }
        });
        closeLists();

        let html = out.join('');
        codeBlocks.forEach(function (block, idx) {
            html = html.replace('@@CODEBLOCK_' + idx + '@@', block);
        });
        return html;
    }

    function hydrateExistingMarkdown() {
        box.querySelectorAll('.gpt-msg-content[data-raw-markdown]').forEach(function (el) {
            el.innerHTML = renderMarkdown(el.dataset.rawMarkdown || '');
        });
    }

    function scrollToBottom() {
        requestAnimationFrame(function () {
            box.scrollTop = box.scrollHeight;
        });
    }

    function clearWelcome() {
        const w = document.getElementById('welcomePane');
        if (w) w.remove();
    }

    function renderWelcome() {
        let cards = suggestedPrompts.map(function (p) {
            return '<button type="button" class="gpt-prompt-card" data-prompt="' + escapeHtml(p) + '">' +
                '<i class="fa-regular fa-comment-dots"></i><span>' + escapeHtml(p) + '</span></button>';
        }).join('');

        box.innerHTML = '<div class="gpt-welcome" id="welcomePane">' +
            '<div class="gpt-welcome-icon"><i class="fa-solid fa-robot"></i></div>' +
            '<h3>' + escapeHtml(botName) + '</h3>' +
            '<p>' + escapeHtml(welcomeText) + '</p>' +
            '<div class="gpt-prompts-grid">' + cards + '</div></div>';
    }

    function sourceIcon(type) {
        if (type === 'lesson') return 'fa-book-open';
        if (type === 'note') return 'fa-note-sticky';
        return 'fa-graduation-cap';
    }

    function appendMessage(role, content, options) {
        clearWelcome();
        options = options || {};
        const wrap = document.createElement('div');
        wrap.className = 'gpt-msg gpt-msg--' + role;

        const avatar = document.createElement('div');
        avatar.className = 'gpt-avatar';
        avatar.innerHTML = '<i class="fa-solid ' + (role === 'user' ? 'fa-user' : 'fa-robot') + '"></i>';

        const body = document.createElement('div');
        body.className = 'gpt-msg-body';

        const meta = document.createElement('div');
        meta.className = 'gpt-msg-meta';
        meta.innerHTML = '<strong>' + escapeHtml(role === 'user' ? 'You' : botName) + '</strong>' +
            (options.model ? ' <span class="gpt-model-tag">' + escapeHtml(options.model) + '</span>' : '');

        const contentEl = document.createElement('div');
        contentEl.className = 'gpt-msg-content';
        if (options.loading) {
            contentEl.innerHTML = '<div class="gpt-typing"><span></span><span></span><span></span></div>';
        } else if (role === 'user') {
            contentEl.textContent = content;
        } else {
            contentEl.innerHTML = renderMarkdown(content);
        }

        body.appendChild(meta);
        body.appendChild(contentEl);

        if (role === 'assistant' && !options.loading) {
            attachAssistantFooter(body, content, options.sources || []);
        }

        wrap.appendChild(avatar);
        wrap.appendChild(body);
        box.appendChild(wrap);
        scrollToBottom();
        return { wrap: wrap, body: body, meta: meta, contentEl: contentEl };
    }

    function attachAssistantFooter(bodyEl, rawText, sources) {
        if (Array.isArray(sources) && sources.length > 0) {
            const srcDiv = document.createElement('div');
            srcDiv.className = 'gpt-sources';
            sources.forEach(function (src) {
                const chip = document.createElement('span');
                chip.className = 'gpt-source-chip';
                chip.innerHTML = '<i class="fa-solid ' + sourceIcon(src.type) + '"></i> ' + escapeHtml(src.label || '');
                srcDiv.appendChild(chip);
            });
            bodyEl.appendChild(srcDiv);
        }

        const actions = document.createElement('div');
        actions.className = 'gpt-msg-actions';
        const copyBtn = document.createElement('button');
        copyBtn.type = 'button';
        copyBtn.className = 'gpt-copy-btn';
        copyBtn.dataset.copyText = rawText;
        copyBtn.innerHTML = '<i class="fa-regular fa-copy"></i> Copy';
        actions.appendChild(copyBtn);
        bodyEl.appendChild(actions);
    }

    function upsertThreadItem(id, title) {
        if (!id) return;
        const empty = document.getElementById('threadEmptyState');
        if (empty) empty.remove();

        let item = threadList.querySelector('.gpt-thread-item[data-conversation-id="' + id + '"]');
        if (!item) {
            item = document.createElement('div');
            item.className = 'gpt-thread-item';
            item.dataset.conversationId = String(id);
            item.innerHTML =
                '<button type="button" class="gpt-thread-open" data-conversation-id="' + id + '">' +
                    '<span class="gpt-thread-title"></span>' +
                    '<span class="gpt-thread-meta"><span>Just now</span></span>' +
                '</button>' +
                '<button type="button" class="gpt-thread-delete" data-conversation-id="' + id + '" title="Delete chat" aria-label="Delete chat">' +
                    '<i class="fa-solid fa-trash-can"></i>' +
                '</button>';
            threadList.prepend(item);
        } else {
            threadList.prepend(item);
        }

        const titleEl = item.querySelector('.gpt-thread-title');
        if (titleEl && title) titleEl.textContent = title;

        setActiveThreadHighlight(id);
    }

    function setActiveThreadHighlight(id) {
        threadList.querySelectorAll('.gpt-thread-item').forEach(function (el) {
            el.classList.toggle('is-active', id !== null && Number(el.dataset.conversationId) === Number(id));
        });
    }

    function setBusy(state) {
        isBusy = state;
        if (submitBtn) {
            submitBtn.disabled = state;
            const icon = submitBtn.querySelector('i');
            if (icon) icon.className = state ? 'fa-solid fa-spinner fa-spin' : 'fa-solid fa-paper-plane';
        }
        if (input) input.disabled = state;
    }

    function autoResizeTextarea() {
        if (!input) return;
        input.style.height = 'auto';
        input.style.height = Math.min(input.scrollHeight, 150) + 'px';
        if (charCounter) charCounter.textContent = input.value.length + ' / 2000';
    }

    function sendMessage(text) {
        const trimmed = String(text || '').trim();
        if (!trimmed || isBusy) return;

        appendMessage('user', trimmed);
        input.value = '';
        autoResizeTextarea();

        const pending = appendMessage('assistant', '', { loading: true });
        setBusy(true);

        const payload = { message: trimmed };
        if (activeConversationId) payload.conversation_id = activeConversationId;
        if (courseScopeSelect && courseScopeSelect.value) payload.course_id = Number(courseScopeSelect.value);

        fetch(storeUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'X-CSRF-TOKEN': csrfToken(),
                'Accept': 'application/json',
                'Content-Type': 'application/json',
            },
            body: JSON.stringify(payload),
        })
        .then(function (r) {
            if (r.ok) return r.json();
            return Promise.reject(new Error('HTTP ' + r.status));
        })
        .then(function (data) {
            const reply = (data && data.reply) || 'Sorry, I could not answer that right now.';
            pending.contentEl.innerHTML = renderMarkdown(reply);

            if (data && data.model) {
                const tag = document.createElement('span');
                tag.className = 'gpt-model-tag';
                tag.textContent = data.model;
                pending.meta.appendChild(document.createTextNode(' '));
                pending.meta.appendChild(tag);
            }

            attachAssistantFooter(pending.body, reply, (data && data.sources) || []);

            if (data && data.conversation_id) {
                activeConversationId = Number(data.conversation_id);
                const title = data.conversation_title || 'Study Chat';
                headerTitle.textContent = title;
                upsertThreadItem(activeConversationId, title);
            }

            if (data && data.csrf_token) {
                const meta = document.querySelector('meta[name="csrf-token"]');
                if (meta) meta.setAttribute('content', data.csrf_token);
            }
            scrollToBottom();
        })
        .catch(function (err) {
            console.error('Chat error:', err);
            pending.contentEl.textContent = 'Something went wrong while contacting the assistant. Please try again.';
        })
        .finally(function () {
            setBusy(false);
            if (input) input.focus();
        });
    }

    function loadConversation(id) {
        if (isBusy) return;
        const url = showUrlTemplate.replace('__ID__', String(id));
        fetch(url, {
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' },
        })
        .then(function (r) {
            if (r.ok) return r.json();
            return Promise.reject(new Error('HTTP ' + r.status));
        })
        .then(function (data) {
            activeConversationId = data.conversation.id;
            headerTitle.textContent = data.conversation.title || botName;
            if (courseScopeSelect) {
                courseScopeSelect.value = data.conversation.course_id ? String(data.conversation.course_id) : '';
            }
            box.innerHTML = '';
            if (!data.messages || data.messages.length === 0) {
                renderWelcome();
            } else {
                data.messages.forEach(function (m) {
                    appendMessage(m.role, m.content, { model: m.model, sources: m.sources || [] });
                });
            }
            setActiveThreadHighlight(activeConversationId);
            sidebar.classList.remove('is-open');
        })
        .catch(function (err) {
            console.error('Load conversation error:', err);
        });
    }

    function deleteConversation(id, itemEl) {
        if (isBusy) return;
        const url = deleteUrlTemplate.replace('__ID__', String(id));
        fetch(url, {
            method: 'DELETE',
            credentials: 'same-origin',
            headers: {
                'X-CSRF-TOKEN': csrfToken(),
                'Accept': 'application/json',
            },
        })
        .then(function (r) {
            if (r.ok) return r.json();
            return Promise.reject(new Error('HTTP ' + r.status));
        })
        .then(function (data) {
            if (data && data.csrf_token) {
                const meta = document.querySelector('meta[name="csrf-token"]');
                if (meta) meta.setAttribute('content', data.csrf_token);
            }
            if (itemEl) itemEl.remove();
            if (activeConversationId === Number(id)) {
                activeConversationId = null;
                headerTitle.textContent = botName;
                renderWelcome();
            }
        })
        .catch(function (err) {
            console.error('Delete conversation error:', err);
        });
    }

    // Event Listeners
    form.addEventListener('submit', function (e) {
        e.preventDefault();
        sendMessage(input.value);
    });

    input.addEventListener('input', autoResizeTextarea);
    input.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            sendMessage(input.value);
        }
    });

    newChatBtn.addEventListener('click', function () {
        activeConversationId = null;
        headerTitle.textContent = botName;
        setActiveThreadHighlight(null);
        renderWelcome();
        sidebar.classList.remove('is-open');
        if (input) input.focus();
    });

    if (toggleSidebarBtn) {
        toggleSidebarBtn.addEventListener('click', function () {
            sidebar.classList.toggle('is-open');
        });
    }

    box.addEventListener('click', function (e) {
        const promptBtn = e.target.closest('.gpt-prompt-card');
        if (promptBtn) {
            sendMessage(promptBtn.dataset.prompt || '');
            return;
        }
        const copyBtn = e.target.closest('.gpt-copy-btn');
        if (copyBtn) {
            const text = copyBtn.dataset.copyText || '';
            navigator.clipboard?.writeText(text).then(function () {
                copyBtn.innerHTML = '<i class="fa-solid fa-check"></i> Copied';
                setTimeout(function () {
                    copyBtn.innerHTML = '<i class="fa-regular fa-copy"></i> Copy';
                }, 1600);
            });
        }
    });

    threadList.addEventListener('click', function (e) {
        const delBtn = e.target.closest('.gpt-thread-delete');
        if (delBtn) {
            e.stopPropagation();
            const id = Number(delBtn.dataset.conversationId);
            deleteConversation(id, delBtn.closest('.gpt-thread-item'));
            return;
        }
        const openBtn = e.target.closest('.gpt-thread-open');
        if (openBtn) {
            loadConversation(Number(openBtn.dataset.conversationId));
        }
    });

    hydrateExistingMarkdown();
    scrollToBottom();
})();
</script>

<style>
.ai-mode-pill {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 5px 11px;
    border-radius: 999px;
    font-size: 0.74rem;
    font-weight: 700;
}
.ai-mode-pill--llm {
    background: rgba(16, 185, 129, 0.14);
    color: #10b981;
    border: 1px solid rgba(16, 185, 129, 0.3);
}
.ai-mode-pill--local {
    background: rgba(96, 165, 250, 0.14);
    color: #60a5fa;
    border: 1px solid rgba(96, 165, 250, 0.3);
}

.gpt-shell {
    display: grid;
    grid-template-columns: 270px 1fr;
    min-height: 640px;
    max-height: calc(100vh - 175px);
    border-radius: 14px;
    overflow: hidden;
    border: 1px solid var(--dash-line, rgba(153,174,214,.18));
    background: var(--dash-surface, #151c2c);
}
body.light-mode .gpt-shell {
    background: #ffffff;
    border-color: rgba(31,52,88,.14);
}

.gpt-sidebar {
    display: flex;
    flex-direction: column;
    border-right: 1px solid var(--dash-line, rgba(153,174,214,.18));
    background: var(--dash-surface-raised, #101726);
    min-height: 0;
}
body.light-mode .gpt-sidebar {
    background: #f8fafc;
    border-right-color: rgba(31,52,88,.12);
}

.gpt-sidebar-top {
    padding: 14px;
    display: flex;
    flex-direction: column;
    gap: 10px;
    border-bottom: 1px solid var(--dash-line, rgba(153,174,214,.14));
}

.gpt-new-btn {
    width: 100%;
    padding: 10px 14px;
    border-radius: 10px;
    border: 1px solid rgba(59,130,246,.45);
    background: #2563eb;
    color: #ffffff;
    font-weight: 600;
    font-size: 0.86rem;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
}
.gpt-new-btn:hover { background: #1d4ed8; }

.gpt-scope-label {
    display: block;
    font-size: 0.72rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: var(--dash-muted, #94a3b8);
    margin-bottom: 4px;
}
.gpt-scope-select {
    width: 100%;
    padding: 7px 10px;
    border-radius: 8px;
    font-size: 0.82rem;
    border: 1px solid var(--dash-line, rgba(153,174,214,.2));
    background: var(--dash-bg, #0d1322);
    color: var(--dash-text, #eef4ff);
}
body.light-mode .gpt-scope-select {
    background: #ffffff;
    color: #0f172a;
    border-color: #cbd5e1;
}

.gpt-thread-heading {
    padding: 10px 14px 4px;
    font-size: 0.7rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: var(--dash-muted, #94a3b8);
}

.gpt-thread-list {
    flex: 1;
    overflow-y: auto;
    padding: 6px 8px 12px;
    display: flex;
    flex-direction: column;
    gap: 4px;
}

.gpt-thread-item {
    display: flex;
    align-items: center;
    gap: 4px;
    border-radius: 9px;
    padding: 2px 4px;
    transition: background .15s;
}
.gpt-thread-item:hover { background: rgba(148,163,184,.12); }
.gpt-thread-item.is-active { background: rgba(37,99,235,.18); }

.gpt-thread-open {
    flex: 1;
    min-width: 0;
    background: none;
    border: none;
    text-align: left;
    padding: 7px 6px;
    cursor: pointer;
    color: var(--dash-text, #eef4ff);
    display: flex;
    flex-direction: column;
    gap: 2px;
}
body.light-mode .gpt-thread-open { color: #0f172a; }

.gpt-thread-title {
    font-size: 0.83rem;
    font-weight: 600;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.gpt-thread-meta {
    display: flex;
    align-items: center;
    gap: 6px;
    font-size: 0.7rem;
    color: var(--dash-muted, #94a3b8);
}
.gpt-thread-course {
    background: rgba(59,130,246,.16);
    color: #60a5fa;
    padding: 1px 6px;
    border-radius: 999px;
    font-weight: 700;
}
.gpt-thread-delete {
    background: none;
    border: none;
    color: var(--dash-muted, #94a3b8);
    padding: 6px 8px;
    border-radius: 6px;
    cursor: pointer;
    opacity: 0.55;
}
.gpt-thread-delete:hover { opacity: 1; color: #ef4444; background: rgba(239,68,68,.12); }
.gpt-thread-empty {
    padding: 18px 10px;
    text-align: center;
    font-size: 0.8rem;
    color: var(--dash-muted, #94a3b8);
}

.gpt-main {
    display: flex;
    flex-direction: column;
    min-width: 0;
    min-height: 0;
}
.gpt-main-head {
    padding: 12px 18px;
    border-bottom: 1px solid var(--dash-line, rgba(153,174,214,.14));
    display: flex;
    align-items: center;
    justify-content: space-between;
}
.gpt-main-head-left {
    display: flex;
    align-items: center;
    gap: 10px;
    min-width: 0;
}
.gpt-main-head h3 {
    margin: 0;
    font-size: 0.96rem;
    font-weight: 700;
}
.gpt-main-sub {
    margin: 2px 0 0;
    font-size: 0.75rem;
    color: var(--dash-muted, #94a3b8);
}
.gpt-mobile-menu-btn {
    display: none;
    background: none;
    border: 1px solid var(--dash-line, rgba(153,174,214,.24));
    color: inherit;
    border-radius: 8px;
    padding: 6px 10px;
    cursor: pointer;
}

.gpt-messages {
    flex: 1;
    overflow-y: auto;
    padding: 20px 22px;
    display: flex;
    flex-direction: column;
    gap: 16px;
    scroll-behavior: smooth;
}

.gpt-welcome {
    margin: auto;
    max-width: 680px;
    text-align: center;
    padding: 18px 8px;
}
.gpt-welcome-icon {
    width: 54px;
    height: 54px;
    margin: 0 auto 12px;
    border-radius: 16px;
    background: linear-gradient(135deg, #2563eb, #0ea5e9);
    color: #fff;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.4rem;
}
.gpt-welcome h3 { margin: 0 0 8px; font-size: 1.15rem; }
.gpt-welcome p { margin: 0 0 18px; font-size: 0.88rem; color: var(--dash-muted, #94a3b8); line-height: 1.5; }

.gpt-prompts-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 10px;
    text-align: left;
}
.gpt-prompt-card {
    display: flex;
    align-items: flex-start;
    gap: 9px;
    padding: 12px 14px;
    border-radius: 11px;
    border: 1px solid var(--dash-line, rgba(153,174,214,.2));
    background: var(--dash-surface-raised, #1b2437);
    color: var(--dash-text, #eef4ff);
    font-size: 0.82rem;
    line-height: 1.4;
    cursor: pointer;
    text-align: left;
    transition: border-color .15s, transform .15s;
}
body.light-mode .gpt-prompt-card {
    background: #f8fafc;
    color: #1e293b;
    border-color: #cbd5e1;
}
.gpt-prompt-card:hover {
    border-color: #3b82f6;
    transform: translateY(-1px);
}
.gpt-prompt-card i { color: #3b82f6; margin-top: 2px; }

.gpt-msg {
    display: flex;
    gap: 12px;
    max-width: 860px;
    width: 100%;
    margin: 0 auto;
}
.gpt-msg--user { flex-direction: row-reverse; }

.gpt-avatar {
    width: 34px;
    height: 34px;
    border-radius: 10px;
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 0.88rem;
}
.gpt-msg--user .gpt-avatar { background: #2563eb; color: #fff; }
.gpt-msg--assistant .gpt-avatar { background: rgba(16,185,129,.16); color: #10b981; border: 1px solid rgba(16,185,129,.3); }

.gpt-msg-body {
    max-width: 82%;
    border-radius: 14px;
    padding: 12px 16px;
    font-size: 0.9rem;
    line-height: 1.55;
    word-break: break-word;
}
.gpt-msg--user .gpt-msg-body {
    background: #2563eb;
    color: #ffffff;
}
.gpt-msg--assistant .gpt-msg-body {
    background: var(--dash-surface-raised, #1b2437);
    color: var(--dash-text, #eef4ff);
    border: 1px solid var(--dash-line, rgba(153,174,214,.16));
}
body.light-mode .gpt-msg--assistant .gpt-msg-body {
    background: #f8fafc;
    color: #0f172a;
    border-color: #e2e8f0;
}

.gpt-msg-meta {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 0.74rem;
    margin-bottom: 5px;
    opacity: 0.85;
}
.gpt-model-tag {
    font-size: 0.67rem;
    padding: 1px 7px;
    border-radius: 999px;
    background: rgba(148,163,184,.18);
    font-weight: 600;
}

.gpt-msg-content p { margin: 0 0 6px; }
.gpt-msg-content p:last-child { margin-bottom: 0; }
.gpt-msg-content h3, .gpt-msg-content h4 { margin: 8px 0 5px; font-size: 0.96rem; }
.gpt-msg-content ul, .gpt-msg-content ol { margin: 4px 0 8px 18px; padding: 0; }
.gpt-msg-content li { margin-bottom: 3px; }
.gpt-spacer { height: 6px; }
.gpt-inline-code {
    padding: 1px 5px;
    border-radius: 5px;
    background: rgba(15,23,42,.35);
    font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
    font-size: 0.84em;
}
body.light-mode .gpt-inline-code { background: #e2e8f0; color: #0f172a; }
.gpt-code-block {
    margin: 8px 0;
    padding: 10px 12px;
    border-radius: 9px;
    background: #0b1120;
    color: #e2e8f0;
    overflow-x: auto;
    font-size: 0.82rem;
    line-height: 1.45;
}
.gpt-code-lang {
    font-size: 0.68rem;
    text-transform: uppercase;
    color: #94a3b8;
    margin-bottom: 6px;
}

.gpt-sources {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    margin-top: 10px;
    padding-top: 8px;
    border-top: 1px solid var(--dash-line, rgba(153,174,214,.14));
}
.gpt-source-chip {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 3px 9px;
    border-radius: 999px;
    font-size: 0.7rem;
    font-weight: 600;
    background: rgba(59,130,246,.12);
    color: #60a5fa;
}
body.light-mode .gpt-source-chip { background: #eff6ff; color: #1d4ed8; }

.gpt-msg-actions { margin-top: 8px; display: flex; gap: 8px; }
.gpt-copy-btn {
    background: none;
    border: 1px solid var(--dash-line, rgba(153,174,214,.22));
    color: var(--dash-muted, #94a3b8);
    border-radius: 6px;
    padding: 3px 9px;
    font-size: 0.72rem;
    cursor: pointer;
}
.gpt-copy-btn:hover { color: #3b82f6; border-color: #3b82f6; }

.gpt-typing { display: inline-flex; gap: 5px; padding: 4px 2px; }
.gpt-typing span {
    width: 7px; height: 7px; border-radius: 50%;
    background: currentColor; opacity: 0.4;
    animation: gptPulse 1.2s infinite ease-in-out;
}
.gpt-typing span:nth-child(2) { animation-delay: 0.2s; }
.gpt-typing span:nth-child(3) { animation-delay: 0.4s; }
@keyframes gptPulse {
    0%, 80%, 100% { opacity: 0.3; transform: scale(0.85); }
    40% { opacity: 1; transform: scale(1.1); }
}

.gpt-composer {
    padding: 12px 18px 14px;
    border-top: 1px solid var(--dash-line, rgba(153,174,214,.16));
    background: var(--dash-surface, #151c2c);
}
body.light-mode .gpt-composer { background: #ffffff; border-top-color: #e2e8f0; }

.gpt-composer-inner {
    display: flex;
    align-items: flex-end;
    gap: 10px;
    max-width: 860px;
    margin: 0 auto;
    padding: 8px 10px 8px 14px;
    border-radius: 14px;
    border: 1px solid var(--dash-line, rgba(153,174,214,.24));
    background: var(--dash-bg, #0f1625);
}
body.light-mode .gpt-composer-inner { background: #f8fafc; border-color: #cbd5e1; }

.gpt-textarea {
    flex: 1;
    border: none;
    background: transparent;
    color: var(--dash-text, #eef4ff);
    font-size: 0.9rem;
    line-height: 1.45;
    resize: none;
    outline: none;
    max-height: 150px;
    font-family: inherit;
}
body.light-mode .gpt-textarea { color: #0f172a; }

.gpt-send-btn {
    width: 38px;
    height: 38px;
    border-radius: 10px;
    border: none;
    background: #2563eb;
    color: #fff;
    cursor: pointer;
    flex-shrink: 0;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}
.gpt-send-btn:hover:not(:disabled) { background: #1d4ed8; }
.gpt-send-btn:disabled { opacity: 0.55; cursor: not-allowed; }

.gpt-composer-foot {
    max-width: 860px;
    margin: 6px auto 0;
    display: flex;
    justify-content: space-between;
    font-size: 0.72rem;
    color: var(--dash-muted, #94a3b8);
}

@media (max-width: 900px) {
    .gpt-shell { grid-template-columns: 1fr; position: relative; max-height: none; min-height: 580px; }
    .gpt-sidebar {
        position: absolute; inset: 0 auto 0 0; width: 270px; z-index: 20;
        transform: translateX(-100%); transition: transform .2s ease;
        box-shadow: 4px 0 24px rgba(0,0,0,.35);
    }
    .gpt-sidebar.is-open { transform: translateX(0); }
    .gpt-mobile-menu-btn { display: inline-flex; }
    .gpt-prompts-grid { grid-template-columns: 1fr; }
    .gpt-msg-body { max-width: 92%; }
}
</style>
@endsection
