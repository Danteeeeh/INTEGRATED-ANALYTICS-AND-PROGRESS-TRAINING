@extends('layouts.admin')

@section('title', 'Chatbot Training & AI Provider')

@php($activeNav = 'chatbot_training')

@section('page-title-bar')
    <div class="page-title-bar">
        <h2 class="page-title"><i class="fa-solid fa-robot"></i> Chatbot Training</h2>
        <div class="page-actions" style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
            @if($llmConfig['configured'])
                <span class="badge" style="background:rgba(16,185,129,.14);color:#10b981;border:1px solid rgba(16,185,129,.3);padding:6px 12px;border-radius:999px;font-size:.72rem;font-weight:700;">
                    <i class="fa-solid fa-plug-circle-check"></i>
                    {{ $llmConfig['provider_label'] }} · {{ $llmConfig['model'] }} ({{ strtoupper($llmConfig['config_source']) }})
                </span>
            @else
                <span class="badge" style="background:rgba(245,158,11,.14);color:#f59e0b;border:1px solid rgba(245,158,11,.3);padding:6px 12px;border-radius:999px;font-size:.72rem;font-weight:700;">
                    <i class="fa-solid fa-database"></i> Local LMS Fallback Mode
                </span>
            @endif
            <a href="{{ route('admin.ai-monitoring.index') }}" class="btn btn-secondary btn-sm">
                <i class="fa-solid fa-microchip"></i> AI Monitoring
            </a>
        </div>
    </div>
@endsection

@section('content')
<div class="user-page">
    <x-user-page-header
        title="Chatbot Training &amp; LLM Configuration"
        subtitle="Connect OpenAI (ChatGPT), Google Gemini, Groq, OpenRouter, or Ollama, customize the tutor persona and guardrails, and manage school/course knowledge that grounds every student answer."
        icon="fa-robot"
        kicker="AI Study Assistant"
    />

    @if(session('success'))
        <div class="alert alert-success" role="status" style="margin-bottom:16px;">
            <i class="fa-solid fa-circle-check"></i> {{ session('success') }}
        </div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger" role="alert" style="margin-bottom:16px;">
            <strong>Please review the form errors:</strong>
            <ul style="margin:6px 0 0 18px;">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="user-stat-grid">
        <x-user-stat-card label="Active provider" :value="$llmConfig['configured'] ? $llmConfig['provider_label'] : 'Local LMS'" icon="fa-cloud" :trend="$llmConfig['configured'] ? ($llmConfig['model'] ?? '') : 'No external API key'" />
        <x-user-stat-card label="Active knowledge" :value="$stats['active_knowledge']" icon="fa-book-bookmark" :trend="$stats['total_knowledge'].' total entries'" />
        <x-user-stat-card label="Chat threads" :value="$stats['total_conversations']" icon="fa-comments" trend="Student conversations" />
        <x-user-stat-card label="Messages exchanged" :value="$stats['total_messages']" icon="fa-message" trend="Persistent history" />
    </div>

    {{-- Section 1: Provider & Persona Settings --}}
    <div class="user-panel" style="margin-bottom:20px;">
        <div class="user-panel-head" style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;">
            <h3><i class="fa-solid fa-sliders"></i> LLM Provider, Persona &amp; Grounding Settings</h3>
            <button type="button" id="testConnectionBtn" class="btn btn-secondary btn-sm">
                <i class="fa-solid fa-bolt"></i> Test LLM Connection
            </button>
        </div>
        <div class="user-panel-body">
            <div id="connectionTestResult" style="display:none;margin-bottom:14px;padding:10px 14px;border-radius:8px;font-size:.84rem;"></div>

            <form method="POST" action="{{ route('admin.chatbot-training.settings.update') }}">
                @csrf
                @method('PUT')

                <div class="cb-grid-3">
                    <div class="form-group">
                        <label for="provider">AI Provider (optional override over .env)</label>
                        <select id="provider" name="provider" class="form-control">
                            <option value="">Use .env default ({{ config('ai_usage.integration.provider') ?: 'none' }})</option>
                            @foreach($providers as $key => $meta)
                                <option value="{{ $key }}"
                                        data-default-model="{{ $meta['default_model'] ?? '' }}"
                                        data-default-url="{{ $meta['default_base_url'] ?? '' }}"
                                        @selected(old('provider', $setting->provider) === $key)>
                                    {{ $meta['label'] }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="model">Model Name</label>
                        <input id="model" name="model" type="text" class="form-control"
                               value="{{ old('model', $setting->model) }}"
                               placeholder="e.g. gpt-4o-mini, gemini-2.5-flash, llama-3.3-70b-versatile">
                    </div>

                    <div class="form-group">
                        <label for="base_url">Custom Base URL (optional)</label>
                        <input id="base_url" name="base_url" type="url" class="form-control"
                               value="{{ old('base_url', $setting->base_url) }}"
                               placeholder="Leave blank for provider default">
                    </div>
                </div>

                <div class="cb-grid-3" style="margin-top:12px;">
                    <div class="form-group">
                        <label for="api_key">
                            API Key (stored encrypted)
                            @if(! empty($llmConfig['key_decryption_failed']))
                                <span style="color:#f87171;font-weight:700;font-size:.74rem;margin-left:6px;">
                                    <i class="fa-solid fa-triangle-exclamation"></i> Re-enter key (APP_KEY changed)
                                </span>
                            @elseif($setting->hasStoredApiKey())
                                <span style="color:#10b981;font-weight:700;font-size:.74rem;margin-left:6px;">
                                    <i class="fa-solid fa-lock"></i> Saved in DB
                                </span>
                            @endif
                        </label>
                        <input id="api_key" name="api_key" type="password" autocomplete="new-password" class="form-control"
                               placeholder="{{ $setting->hasStoredApiKey() ? '•••••••••••• (leave blank to keep existing key)' : 'Paste provider API key (sk-..., AIza..., gsk_...)' }}">
                        @if($setting->hasStoredApiKey())
                            <label style="display:inline-flex;align-items:center;gap:6px;margin-top:6px;font-size:.78rem;cursor:pointer;">
                                <input type="checkbox" name="clear_api_key" value="1"> Clear saved database API key
                            </label>
                        @endif
                    </div>

                    <div class="form-group">
                        <label for="bot_name">Assistant Display Name</label>
                        <input id="bot_name" name="bot_name" type="text" class="form-control" required maxlength="80"
                               value="{{ old('bot_name', $setting->bot_name ?: 'LMS Study Assistant') }}">
                    </div>

                    <div class="form-group">
                        <label>Generation Limits</label>
                        <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:8px;">
                            <div>
                                <small style="font-size:.7rem;opacity:.75;">Temp (0-1.5)</small>
                                <input name="temperature" type="number" step="0.05" min="0" max="1.5" class="form-control"
                                       value="{{ old('temperature', $setting->temperature ?? 0.4) }}" required>
                            </div>
                            <div>
                                <small style="font-size:.7rem;opacity:.75;">Max Tokens</small>
                                <input name="max_tokens" type="number" min="100" max="4000" class="form-control"
                                       value="{{ old('max_tokens', $setting->max_tokens ?? 900) }}" required>
                            </div>
                            <div>
                                <small style="font-size:.7rem;opacity:.75;">History Turns</small>
                                <input name="history_turns" type="number" min="2" max="20" class="form-control"
                                       value="{{ old('history_turns', $setting->history_turns ?? 10) }}" required>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="form-group" style="margin-top:14px;">
                    <label for="welcome_message">Welcome Message</label>
                    <textarea id="welcome_message" name="welcome_message" rows="2" class="form-control" required>{{ old('welcome_message', $setting->welcome_message ?: \App\Models\AiChatbotSetting::defaultWelcomeMessage()) }}</textarea>
                </div>

                <div class="cb-grid-2" style="margin-top:12px;">
                    <div class="form-group">
                        <label for="system_prompt">System Prompt (Persona &amp; Teaching Style)</label>
                        <textarea id="system_prompt" name="system_prompt" rows="6" class="form-control" required>{{ old('system_prompt', $setting->system_prompt ?: \App\Models\AiChatbotSetting::defaultSystemPrompt()) }}</textarea>
                    </div>

                    <div class="form-group">
                        <label for="guardrails">Academic Guardrails &amp; Safety Rules</label>
                        <textarea id="guardrails" name="guardrails" rows="6" class="form-control">{{ old('guardrails', $setting->guardrails ?: \App\Models\AiChatbotSetting::defaultGuardrails()) }}</textarea>
                    </div>
                </div>

                <div class="form-group" style="margin-top:12px;">
                    <label for="suggested_prompts_text">Suggested Starter Prompts (one per line, max 8)</label>
                    <textarea id="suggested_prompts_text" name="suggested_prompts_text" rows="4" class="form-control">{{ old('suggested_prompts_text', $suggestedPromptsText) }}</textarea>
                </div>

                <div style="display:flex;flex-wrap:wrap;gap:18px;margin-top:14px;">
                    <label class="cb-check">
                        <input type="checkbox" name="is_enabled" value="1" @checked(old('is_enabled', $setting->is_enabled ?? true))>
                        <span>Enable Student AI Study Assistant</span>
                    </label>
                    <label class="cb-check">
                        <input type="checkbox" name="use_lms_lessons" value="1" @checked(old('use_lms_lessons', $setting->use_lms_lessons ?? true))>
                        <span>Ground replies in published course lessons</span>
                    </label>
                    <label class="cb-check">
                        <input type="checkbox" name="use_student_notes" value="1" @checked(old('use_student_notes', $setting->use_student_notes ?? true))>
                        <span>Ground replies in student personal study notes</span>
                    </label>
                </div>

                <div style="margin-top:16px;display:flex;justify-content:flex-end;">
                    <button type="submit" class="btn btn-primary">
                        <i class="fa-solid fa-floppy-disk"></i> Save Chatbot Settings
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- Section 2: Live Sandbox Tester --}}
    <div class="user-panel" style="margin-bottom:20px;">
        <div class="user-panel-head">
            <h3><i class="fa-solid fa-flask"></i> Live Chatbot Sandbox Preview</h3>
        </div>
        <div class="user-panel-body">
            <form id="sandboxForm" style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end;">
                <div style="flex:1;min-width:240px;">
                    <label for="sandboxMessage">Test Student Prompt</label>
                    <input id="sandboxMessage" type="text" class="form-control" maxlength="2000"
                           placeholder="e.g. Paano kinocompute ang official grades vs LMS scores?" required>
                </div>
                <div style="width:240px;">
                    <label for="sandboxCourse">Optional Course Scope</label>
                    <select id="sandboxCourse" class="form-control">
                        <option value="">All / Institution-wide</option>
                        @foreach($courses as $course)
                            <option value="{{ $course->id }}">{{ $course->code }} — {{ \Illuminate\Support\Str::limit($course->title, 26) }}</option>
                        @endforeach
                    </select>
                </div>
                <button type="submit" id="sandboxSubmit" class="btn btn-primary">
                    <i class="fa-solid fa-play"></i> Run Preview
                </button>
            </form>

            <div id="sandboxOutput" style="display:none;margin-top:14px;padding:14px;border-radius:10px;border:1px solid var(--dash-line, rgba(153,174,214,.2));background:var(--dash-surface-raised, rgba(15,23,42,.35));">
                <div id="sandboxMeta" style="font-size:.76rem;margin-bottom:8px;opacity:.85;"></div>
                <div id="sandboxReply" style="white-space:pre-wrap;line-height:1.55;font-size:.88rem;"></div>
                <div id="sandboxSources" style="display:flex;flex-wrap:wrap;gap:6px;margin-top:10px;"></div>
            </div>
        </div>
    </div>

    {{-- Section 3: Training Knowledge Base --}}
    <div class="user-panel" id="knowledge-section">
        <div class="user-panel-head">
            <h3><i class="fa-solid fa-book-bookmark"></i> School &amp; Course Training Knowledge Base</h3>
        </div>
        <div class="user-panel-body">
            {{-- Add New Entry Form --}}
            <form method="POST" action="{{ route('admin.chatbot-training.knowledge.store') }}" class="cb-knowledge-form">
                @csrf
                <h4 style="margin:0 0 10px;font-size:.92rem;"><i class="fa-solid fa-plus-circle"></i> Add New Training Knowledge</h4>
                <div class="cb-grid-3">
                    <div class="form-group">
                        <label for="k_title">Title / Topic</label>
                        <input id="k_title" name="title" type="text" class="form-control" required maxlength="160"
                               placeholder="e.g. Midterm Exam Guidelines or SQL Joins Cheat Sheet">
                    </div>
                    <div class="form-group">
                        <label for="k_category">Category</label>
                        <select id="k_category" name="category" class="form-control" required>
                            @foreach($categories as $catKey => $catLabel)
                                <option value="{{ $catKey }}">{{ $catLabel }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="k_course_id">Course Scope (optional)</label>
                        <select id="k_course_id" name="course_id" class="form-control">
                            <option value="">Institution-wide (all students)</option>
                            @foreach($courses as $course)
                                <option value="{{ $course->id }}">{{ $course->code }} — {{ $course->title }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="cb-grid-2" style="margin-top:10px;">
                    <div class="form-group">
                        <label for="k_keywords">Keywords (comma-separated)</label>
                        <input id="k_keywords" name="keywords" type="text" class="form-control" maxlength="255"
                               placeholder="e.g. midterm, grading, deadline, enrollment, sql, joins">
                    </div>
                    <div class="form-group">
                        <label for="k_priority">Priority (1-100)</label>
                        <input id="k_priority" name="priority" type="number" min="1" max="100" value="60" class="form-control">
                    </div>
                </div>

                <div class="form-group" style="margin-top:10px;">
                    <label for="k_content">Training Content / Reference Answer</label>
                    <textarea id="k_content" name="content" rows="4" class="form-control" required maxlength="6000"
                              placeholder="Write the verified facts, policies, FAQs, or course explanations the chatbot should know..."></textarea>
                </div>

                <div style="margin-top:10px;display:flex;justify-content:flex-end;">
                    <button type="submit" class="btn btn-primary btn-sm">
                        <i class="fa-solid fa-plus"></i> Add Knowledge Entry
                    </button>
                </div>
            </form>

            {{-- Filter Toolbar --}}
            <form method="GET" action="{{ route('admin.chatbot-training.index') }}" class="user-toolbar" style="margin:18px 0 14px;">
                <input name="search" class="form-control" value="{{ request('search') }}" placeholder="Search title, keywords, or content...">
                <select name="category" class="form-control">
                    <option value="">All categories</option>
                    @foreach($categories as $catKey => $catLabel)
                        <option value="{{ $catKey }}" @selected(request('category') === $catKey)>{{ $catLabel }}</option>
                    @endforeach
                </select>
                <select name="course_id" class="form-control">
                    <option value="">All scopes</option>
                    <option value="global" @selected(request('course_id') === 'global')>Institution-wide only</option>
                    @foreach($courses as $course)
                        <option value="{{ $course->id }}" @selected((string) request('course_id') === (string) $course->id)>{{ $course->code }} — {{ $course->title }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn btn-primary btn-sm"><i class="fa-solid fa-filter"></i> Filter</button>
                <a href="{{ route('admin.chatbot-training.index') }}" class="btn btn-secondary btn-sm"><i class="fa-solid fa-xmark"></i> Clear</a>
            </form>

            {{-- Knowledge Table --}}
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Title &amp; Content</th>
                            <th>Scope &amp; Category</th>
                            <th>Priority</th>
                            <th>Hits</th>
                            <th>Status</th>
                            <th style="width:180px;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($knowledgeEntries as $entry)
                            <tr>
                                <td>
                                    <strong>{{ $entry->title }}</strong>
                                    @if($entry->keywords)
                                        <div style="font-size:.74rem;opacity:.7;margin-top:2px;">
                                            <i class="fa-solid fa-tags"></i> {{ $entry->keywords }}
                                        </div>
                                    @endif
                                    <div style="font-size:.8rem;opacity:.85;margin-top:4px;max-width:460px;">
                                        {{ \Illuminate\Support\Str::limit($entry->content, 160) }}
                                    </div>
                                </td>
                                <td>
                                    <div>{{ $entry->categoryLabel() }}</div>
                                    <small style="opacity:.75;">
                                        {{ $entry->course ? ($entry->course->code.' — '.$entry->course->title) : 'Institution-wide' }}
                                    </small>
                                </td>
                                <td>{{ $entry->priority }}</td>
                                <td>{{ number_format($entry->hit_count) }}</td>
                                <td>
                                    @if($entry->is_active)
                                        <span class="badge badge-success">Active</span>
                                    @else
                                        <span class="badge badge-secondary">Disabled</span>
                                    @endif
                                </td>
                                <td>
                                    <div style="display:flex;gap:6px;flex-wrap:wrap;">
                                        <form method="POST" action="{{ route('admin.chatbot-training.knowledge.toggle', $entry) }}">
                                            @csrf
                                            <button type="submit" class="btn btn-secondary btn-sm" title="Toggle status">
                                                {{ $entry->is_active ? 'Disable' : 'Enable' }}
                                            </button>
                                        </form>
                                        <form method="POST" action="{{ route('admin.chatbot-training.knowledge.destroy', $entry) }}"
                                              onsubmit="return confirm('Archive this training knowledge entry?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-danger btn-sm" title="Archive entry">
                                                <i class="fa-solid fa-trash-can"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" style="text-align:center;padding:24px;opacity:.75;">
                                    No chatbot training entries found. Add one above to teach the assistant school policies or course guides.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div style="margin-top:12px;">
                {{ $knowledgeEntries->links() }}
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const providerSelect = document.getElementById('provider');
    const modelInput = document.getElementById('model');
    const testBtn = document.getElementById('testConnectionBtn');
    const testResult = document.getElementById('connectionTestResult');
    const sandboxForm = document.getElementById('sandboxForm');
    const sandboxMsg = document.getElementById('sandboxMessage');
    const sandboxCourse = document.getElementById('sandboxCourse');
    const sandboxBtn = document.getElementById('sandboxSubmit');
    const sandboxOutput = document.getElementById('sandboxOutput');
    const sandboxMeta = document.getElementById('sandboxMeta');
    const sandboxReply = document.getElementById('sandboxReply');
    const sandboxSources = document.getElementById('sandboxSources');

    function csrfToken() {
        const meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    }

    if (providerSelect && modelInput) {
        providerSelect.addEventListener('change', function () {
            const opt = providerSelect.options[providerSelect.selectedIndex];
            const urlInput = document.getElementById('base_url');
            if (opt && opt.dataset.defaultModel && modelInput) {
                modelInput.value = opt.dataset.defaultModel;
                modelInput.placeholder = opt.dataset.defaultModel;
            }
            if (opt && urlInput) {
                urlInput.value = opt.dataset.defaultUrl || '';
            }
        });
    }

    if (testBtn && testResult) {
        testBtn.addEventListener('click', function () {
            testBtn.disabled = true;
            testResult.style.display = 'block';
            testResult.style.background = 'rgba(59,130,246,.12)';
            testResult.style.color = '#60a5fa';
            testResult.textContent = 'Testing connection to configured LLM provider...';

            const urlInput = document.getElementById('base_url');
            const keyInput = document.getElementById('api_key');
            const draftPayload = {
                provider: providerSelect ? providerSelect.value : '',
                model: modelInput ? modelInput.value : '',
                base_url: urlInput ? urlInput.value : '',
                api_key: keyInput ? keyInput.value : '',
            };

            fetch('{{ route('admin.chatbot-training.test-connection') }}', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'X-CSRF-TOKEN': csrfToken(),
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify(draftPayload),
            })
            .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, data: d }; }); })
            .then(function (res) {
                if (res.ok && res.data.ok) {
                    testResult.style.background = 'rgba(16,185,129,.14)';
                    testResult.style.color = '#10b981';
                    testResult.textContent = 'Connected to ' + res.data.provider + ' (' + res.data.model + ') in ' + res.data.duration_ms + 'ms. Reply: "' + res.data.reply + '"';
                } else {
                    testResult.style.background = 'rgba(239,68,68,.14)';
                    testResult.style.color = '#ef4444';
                    testResult.textContent = 'Connection failed: ' + (res.data.error || 'Unknown error');
                }
            })
            .catch(function (err) {
                testResult.style.background = 'rgba(239,68,68,.14)';
                testResult.style.color = '#ef4444';
                testResult.textContent = 'Request failed: ' + err.message;
            })
            .finally(function () {
                testBtn.disabled = false;
            });
        });
    }

    if (sandboxForm) {
        sandboxForm.addEventListener('submit', function (e) {
            e.preventDefault();
            const message = sandboxMsg.value.trim();
            if (!message) return;

            sandboxBtn.disabled = true;
            sandboxOutput.style.display = 'block';
            sandboxMeta.textContent = 'Running preview...';
            sandboxReply.textContent = '';
            sandboxSources.innerHTML = '';

            const payload = { message: message };
            if (sandboxCourse.value) payload.course_id = Number(sandboxCourse.value);

            fetch('{{ route('admin.chatbot-training.sandbox') }}', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'X-CSRF-TOKEN': csrfToken(),
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify(payload),
            })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                let metaText = 'Mode: ' + (data.mode || 'local');
                if (data.provider) metaText += ' · Provider: ' + data.provider;
                if (data.model) metaText += ' · Model: ' + data.model;
                if (data.tokens_used) metaText += ' · Tokens: ' + data.tokens_used;
                if (data.duration_ms) metaText += ' · ' + data.duration_ms + 'ms';
                if (data.error) metaText += ' · API error: ' + data.error;

                sandboxMeta.textContent = metaText;
                sandboxReply.textContent = data.reply || 'No reply.';

                if (Array.isArray(data.sources) && data.sources.length > 0) {
                    data.sources.forEach(function (src) {
                        const span = document.createElement('span');
                        span.className = 'badge';
                        span.style.cssText = 'background:rgba(59,130,246,.14);color:#60a5fa;padding:4px 10px;border-radius:999px;font-size:.74rem;';
                        span.textContent = src.label;
                        sandboxSources.appendChild(span);
                    });
                }
            })
            .catch(function (err) {
                sandboxMeta.textContent = 'Preview failed';
                sandboxReply.textContent = err.message;
            })
            .finally(function () {
                sandboxBtn.disabled = false;
            });
        });
    }
})();
</script>

<style>
.cb-grid-3 { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; }
.cb-grid-2 { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
.cb-check { display: inline-flex; align-items: center; gap: 8px; cursor: pointer; font-size: .86rem; font-weight: 600; }
.cb-knowledge-form {
    padding: 16px;
    border-radius: 10px;
    border: 1px solid var(--dash-line, rgba(153,174,214,.2));
    background: var(--dash-surface-raised, rgba(15,23,42,.25));
}
@media (max-width: 900px) {
    .cb-grid-3, .cb-grid-2 { grid-template-columns: 1fr; }
}
</style>
@endsection
