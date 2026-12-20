@extends('layouts.student')
@section('title', $setting->bot_name ?: 'Study Assistant')
@php $activeNav = 'assistant'; @endphp

@section('page-title-bar')
<div class="page-title-bar">
    <h2 class="page-title">
        <i class="fa-solid fa-robot"></i>
        {{ $setting->bot_name ?: 'Study Assistant' }}
    </h2>
    <div class="page-actions" style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
        @if($llmConfig['configured'])
            <span class="ai-mode-pill ai-mode-pill--llm" title="Connected to external LLM provider">
                <i class="fa-solid fa-sparkles"></i>
                {{ $llmConfig['provider_label'] }} · {{ $llmConfig['model'] }}
            </span>
        @else
            <span class="ai-mode-pill ai-mode-pill--local" title="Answering from live LMS data, lessons, and school guides">
                <i class="fa-solid fa-database"></i>
                Local LMS Mode
            </span>
        @endif
        <button type="button" id="exportChatBtn" class="btn btn-secondary btn-sm" title="Download this conversation as Markdown reviewer notes">
            <i class="fa-solid fa-file-arrow-down"></i> Export Notes
        </button>
    </div>
</div>
@endsection

@section('content')
<div class="gpt-shell" id="gptShell"
     data-store-url="{{ route('student.assistant.store') }}"
     data-show-url-template="{{ route('student.assistant.conversations.show', ['conversation' => '__ID__']) }}"
     data-rename-url-template="{{ route('student.assistant.conversations.rename', ['conversation' => '__ID__']) }}"
     data-delete-url-template="{{ route('student.assistant.conversations.destroy', ['conversation' => '__ID__']) }}"
     data-active-conversation="{{ $activeConversation?->id ?? '' }}">

    {{-- Left Sidebar: New Chat, Thread Search, Course Focus, History --}}
    <aside class="gpt-sidebar" id="gptSidebar">
        <div class="gpt-sidebar-top">
            <button type="button" id="newChatBtn" class="btn btn-primary" style="width:100%;">
                <i class="fa-solid fa-plus"></i> New Chat
            </button>

            <div class="gpt-search-wrap">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input type="search" id="threadSearchInput" class="gpt-search-input" placeholder="Search chats..." aria-label="Search past chats">
            </div>

            <div class="gpt-course-scope">
                <label for="courseScopeSelect" class="gpt-scope-label">
                    <i class="fa-solid fa-book-open"></i> Course focus
                </label>
                <select id="courseScopeSelect" class="gpt-scope-select">
                    <option value="">All enrolled courses</option>
                    @foreach($courses as $course)
                        <option value="{{ $course->id }}" @selected($activeConversation?->course_id === $course->id)>
                            {{ $course->code }} — {{ \Illuminate\Support\Str::limit($course->title, 26) }}
                        </option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="gpt-thread-heading">Recent Chats</div>
        <div class="gpt-thread-list" id="threadList">
            @forelse($conversations as $conv)
                <div class="gpt-thread-item {{ $activeConversation?->id === $conv->id ? 'is-active' : '' }}"
                     data-conversation-id="{{ $conv->id }}"
                     data-title-search="{{ strtolower($conv->title) }}">
                    <button type="button" class="gpt-thread-open" data-conversation-id="{{ $conv->id }}">
                        <span class="gpt-thread-title">{{ $conv->title }}</span>
                        <span class="gpt-thread-meta">
                            @if($conv->course)
                                <span class="gpt-thread-course">{{ $conv->course->code }}</span>
                            @endif
                            <span>{{ $conv->last_message_at?->diffForHumans(short: true) ?? $conv->created_at?->diffForHumans(short: true) }}</span>
                        </span>
                    </button>
                    <div class="gpt-thread-btns">
                        <button type="button" class="gpt-thread-rename" data-conversation-id="{{ $conv->id }}" title="Rename chat" aria-label="Rename chat">
                            <i class="fa-solid fa-pen"></i>
                        </button>
                        <button type="button" class="gpt-thread-delete" data-conversation-id="{{ $conv->id }}" title="Delete chat" aria-label="Delete chat">
                            <i class="fa-solid fa-trash-can"></i>
                        </button>
                    </div>
                </div>
            @empty
                <div class="gpt-thread-empty" id="threadEmptyState">
                    No saved chats yet. Pick a study mode or ask anything!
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
                <div style="min-width:0;">
                    <h3 id="chatHeaderTitle">{{ $activeConversation?->title ?? ($setting->bot_name ?: 'LMS Study Assistant') }}</h3>
                    <p class="gpt-main-sub">
                        Grounded in your enrolled courses, published lessons, deadlines &amp; school guides
                    </p>
                </div>
            </div>
        </header>

        {{-- Study Mode Selector Bar --}}
        <div class="gpt-mode-bar" role="radiogroup" aria-label="Study mode">
            @foreach($studyModes as $modeKey => $modeMeta)
                <button type="button"
                        class="gpt-mode-pill {{ $modeKey === 'tutor' ? 'is-active' : '' }}"
                        data-study-mode="{{ $modeKey }}"
                        aria-pressed="{{ $modeKey === 'tutor' ? 'true' : 'false' }}">
                    <i class="fa-solid {{ $modeMeta['icon'] }}"></i>
                    <span>{{ $modeMeta['label'] }}</span>
                </button>
            @endforeach
        </div>

        <div class="gpt-messages-wrap">
            <div id="chatBox" class="gpt-messages">
                @if($activeConversation && $activeConversation->messages->isNotEmpty())
                    @foreach($activeConversation->messages as $msg)
                        @php $msgSources = $msg->metadata['sources'] ?? []; @endphp
                        <div class="gpt-msg gpt-msg--{{ $msg->role }}" data-role="{{ $msg->role }}" data-raw="{{ $msg->content }}">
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
                                @if($msg->role === 'assistant' && !empty($msgSources))
                                    <div class="gpt-sources">
                                        @foreach($msgSources as $src)
                                            <span class="gpt-source-chip">
                                                <i class="fa-solid {{ ($src['type'] ?? '') === 'lesson' ? 'fa-book-open' : 'fa-graduation-cap' }}"></i>
                                                {{ $src['label'] ?? '' }}
                                            </span>
                                        @endforeach
                                    </div>
                                @endif
                                @if($msg->role === 'assistant')
                                    <div class="gpt-msg-actions">
                                        <button type="button" class="gpt-action-chip gpt-copy-btn" data-copy-text="{{ $msg->content }}">
                                            <i class="fa-regular fa-copy"></i> Copy
                                        </button>
                                        <button type="button" class="gpt-action-chip gpt-regen-btn">
                                            <i class="fa-solid fa-rotate-right"></i> Regenerate
                                        </button>
                                    </div>
                                @endif
                            </div>
                        </div>
                    @endforeach
                @else
                    <div class="gpt-welcome" id="welcomePane">
                        <div class="gpt-welcome-icon"><i class="fa-solid fa-sparkles"></i></div>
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

            <button type="button" id="scrollBottomBtn" class="gpt-scroll-btn" hidden aria-label="Scroll to latest message" title="Scroll to bottom">
                <i class="fa-solid fa-arrow-down"></i>
            </button>
        </div>

        <form id="chatForm" class="gpt-composer" data-no-loading>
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
                <button type="button" id="stopGenerateBtn" class="gpt-stop-btn" hidden title="Stop generating">
                    <i class="fa-solid fa-stop"></i>
                </button>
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
    const stopBtn = document.getElementById('stopGenerateBtn');
    const newChatBtn = document.getElementById('newChatBtn');
    const exportChatBtn = document.getElementById('exportChatBtn');
    const scrollBottomBtn = document.getElementById('scrollBottomBtn');
    const threadSearchInput = document.getElementById('threadSearchInput');
    const courseScopeSelect = document.getElementById('courseScopeSelect');
    const threadList = document.getElementById('threadList');
    const headerTitle = document.getElementById('chatHeaderTitle');
    const charCounter = document.getElementById('charCounter');

    const storeUrl = shell.dataset.storeUrl;
    const showUrlTemplate = shell.dataset.showUrlTemplate;
    const renameUrlTemplate = shell.dataset.renameUrlTemplate;
    const deleteUrlTemplate = shell.dataset.deleteUrlTemplate;
    const botName = @json($setting->bot_name ?: 'Study Assistant');
    const welcomeText = @json($setting->welcome_message ?: \App\Models\AiChatbotSetting::defaultWelcomeMessage());
    const suggestedPrompts = @json($suggestedPrompts);

    const followUpSuggestions = [
        { label: 'Simplify this', prompt: 'Explain that even more simply with a short everyday analogy.' },
        { label: 'Give an example', prompt: 'Give me a concrete step-by-step example of that.' },
        { label: 'Quiz me on this', prompt: 'Quiz me with 3 quick practice questions based on what we just discussed.' },
        { label: 'Explain in Taglish', prompt: 'Explain that clearly in Taglish.' },
    ];

    let activeConversationId = shell.dataset.activeConversation ? Number(shell.dataset.activeConversation) : null;
    let activeStudyMode = 'tutor';
    let lastUserMessage = '';
    let isBusy = false;
    let currentAbortController = null;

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

    function renderMarkdown(raw) {
        const text = String(raw || '');
        const codeBlocks = [];

        let safe = text.replace(/```([a-zA-Z0-9_+-]*)\n?([\s\S]*?)```/g, function (_, lang, code) {
            const idx = codeBlocks.length;
            const trimmedCode = code.replace(/\n$/, '');
            const langLabel = lang ? escapeHtml(lang) : 'code';
            codeBlocks.push(
                '<div class="gpt-code-wrap">' +
                    '<div class="gpt-code-head">' +
                        '<span class="gpt-code-lang">' + langLabel + '</span>' +
                        '<button type="button" class="gpt-code-copy-btn" data-copy-code="' + escapeHtml(trimmedCode) + '"><i class="fa-regular fa-copy"></i> Copy code</button>' +
                    '</div>' +
                    '<pre class="gpt-code-block"><code>' + escapeHtml(trimmedCode) + '</code></pre>' +
                '</div>'
            );
            return '@@CODEBLOCK_' + idx + '@@';
        });

        safe = escapeHtml(safe);
        safe = safe.replace(/`([^`\n]+)`/g, '<code class="gpt-inline-code">$1</code>');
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
        const userMsgs = box.querySelectorAll('.gpt-msg--user[data-raw]');
        if (userMsgs.length > 0) {
            lastUserMessage = userMsgs[userMsgs.length - 1].dataset.raw || '';
        }
    }

    function scrollToBottom(smooth) {
        requestAnimationFrame(function () {
            box.scrollTo({ top: box.scrollHeight, behavior: smooth ? 'smooth' : 'auto' });
        });
    }

    function clearWelcome() {
        const w = document.getElementById('welcomePane');
        if (w) w.remove();
    }

    function removeExistingFollowUps() {
        box.querySelectorAll('.gpt-followups').forEach(function (el) { el.remove(); });
    }

    function renderWelcome() {
        const cards = suggestedPrompts.map(function (p) {
            return '<button type="button" class="gpt-prompt-card" data-prompt="' + escapeHtml(p) + '">' +
                '<i class="fa-regular fa-comment-dots"></i><span>' + escapeHtml(p) + '</span></button>';
        }).join('');

        box.innerHTML = '<div class="gpt-welcome" id="welcomePane">' +
            '<div class="gpt-welcome-icon"><i class="fa-solid fa-sparkles"></i></div>' +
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
        wrap.dataset.role = role;
        wrap.dataset.raw = content || '';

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
            attachAssistantFooter(body, content, options.sources || [], Boolean(options.showFollowUps));
        }

        wrap.appendChild(avatar);
        wrap.appendChild(body);
        box.appendChild(wrap);
        scrollToBottom(true);
        return { wrap: wrap, body: body, meta: meta, contentEl: contentEl };
    }

    function attachAssistantFooter(bodyEl, rawText, sources, includeFollowUps) {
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
        copyBtn.className = 'gpt-action-chip gpt-copy-btn';
        copyBtn.dataset.copyText = rawText;
        copyBtn.innerHTML = '<i class="fa-regular fa-copy"></i> Copy';
        actions.appendChild(copyBtn);

        const regenBtn = document.createElement('button');
        regenBtn.type = 'button';
        regenBtn.className = 'gpt-action-chip gpt-regen-btn';
        regenBtn.innerHTML = '<i class="fa-solid fa-rotate-right"></i> Regenerate';
        actions.appendChild(regenBtn);

        bodyEl.appendChild(actions);

        if (includeFollowUps) {
            removeExistingFollowUps();
            const followDiv = document.createElement('div');
            followDiv.className = 'gpt-followups';
            followUpSuggestions.forEach(function (f) {
                const b = document.createElement('button');
                b.type = 'button';
                b.className = 'gpt-followup-chip';
                b.dataset.prompt = f.prompt;
                b.textContent = f.label;
                followDiv.appendChild(b);
            });
            bodyEl.appendChild(followDiv);
        }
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
                '<div class="gpt-thread-btns">' +
                    '<button type="button" class="gpt-thread-rename" data-conversation-id="' + id + '" title="Rename chat" aria-label="Rename chat"><i class="fa-solid fa-pen"></i></button>' +
                    '<button type="button" class="gpt-thread-delete" data-conversation-id="' + id + '" title="Delete chat" aria-label="Delete chat"><i class="fa-solid fa-trash-can"></i></button>' +
                '</div>';
            threadList.prepend(item);
        } else {
            threadList.prepend(item);
        }

        const titleEl = item.querySelector('.gpt-thread-title');
        if (titleEl && title) {
            titleEl.textContent = title;
            item.dataset.titleSearch = title.toLowerCase();
        }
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
            submitBtn.hidden = state;
            submitBtn.disabled = state;
        }
        if (stopBtn) stopBtn.hidden = !state;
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

        lastUserMessage = trimmed;
        removeExistingFollowUps();
        appendMessage('user', trimmed);
        input.value = '';
        autoResizeTextarea();

        const pending = appendMessage('assistant', '', { loading: true });
        setBusy(true);

        currentAbortController = new AbortController();

        const payload = {
            message: trimmed,
            study_mode: activeStudyMode,
        };
        if (activeConversationId) payload.conversation_id = activeConversationId;
        if (courseScopeSelect && courseScopeSelect.value) payload.course_id = Number(courseScopeSelect.value);

        fetch(storeUrl, {
            method: 'POST',
            credentials: 'same-origin',
            signal: currentAbortController.signal,
            headers: {
                'X-CSRF-TOKEN': csrfToken(),
                'Accept': 'application/json',
                'Content-Type': 'application/json',
            },
            body: JSON.stringify(payload),
        })
        .then(function (r) {
            if (r.ok) return r.json();
            return r.json().catch(function () { return null; }).then(function (body) {
                const err = new Error((body && body.message) ? body.message : ('HTTP ' + r.status));
                err.status = r.status;
                throw err;
            });
        })
        .then(function (data) {
            const reply = (data && data.reply) || 'Sorry, I could not answer that right now.';
            pending.wrap.dataset.raw = reply;
            pending.contentEl.innerHTML = renderMarkdown(reply);

            if (data && data.model) {
                const tag = document.createElement('span');
                tag.className = 'gpt-model-tag';
                tag.textContent = data.model;
                pending.meta.appendChild(document.createTextNode(' '));
                pending.meta.appendChild(tag);
            }

            attachAssistantFooter(pending.body, reply, (data && data.sources) || [], true);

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
            scrollToBottom(true);
        })
        .catch(function (err) {
            if (err && err.name === 'AbortError') {
                pending.contentEl.innerHTML = '<em>Generation stopped.</em>';
            } else if (err && err.status === 419) {
                pending.contentEl.textContent = 'Your session expired. Please refresh the page and try again.';
            } else if (err && err.status === 429) {
                pending.contentEl.textContent = 'You are sending messages too quickly. Please wait a few seconds and try again.';
            } else if (err && err.status === 422 && err.message) {
                pending.contentEl.textContent = err.message;
            } else {
                console.error('Chat error:', err);
                pending.contentEl.textContent = 'Something went wrong while contacting the assistant. Please try again.';
            }
        })
        .finally(function () {
            currentAbortController = null;
            setBusy(false);
            if (input) input.focus();
        });
    }

    function loadConversation(id) {
        if (isBusy) return;
        const url = showUrlTemplate.replace('__ID__', String(id));
        fetch(url, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
        .then(function (r) { return r.ok ? r.json() : Promise.reject(new Error('HTTP ' + r.status)); })
        .then(function (data) {
            activeConversationId = data.conversation.id;
            headerTitle.textContent = data.conversation.title || botName;
            if (courseScopeSelect) {
                courseScopeSelect.value = data.conversation.course_id ? String(data.conversation.course_id) : '';
            }
            box.innerHTML = '';
            lastUserMessage = '';
            if (!data.messages || data.messages.length === 0) {
                renderWelcome();
            } else {
                data.messages.forEach(function (m, idx) {
                    if (m.role === 'user') lastUserMessage = m.content;
                    const isLastAssistant = m.role === 'assistant' && idx === data.messages.length - 1;
                    appendMessage(m.role, m.content, {
                        model: m.model,
                        sources: m.sources || [],
                        showFollowUps: isLastAssistant,
                    });
                });
            }
            setActiveThreadHighlight(activeConversationId);
            sidebar.classList.remove('is-open');
        })
        .catch(function (err) { console.error('Load conversation error:', err); });
    }

    function renameConversation(id, itemEl) {
        const titleEl = itemEl ? itemEl.querySelector('.gpt-thread-title') : null;
        const current = titleEl ? titleEl.textContent.trim() : '';
        const next = window.prompt('Rename study chat:', current);
        if (!next || !next.trim() || next.trim() === current) return;

        const url = renameUrlTemplate.replace('__ID__', String(id));
        fetch(url, {
            method: 'PATCH',
            credentials: 'same-origin',
            headers: {
                'X-CSRF-TOKEN': csrfToken(),
                'Accept': 'application/json',
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({ title: next.trim() }),
        })
        .then(function (r) { return r.ok ? r.json() : Promise.reject(new Error('HTTP ' + r.status)); })
        .then(function (data) {
            if (titleEl) titleEl.textContent = data.title;
            if (itemEl) itemEl.dataset.titleSearch = data.title.toLowerCase();
            if (activeConversationId === Number(id)) headerTitle.textContent = data.title;
            if (data && data.csrf_token) {
                const meta = document.querySelector('meta[name="csrf-token"]');
                if (meta) meta.setAttribute('content', data.csrf_token);
            }
            window.LMS?.toast?.('Chat renamed.', 'success');
        })
        .catch(function (err) { console.error('Rename error:', err); });
    }

    function deleteConversation(id, itemEl) {
        if (isBusy) return;
        const url = deleteUrlTemplate.replace('__ID__', String(id));
        fetch(url, {
            method: 'DELETE',
            credentials: 'same-origin',
            headers: { 'X-CSRF-TOKEN': csrfToken(), 'Accept': 'application/json' },
        })
        .then(function (r) { return r.ok ? r.json() : Promise.reject(new Error('HTTP ' + r.status)); })
        .then(function (data) {
            if (data && data.csrf_token) {
                const meta = document.querySelector('meta[name="csrf-token"]');
                if (meta) meta.setAttribute('content', data.csrf_token);
            }
            if (itemEl) itemEl.remove();
            if (activeConversationId === Number(id)) {
                activeConversationId = null;
                lastUserMessage = '';
                headerTitle.textContent = botName;
                renderWelcome();
            }
        })
        .catch(function (err) { console.error('Delete conversation error:', err); });
    }

    function exportCurrentChatMarkdown() {
        const msgs = box.querySelectorAll('.gpt-msg[data-raw]');
        if (!msgs.length) {
            window.LMS?.toast?.('Start a conversation first before exporting notes.', 'info');
            return;
        }
        const title = (headerTitle.textContent || 'Study Notes').trim();
        const lines = ['# ' + title, '', '_Exported from ' + botName + ' — ' + new Date().toLocaleString() + '_', ''];
        msgs.forEach(function (m) {
            const speaker = m.dataset.role === 'user' ? 'Student' : botName;
            lines.push('## ' + speaker, '', (m.dataset.raw || '').trim(), '');
        });
        const blob = new Blob([lines.join('\n')], { type: 'text/markdown;charset=utf-8' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = title.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '') + '-notes.md';
        document.body.appendChild(a);
        a.click();
        a.remove();
        URL.revokeObjectURL(url);
        window.LMS?.toast?.('Study notes exported (.md).', 'success');
    }

    // Event bindings
    form.addEventListener('submit', function (e) {
        e.preventDefault();
        sendMessage(input.value);
    });

    if (stopBtn) {
        stopBtn.addEventListener('click', function () {
            if (currentAbortController) currentAbortController.abort();
        });
    }

    input.addEventListener('input', autoResizeTextarea);
    input.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            sendMessage(input.value);
        }
    });

    document.querySelectorAll('.gpt-mode-pill[data-study-mode]').forEach(function (pill) {
        pill.addEventListener('click', function () {
            activeStudyMode = pill.dataset.studyMode || 'tutor';
            document.querySelectorAll('.gpt-mode-pill').forEach(function (p) {
                const active = p === pill;
                p.classList.toggle('is-active', active);
                p.setAttribute('aria-pressed', active ? 'true' : 'false');
            });
            if (input) input.focus();
        });
    });

    if (threadSearchInput) {
        threadSearchInput.addEventListener('input', function () {
            const q = threadSearchInput.value.trim().toLowerCase();
            threadList.querySelectorAll('.gpt-thread-item').forEach(function (item) {
                item.style.display = (!q || (item.dataset.titleSearch || '').includes(q)) ? '' : 'none';
            });
        });
    }

    newChatBtn.addEventListener('click', function () {
        activeConversationId = null;
        lastUserMessage = '';
        headerTitle.textContent = botName;
        setActiveThreadHighlight(null);
        renderWelcome();
        sidebar.classList.remove('is-open');
        if (input) input.focus();
    });

    if (exportChatBtn) exportChatBtn.addEventListener('click', exportCurrentChatMarkdown);

    if (toggleSidebarBtn) {
        toggleSidebarBtn.addEventListener('click', function () { sidebar.classList.toggle('is-open'); });
    }

    box.addEventListener('scroll', function () {
        const distFromBottom = box.scrollHeight - box.scrollTop - box.clientHeight;
        if (scrollBottomBtn) scrollBottomBtn.hidden = distFromBottom < 140;
    });
    if (scrollBottomBtn) {
        scrollBottomBtn.addEventListener('click', function () { scrollToBottom(true); });
    }

    box.addEventListener('click', function (e) {
        const promptBtn = e.target.closest('.gpt-prompt-card, .gpt-followup-chip');
        if (promptBtn) {
            sendMessage(promptBtn.dataset.prompt || '');
            return;
        }
        const regenBtn = e.target.closest('.gpt-regen-btn');
        if (regenBtn && lastUserMessage && !isBusy) {
            sendMessage(lastUserMessage);
            return;
        }
        const copyCodeBtn = e.target.closest('.gpt-code-copy-btn');
        if (copyCodeBtn) {
            navigator.clipboard?.writeText(copyCodeBtn.dataset.copyCode || '').then(function () {
                copyCodeBtn.innerHTML = '<i class="fa-solid fa-check"></i> Copied';
                setTimeout(function () { copyCodeBtn.innerHTML = '<i class="fa-regular fa-copy"></i> Copy code'; }, 1500);
            });
            return;
        }
        const copyBtn = e.target.closest('.gpt-copy-btn');
        if (copyBtn) {
            navigator.clipboard?.writeText(copyBtn.dataset.copyText || '').then(function () {
                copyBtn.innerHTML = '<i class="fa-solid fa-check"></i> Copied';
                setTimeout(function () { copyBtn.innerHTML = '<i class="fa-regular fa-copy"></i> Copy'; }, 1500);
            });
        }
    });

    threadList.addEventListener('click', function (e) {
        const renameBtn = e.target.closest('.gpt-thread-rename');
        if (renameBtn) {
            e.stopPropagation();
            renameConversation(Number(renameBtn.dataset.conversationId), renameBtn.closest('.gpt-thread-item'));
            return;
        }
        const delBtn = e.target.closest('.gpt-thread-delete');
        if (delBtn) {
            e.stopPropagation();
            deleteConversation(Number(delBtn.dataset.conversationId), delBtn.closest('.gpt-thread-item'));
            return;
        }
        const openBtn = e.target.closest('.gpt-thread-open');
        if (openBtn) loadConversation(Number(openBtn.dataset.conversationId));
    });

    setBusy(false);
    hydrateExistingMarkdown();
    scrollToBottom(false);
})();
</script>

<style>
.ai-mode-pill {
    display: inline-flex; align-items: center; gap: 6px;
    padding: 5px 11px; border-radius: 999px; font-size: .74rem; font-weight: 700;
}
.ai-mode-pill--llm { background: rgba(16,185,129,.14); color: #10b981; border: 1px solid rgba(16,185,129,.3); }
.ai-mode-pill--local { background: rgba(96,165,250,.14); color: #60a5fa; border: 1px solid rgba(96,165,250,.3); }

.gpt-shell {
    display: grid;
    grid-template-columns: 280px minmax(0, 1fr);
    grid-template-rows: minmax(0, 1fr);
    height: calc(100vh - 150px);
    height: calc(100dvh - 150px);
    min-height: 460px;
    max-height: 820px;
    border-radius: 16px;
    overflow: hidden;
    border: 1px solid var(--dash-line, rgba(153,174,214,.18));
    background: var(--dash-surface, #151c2c);
    box-shadow: 0 12px 32px rgba(2,6,23,.2);
}
body.light-mode .gpt-shell { background: #ffffff; border-color: #e2e8f0; box-shadow: 0 10px 28px rgba(15,23,42,.08); }

.gpt-sidebar {
    display: flex; flex-direction: column; min-height: 0; overflow: hidden;
    border-right: 1px solid var(--dash-line, rgba(153,174,214,.16));
    background: var(--dash-surface-raised, #101726);
}
body.light-mode .gpt-sidebar { background: #f8fafc; border-right-color: #e2e8f0; }

.gpt-sidebar-top {
    padding: 14px; display: flex; flex-direction: column; gap: 10px;
    border-bottom: 1px solid var(--dash-line, rgba(153,174,214,.14));
}

.gpt-search-wrap { position: relative; display: flex; align-items: center; }
.gpt-search-wrap i { position: absolute; left: 10px; font-size: .74rem; opacity: .55; pointer-events: none; }
.gpt-search-input {
    width: 100%; padding: 7px 10px 7px 30px !important; min-height: 34px !important;
    border-radius: 9px !important; font-size: .8rem !important;
    border: 1px solid var(--dash-line, rgba(153,174,214,.2)) !important;
    background: var(--dash-bg, #0d1322) !important; color: var(--dash-text, #eef4ff) !important;
}
body.light-mode .gpt-search-input { background: #ffffff !important; color: #0f172a !important; border-color: #cbd5e1 !important; }

.gpt-scope-label { display: block; font-size: .68rem; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; color: var(--dash-muted, #94a3b8); margin-bottom: 4px; }
.gpt-scope-select {
    width: 100%; padding: 6px 10px !important; min-height: 34px !important; border-radius: 9px !important; font-size: .8rem !important;
    border: 1px solid var(--dash-line, rgba(153,174,214,.2)) !important;
    background: var(--dash-bg, #0d1322) !important; color: var(--dash-text, #eef4ff) !important;
}
body.light-mode .gpt-scope-select { background: #ffffff !important; color: #0f172a !important; border-color: #cbd5e1 !important; }

.gpt-thread-heading { padding: 10px 14px 4px; font-size: .68rem; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; color: var(--dash-muted, #94a3b8); }
.gpt-thread-list {
    flex: 1 1 auto; min-height: 0; overflow-y: auto; overscroll-behavior: contain;
    padding: 6px 8px 12px; display: flex; flex-direction: column; gap: 3px;
    scrollbar-width: thin; scrollbar-color: rgba(148,163,184,.38) transparent;
}
.gpt-thread-list::-webkit-scrollbar,
.gpt-messages::-webkit-scrollbar { width: 8px; }
.gpt-thread-list::-webkit-scrollbar-track,
.gpt-messages::-webkit-scrollbar-track { background: rgba(148,163,184,.06); border-radius: 999px; }
.gpt-thread-list::-webkit-scrollbar-thumb,
.gpt-messages::-webkit-scrollbar-thumb { background: rgba(148,163,184,.36); border-radius: 999px; border: 2px solid transparent; background-clip: content-box; }
.gpt-thread-list::-webkit-scrollbar-thumb:hover,
.gpt-messages::-webkit-scrollbar-thumb:hover { background: rgba(148,163,184,.58); background-clip: content-box; }
body.light-mode .gpt-thread-list,
body.light-mode .gpt-messages { scrollbar-color: rgba(100,116,139,.4) transparent; }
body.light-mode .gpt-thread-list::-webkit-scrollbar-track,
body.light-mode .gpt-messages::-webkit-scrollbar-track { background: rgba(15,23,42,.04); }
body.light-mode .gpt-thread-list::-webkit-scrollbar-thumb,
body.light-mode .gpt-messages::-webkit-scrollbar-thumb { background: rgba(100,116,139,.38); background-clip: content-box; }
body.light-mode .gpt-thread-list::-webkit-scrollbar-thumb:hover,
body.light-mode .gpt-messages::-webkit-scrollbar-thumb:hover { background: rgba(100,116,139,.58); background-clip: content-box; }
.gpt-thread-item { display: flex; align-items: center; gap: 2px; border-radius: 10px; padding: 2px 4px; transition: background .15s; }
.gpt-thread-item:hover { background: rgba(148,163,184,.12); }
.gpt-thread-item.is-active { background: rgba(37,99,235,.18); }
.gpt-thread-open { flex: 1; min-width: 0; background: none; border: none; text-align: left; padding: 7px 6px; cursor: pointer; color: var(--dash-text, #eef4ff); display: flex; flex-direction: column; gap: 2px; }
body.light-mode .gpt-thread-open { color: #0f172a; }
.gpt-thread-title { font-size: .82rem; font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.gpt-thread-meta { display: flex; align-items: center; gap: 6px; font-size: .69rem; color: var(--dash-muted, #94a3b8); }
.gpt-thread-course { background: rgba(59,130,246,.16); color: #60a5fa; padding: 1px 6px; border-radius: 999px; font-weight: 700; }
.gpt-thread-btns { display: flex; align-items: center; gap: 2px; opacity: 0; transition: opacity .15s; }
.gpt-thread-item:hover .gpt-thread-btns, .gpt-thread-item.is-active .gpt-thread-btns { opacity: 1; }
.gpt-thread-rename, .gpt-thread-delete { background: none; border: none; color: var(--dash-muted, #94a3b8); padding: 5px 6px; border-radius: 6px; cursor: pointer; font-size: .74rem; }
.gpt-thread-rename:hover { color: #60a5fa; background: rgba(59,130,246,.14); }
.gpt-thread-delete:hover { color: #ef4444; background: rgba(239,68,68,.14); }
.gpt-thread-empty { padding: 18px 10px; text-align: center; font-size: .79rem; color: var(--dash-muted, #94a3b8); }

.gpt-main { display: flex; flex-direction: column; min-width: 0; min-height: 0; overflow: hidden; }
.gpt-main-head { flex: 0 0 auto; padding: 12px 18px; border-bottom: 1px solid var(--dash-line, rgba(153,174,214,.14)); display: flex; align-items: center; justify-content: space-between; }
.gpt-main-head-left { display: flex; align-items: center; gap: 10px; min-width: 0; }
.gpt-main-head h3 { margin: 0; font-size: .95rem; font-weight: 700; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.gpt-main-sub { margin: 2px 0 0; font-size: .74rem; color: var(--dash-muted, #94a3b8); }
.gpt-mobile-menu-btn { display: none; background: none; border: 1px solid var(--dash-line, rgba(153,174,214,.24)); color: inherit; border-radius: 8px; padding: 6px 10px; cursor: pointer; }

.gpt-mode-bar {
    flex: 0 0 auto;
    display: flex; align-items: center; gap: 6px; overflow-x: auto;
    padding: 9px 18px; border-bottom: 1px solid var(--dash-line, rgba(153,174,214,.12));
    background: rgba(148,163,184,.04);
}
.gpt-mode-pill {
    display: inline-flex; align-items: center; gap: 6px; white-space: nowrap;
    padding: 5px 12px; border-radius: 999px; font-size: .76rem; font-weight: 600; cursor: pointer;
    border: 1px solid var(--dash-line, rgba(153,174,214,.22));
    background: transparent; color: var(--dash-muted, #94a3b8);
    transition: all .15s ease;
}
.gpt-mode-pill:hover { color: var(--dash-text, #eef4ff); border-color: rgba(59,130,246,.45); }
.gpt-mode-pill.is-active { background: #2563eb; border-color: #2563eb; color: #ffffff; }
body.light-mode .gpt-mode-pill:not(.is-active):hover { color: #0f172a; }

.gpt-messages-wrap { position: relative; flex: 1 1 auto; min-height: 0; overflow: hidden; display: flex; flex-direction: column; }
.gpt-messages {
    flex: 1 1 auto; min-height: 0; overflow-y: auto; overscroll-behavior: contain;
    scrollbar-gutter: stable; scrollbar-width: thin; scrollbar-color: rgba(148,163,184,.38) transparent;
    padding: 20px 22px; display: flex; flex-direction: column; gap: 16px; scroll-behavior: smooth;
}
.gpt-scroll-btn {
    position: absolute; right: 20px; bottom: 14px; width: 34px; height: 34px; border-radius: 50%;
    border: 1px solid var(--dash-line, rgba(153,174,214,.25));
    background: var(--dash-surface-raised, #1b2437); color: var(--dash-text, #eef4ff);
    cursor: pointer; display: inline-flex; align-items: center; justify-content: center;
    box-shadow: 0 6px 18px rgba(0,0,0,.28);
}
.gpt-scroll-btn[hidden] { display: none !important; }
body.light-mode .gpt-scroll-btn { background: #ffffff; color: #0f172a; border-color: #cbd5e1; }

.gpt-welcome { margin: auto; max-width: 680px; text-align: center; padding: 18px 8px; }
.gpt-welcome-icon { width: 54px; height: 54px; margin: 0 auto 12px; border-radius: 16px; background: linear-gradient(135deg, #2563eb, #0ea5e9); color: #fff; display: flex; align-items: center; justify-content: center; font-size: 1.4rem; }
.gpt-welcome h3 { margin: 0 0 8px; font-size: 1.15rem; }
.gpt-welcome p { margin: 0 0 18px; font-size: .88rem; color: var(--dash-muted, #94a3b8); line-height: 1.5; }
.gpt-prompts-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; text-align: left; }
.gpt-prompt-card {
    display: flex; align-items: flex-start; gap: 9px; padding: 12px 14px; border-radius: 12px;
    border: 1px solid var(--dash-line, rgba(153,174,214,.2));
    background: var(--dash-surface-raised, #1b2437); color: var(--dash-text, #eef4ff);
    font-size: .82rem; line-height: 1.4; cursor: pointer; text-align: left; transition: border-color .15s, transform .15s;
}
body.light-mode .gpt-prompt-card { background: #f8fafc; color: #1e293b; border-color: #cbd5e1; }
.gpt-prompt-card:hover { border-color: #3b82f6; transform: translateY(-1px); }
.gpt-prompt-card i { color: #3b82f6; margin-top: 2px; }

.gpt-msg { display: flex; gap: 12px; max-width: 860px; width: 100%; margin: 0 auto; }
.gpt-msg--user { flex-direction: row-reverse; }
.gpt-avatar { width: 34px; height: 34px; border-radius: 10px; flex-shrink: 0; display: flex; align-items: center; justify-content: center; font-size: .86rem; }
.gpt-msg--user .gpt-avatar { background: #2563eb; color: #fff; }
.gpt-msg--assistant .gpt-avatar { background: rgba(16,185,129,.16); color: #10b981; border: 1px solid rgba(16,185,129,.3); }

.gpt-msg-body { max-width: 84%; border-radius: 14px; padding: 12px 16px; font-size: .9rem; line-height: 1.58; word-break: break-word; }
.gpt-msg--user .gpt-msg-body { background: #2563eb; color: #ffffff; }
.gpt-msg--assistant .gpt-msg-body { background: var(--dash-surface-raised, #1b2437); color: var(--dash-text, #eef4ff); border: 1px solid var(--dash-line, rgba(153,174,214,.16)); }
body.light-mode .gpt-msg--assistant .gpt-msg-body { background: #f8fafc; color: #0f172a; border-color: #e2e8f0; }

.gpt-msg-meta { display: flex; align-items: center; gap: 8px; font-size: .74rem; margin-bottom: 5px; opacity: .85; }
.gpt-model-tag { font-size: .67rem; padding: 1px 7px; border-radius: 999px; background: rgba(148,163,184,.18); font-weight: 600; }

.gpt-msg-content p { margin: 0 0 6px; }
.gpt-msg-content p:last-child { margin-bottom: 0; }
.gpt-msg-content h3, .gpt-msg-content h4 { margin: 8px 0 5px; font-size: .96rem; }
.gpt-msg-content ul, .gpt-msg-content ol { margin: 4px 0 8px 18px; padding: 0; }
.gpt-msg-content li { margin-bottom: 3px; }
.gpt-spacer { height: 6px; }
.gpt-inline-code { padding: 1px 5px; border-radius: 5px; background: rgba(15,23,42,.35); font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .84em; }
body.light-mode .gpt-inline-code { background: #e2e8f0; color: #0f172a; }

.gpt-code-wrap { margin: 8px 0; border-radius: 10px; overflow: hidden; background: #0b1120; border: 1px solid rgba(148,163,184,.2); }
.gpt-code-head { display: flex; align-items: center; justify-content: space-between; padding: 6px 12px; background: rgba(255,255,255,.04); border-bottom: 1px solid rgba(148,163,184,.12); }
.gpt-code-lang { font-size: .68rem; text-transform: uppercase; color: #94a3b8; font-weight: 700; }
.gpt-code-copy-btn { background: none; border: none; color: #94a3b8; font-size: .7rem; cursor: pointer; display: inline-flex; align-items: center; gap: 5px; }
.gpt-code-copy-btn:hover { color: #ffffff; }
.gpt-code-block { margin: 0; padding: 10px 12px; color: #e2e8f0; overflow-x: auto; font-size: .82rem; line-height: 1.48; }

.gpt-sources { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 10px; padding-top: 8px; border-top: 1px solid var(--dash-line, rgba(153,174,214,.14)); }
.gpt-source-chip { display: inline-flex; align-items: center; gap: 5px; padding: 3px 9px; border-radius: 999px; font-size: .7rem; font-weight: 600; background: rgba(59,130,246,.12); color: #60a5fa; }
body.light-mode .gpt-source-chip { background: #eff6ff; color: #1d4ed8; }

.gpt-msg-actions { margin-top: 8px; display: flex; gap: 6px; flex-wrap: wrap; }
.gpt-action-chip {
    background: none; border: 1px solid var(--dash-line, rgba(153,174,214,.22));
    color: var(--dash-muted, #94a3b8); border-radius: 7px; padding: 3px 9px; font-size: .72rem; cursor: pointer;
    display: inline-flex; align-items: center; gap: 5px;
}
.gpt-action-chip:hover { color: #3b82f6; border-color: #3b82f6; }

.gpt-followups { margin-top: 10px; display: flex; flex-wrap: wrap; gap: 6px; }
.gpt-followup-chip {
    padding: 5px 11px; border-radius: 999px; font-size: .74rem; font-weight: 600; cursor: pointer;
    border: 1px solid rgba(59,130,246,.32); background: rgba(59,130,246,.10); color: #60a5fa;
    transition: background .15s, transform .14s;
}
.gpt-followup-chip:hover { background: rgba(59,130,246,.22); transform: translateY(-1px); }
body.light-mode .gpt-followup-chip { background: #eff6ff; color: #1d4ed8; border-color: #bfdbfe; }
body.light-mode .gpt-followup-chip:hover { background: #dbeafe; }

.gpt-typing { display: inline-flex; gap: 5px; padding: 4px 2px; }
.gpt-typing span { width: 7px; height: 7px; border-radius: 50%; background: currentColor; opacity: .4; animation: gptPulse 1.2s infinite ease-in-out; }
.gpt-typing span:nth-child(2) { animation-delay: .2s; }
.gpt-typing span:nth-child(3) { animation-delay: .4s; }
@keyframes gptPulse { 0%, 80%, 100% { opacity: .3; transform: scale(.85); } 40% { opacity: 1; transform: scale(1.1); } }

.gpt-composer { flex: 0 0 auto; padding: 12px 18px 14px; border-top: 1px solid var(--dash-line, rgba(153,174,214,.16)); background: var(--dash-surface, #151c2c); }
body.light-mode .gpt-composer { background: #ffffff; border-top-color: #e2e8f0; }
.gpt-composer-inner {
    display: flex; align-items: flex-end; gap: 10px; max-width: 860px; margin: 0 auto;
    padding: 8px 10px 8px 14px; border-radius: 14px;
    border: 1px solid var(--dash-line, rgba(153,174,214,.24)); background: var(--dash-bg, #0f1625);
}
body.light-mode .gpt-composer-inner { background: #f8fafc; border-color: #cbd5e1; }
.gpt-textarea { flex: 1; border: none !important; background: transparent !important; color: var(--dash-text, #eef4ff) !important; font-size: .9rem; line-height: 1.45; resize: none; outline: none; max-height: 150px; min-height: 24px !important; font-family: inherit; box-shadow: none !important; }
body.light-mode .gpt-textarea { color: #0f172a !important; }
.gpt-send-btn, .gpt-stop-btn {
    width: 38px; height: 38px; min-height: 38px !important; border-radius: 10px; border: none;
    color: #fff; cursor: pointer; flex-shrink: 0; display: inline-flex; align-items: center; justify-content: center;
}
.gpt-send-btn[hidden], .gpt-stop-btn[hidden] { display: none !important; }
.gpt-send-btn { background: #2563eb; }
.gpt-send-btn:hover:not(:disabled) { background: #1d4ed8; }
.gpt-stop-btn { background: #e11d48; }
.gpt-stop-btn:hover { background: #be123c; }
.gpt-composer-foot { max-width: 860px; margin: 6px auto 0; display: flex; justify-content: space-between; font-size: .72rem; color: var(--dash-muted, #94a3b8); }

@media (max-width: 900px) {
    .gpt-shell { grid-template-columns: 1fr; position: relative; max-height: none; min-height: 580px; }
    .gpt-sidebar { position: absolute; inset: 0 auto 0 0; width: 280px; z-index: 20; transform: translateX(-100%); transition: transform .2s ease; box-shadow: 4px 0 24px rgba(0,0,0,.35); }
    .gpt-sidebar.is-open { transform: translateX(0); }
    .gpt-mobile-menu-btn { display: inline-flex; }
    .gpt-prompts-grid { grid-template-columns: 1fr; }
    .gpt-msg-body { max-width: 92%; }
    .gpt-thread-btns { opacity: 1; }
}
</style>
@endsection
