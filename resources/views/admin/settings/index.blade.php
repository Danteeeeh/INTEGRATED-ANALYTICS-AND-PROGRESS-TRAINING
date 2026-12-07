@extends('layouts.admin')
@section('title', 'Settings')
@php($activeNav = 'settings')
@section('content')
<div class="user-page">
    <x-user-page-header
        title="Settings"
        subtitle="Login, security, virtual classroom (LiveKit), and system defaults."
        icon="fa-cog"
    />

    @if(session('success'))
        <div class="alert alert-success" role="status" style="margin-bottom:16px;">
            <i class="fa-solid fa-circle-check"></i> {{ session('success') }}
        </div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger" role="alert" style="margin-bottom:16px;">
            <ul style="margin:0 0 0 18px;">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="user-panel" style="margin-bottom:20px;">
        <div class="user-panel-head">
            <h3><i class="fa-solid fa-shield-halved"></i> General &amp; Security Settings</h3>
        </div>
        <div class="user-panel-body">
            <form method="POST" action="{{ route('admin.settings.update') }}">
                @csrf
                @method('PUT')
                <div class="detail-grid" style="padding: 8px 4px 16px;">
                    <div class="form-group">
                        <label for="login_max_attempts">Login max attempts</label>
                        <input id="login_max_attempts" class="form-control" type="number" name="login_max_attempts" min="1" max="100" value="{{ old('login_max_attempts', $settings['login_max_attempts']) }}" required>
                    </div>
                    <div class="form-group">
                        <label for="password_min_length">Password min length</label>
                        <input id="password_min_length" class="form-control" type="number" name="password_min_length" min="4" max="64" value="{{ old('password_min_length', $settings['password_min_length']) }}" required>
                    </div>
                    <div class="form-group">
                        <label for="api_rate_limit">API rate limit</label>
                        <input id="api_rate_limit" class="form-control" type="number" name="api_rate_limit" min="1" max="10000" value="{{ old('api_rate_limit', $settings['api_rate_limit']) }}" required>
                    </div>
                    <div class="form-group">
                        <label for="export_chunk_size">Export chunk size</label>
                        <input id="export_chunk_size" class="form-control" type="number" name="export_chunk_size" min="10" max="10000" value="{{ old('export_chunk_size', $settings['export_chunk_size']) }}" required>
                    </div>
                    <div class="form-group">
                        <label for="registration_default_status">Registration default status</label>
                        <select id="registration_default_status" class="form-control" name="registration_default_status" required>
                            <option value="pending" @selected(old('registration_default_status', $settings['registration_default_status']) === 'pending')>Pending</option>
                            <option value="active" @selected(old('registration_default_status', $settings['registration_default_status']) === 'active')>Active</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="dev_seed_password">Dev seed password</label>
                        <input id="dev_seed_password" class="form-control" type="password" name="dev_seed_password" minlength="4" value="" placeholder="Leave blank to keep current">
                    </div>
                </div>
                <div class="modal-footer">
                    <button class="btn btn-primary" type="submit"><i class="fa-solid fa-save"></i> Save settings</button>
                </div>
            </form>
        </div>
    </div>

    {{-- LiveKit Virtual Classroom Settings & Live Diagnostics --}}
    <div class="user-panel" id="livekit-settings">
        <div class="user-panel-head" style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;">
            <h3><i class="fa-solid fa-video"></i> Virtual Classroom (LiveKit) Configuration</h3>
            <button type="button" id="testLiveKitBtn" class="btn btn-secondary btn-sm">
                <i class="fa-solid fa-bolt"></i> Test LiveKit Connection
            </button>
        </div>
        <div class="user-panel-body">
            @if($livekit['configured'])
                <div style="padding:12px 14px;border-radius:10px;margin-bottom:14px;background:rgba(16,185,129,.12);border:1px solid rgba(16,185,129,.3);font-size:.84rem;">
                    <strong style="color:#10b981;"><i class="fa-solid fa-circle-check"></i> LiveKit credentials detected</strong>
                    <div style="margin-top:4px;opacity:.9;">
                        Source: <strong>{{ strtoupper($livekit['source']) }}</strong>
                        · URL: <code>{{ $livekit['url'] }}</code>
                        · Key: <code>{{ $livekit['api_key_preview'] }}</code>
                        · Secret: <strong>Loaded</strong>
                    </div>
                </div>
            @else
                <div style="padding:12px 14px;border-radius:10px;margin-bottom:14px;background:rgba(239,68,68,.12);border:1px solid rgba(239,68,68,.3);font-size:.84rem;">
                    <strong style="color:#f87171;"><i class="fa-solid fa-triangle-exclamation"></i> LiveKit configuration issue detected</strong>
                    <div style="margin-top:4px;opacity:.9;">{{ $livekit['problem'] }}</div>
                </div>
            @endif

            <div id="livekitTestResult" style="display:none;margin-bottom:14px;padding:10px 14px;border-radius:8px;font-size:.84rem;"></div>

            <form method="POST" action="{{ route('admin.settings.livekit.update') }}">
                @csrf
                @method('PUT')

                <div class="detail-grid" style="padding: 8px 4px 12px;">
                    <div class="form-group">
                        <label for="livekit_url">LiveKit WebSocket URL (<code>wss://...</code>)</label>
                        <input id="livekit_url" name="livekit_url" type="text" class="form-control"
                               value="{{ old('livekit_url', $livekitDb?->url ?? $livekit['url']) }}"
                               placeholder="wss://your-project.livekit.cloud">
                    </div>

                    <div class="form-group">
                        <label for="livekit_api_key">LiveKit API Key</label>
                        <input id="livekit_api_key" name="livekit_api_key" type="text" class="form-control"
                               value="{{ old('livekit_api_key', $livekitDb?->api_key) }}"
                               placeholder="{{ $livekit['api_key_preview'] ? 'Current: '.$livekit['api_key_preview'] : 'APIxxxxxxxxxxxx' }}">
                    </div>

                    <div class="form-group">
                        <label for="livekit_api_secret">
                            LiveKit API Secret (stored encrypted)
                            @if($livekit['has_db_secret'])
                                <span style="color:#10b981;font-weight:700;font-size:.74rem;margin-left:6px;">
                                    <i class="fa-solid fa-lock"></i> Saved in DB
                                </span>
                            @endif
                        </label>
                        <input id="livekit_api_secret" name="livekit_api_secret" type="password" autocomplete="new-password" class="form-control"
                               placeholder="{{ $livekit['has_db_secret'] ? '•••••••••••• (leave blank to keep saved secret)' : 'Paste your LiveKit API Secret' }}">
                    </div>

                    <div class="form-group" style="display:flex;flex-direction:column;justify-content:center;gap:8px;">
                        <input type="hidden" name="livekit_verify_token" value="0">
                        <label style="display:inline-flex;align-items:center;gap:8px;cursor:pointer;margin:0;">
                            <input type="checkbox" name="livekit_verify_token" value="1" @checked(old('livekit_verify_token', $livekit['verify_token']))>
                            <span>Pre-flight verify join tokens against LiveKit server</span>
                        </label>
                        @if($livekitDb && ($livekitDb->url || $livekitDb->api_key || $livekitDb->hasStoredSecret()))
                            <label style="display:inline-flex;align-items:center;gap:8px;cursor:pointer;margin:0;color:#f59e0b;font-size:.82rem;">
                                <input type="checkbox" name="clear_livekit_override" value="1">
                                <span>Clear DB override and fall back to HostForge / .env variables</span>
                            </label>
                        @endif
                    </div>
                </div>

                <div class="modal-footer" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">
                    <small style="opacity:.75;">
                        Values saved here take effect immediately on HostForge without needing <code>config:clear</code> or a redeploy.
                    </small>
                    <button class="btn btn-primary" type="submit"><i class="fa-solid fa-save"></i> Save LiveKit settings</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
(function () {
    const btn = document.getElementById('testLiveKitBtn');
    const out = document.getElementById('livekitTestResult');
    if (!btn || !out) return;

    function csrfToken() {
        const meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    }

    btn.addEventListener('click', function () {
        btn.disabled = true;
        out.style.display = 'block';
        out.style.background = 'rgba(59,130,246,.12)';
        out.style.color = '#60a5fa';
        out.textContent = 'Testing LiveKit API key, secret, and server reachability...';

        fetch('{{ route('admin.settings.livekit.test') }}', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'X-CSRF-TOKEN': csrfToken(),
                'Accept': 'application/json',
            },
        })
        .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, data: d }; }); })
        .then(function (res) {
            if (res.ok && res.data.ok) {
                out.style.background = 'rgba(16,185,129,.14)';
                out.style.color = '#10b981';
                out.textContent = res.data.message || 'LiveKit connection verified.';
            } else {
                out.style.background = 'rgba(239,68,68,.14)';
                out.style.color = '#f87171';
                out.textContent = (res.data && res.data.message) || 'LiveKit connection test failed.';
            }
        })
        .catch(function (err) {
            out.style.background = 'rgba(239,68,68,.14)';
            out.style.color = '#f87171';
            out.textContent = 'Request failed: ' + err.message;
        })
        .finally(function () {
            btn.disabled = false;
        });
    });
})();
</script>
@endsection
