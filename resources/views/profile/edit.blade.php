@extends('layouts.app')

@section('title', 'Profile Settings')

@php
    $roleSlug = auth()->user()->role?->slug;
    $roleBodyClass = match ($roleSlug) {
        \App\Models\Role::ADMIN => 'role-admin',
        \App\Models\Role::INSTRUCTOR => 'role-instructor',
        \App\Models\Role::AA_STAFF => 'role-aa-staff',
        default => 'role-student',
    };
    $dashboardUrl = match ($roleSlug) {
        \App\Models\Role::ADMIN => route('admin.dashboard'),
        \App\Models\Role::INSTRUCTOR => route('instructor.dashboard'),
        \App\Models\Role::AA_STAFF => route('aa.dashboard'),
        default => route('student.dashboard'),
    };
    $photoMaxKb = (int) config('lms.uploads.profile_photo', 2048);
    $photoMaxMb = round($photoMaxKb / 1024, 1);
    $minPasswordLen = max(8, (int) config('lms.password_min_length', 8));

    $initials = strtoupper(
        substr(trim((string) $user->first_name), 0, 1) . substr(trim((string) $user->last_name), 0, 1)
    ) ?: strtoupper(substr((string) $user->email, 0, 1));

    $completionChecks = [
        filled($user->first_name) && filled($user->last_name),
        filled($user->profile_photo_path),
        filled($user->phone),
        filled($user->address),
    ];
    $completionPct = (int) round((collect($completionChecks)->filter()->count() / count($completionChecks)) * 100);
@endphp

@section('body-class', $roleBodyClass)

@section('sidebar')
    @if(auth()->user()->isAdmin())
        @include('components.admin-sidebar', ['activeNav' => 'profile'])
    @elseif(auth()->user()->isInstructor())
        @include('components.instructor-sidebar', ['activeNav' => 'profile'])
    @elseif(auth()->user()->isAaStaff())
        @include('components.aa-sidebar', ['activeNav' => 'profile'])
    @else
        @include('components.student-sidebar', ['activeNav' => 'profile'])
    @endif
@endsection

@section('content')
<div class="user-page prof-page">
    {{-- ═══ HERO HEADER ═══ --}}
    <section class="prof-hero">
        <div class="prof-hero-copy">
            <span class="prof-kicker"><i class="fa-solid fa-user-gear"></i> Account Center</span>
            <h1>Profile &amp; Security</h1>
            <p>Manage your personal information, profile photo, notification preferences, and account password.</p>
        </div>
        <div class="prof-hero-actions">
            <a href="{{ $dashboardUrl }}" class="btn btn-secondary">
                <i class="fa-solid fa-arrow-left"></i> Back to Dashboard
            </a>
        </div>
    </section>

    <div class="prof-layout">
        {{-- ═══ LEFT COLUMN: IDENTITY & ACCOUNT OVERVIEW ═══ --}}
        <aside class="prof-card prof-identity">
            <div class="prof-identity-banner"></div>
            <div class="prof-identity-body">
                <div class="prof-avatar-ring">
                    @if($user->profile_photo_path)
                        <img class="prof-avatar-img" data-summary-avatar src="{{ asset('storage/'.$user->profile_photo_path) }}" alt="{{ $user->name }} profile photo">
                    @else
                        <div class="prof-avatar-fallback" data-summary-avatar>{{ $initials }}</div>
                    @endif
                    <span class="prof-status-dot {{ ($user->status ?? 'active') === 'active' ? 'is-active' : '' }}" title="Account {{ ucfirst($user->status ?? 'active') }}"></span>
                </div>

                <h2 class="prof-name">{{ $user->name }}</h2>
                <p class="prof-email">{{ $user->email }}</p>

                <div class="prof-pills">
                    <span class="prof-pill prof-pill--role">
                        <i class="fa-solid fa-id-badge"></i> {{ $user->role?->name ?? $user->role?->slug ?? 'User' }}
                    </span>
                    <span class="prof-pill prof-pill--status {{ ($user->status ?? 'active') === 'active' ? 'is-active' : '' }}">
                        <i class="fa-solid fa-circle-check"></i> {{ ucfirst($user->status ?? 'active') }}
                    </span>
                </div>

                <div class="prof-completion">
                    <div class="prof-completion-head">
                        <span>Profile completeness</span>
                        <strong>{{ $completionPct }}%</strong>
                    </div>
                    <div class="prof-completion-bar">
                        <div class="prof-completion-fill" style="width: {{ $completionPct }}%;"></div>
                    </div>
                </div>

                <dl class="prof-meta-list">
                    <div>
                        <dt><i class="fa-solid fa-fingerprint"></i> Identifier</dt>
                        <dd>{{ $user->identifier ?: 'Not set' }}</dd>
                    </div>
                    <div>
                        <dt><i class="fa-regular fa-calendar"></i> Member since</dt>
                        <dd>{{ $user->created_at?->format('M Y') ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt><i class="fa-solid fa-clock-rotate-left"></i> Last login</dt>
                        <dd>{{ $user->last_login_at?->diffForHumans() ?? 'Not yet recorded' }}</dd>
                    </div>
                    @if($user->department?->name)
                        <div>
                            <dt><i class="fa-solid fa-building-columns"></i> Department</dt>
                            <dd>{{ $user->department->name }}</dd>
                        </div>
                    @endif
                    @if($user->program?->name)
                        <div>
                            <dt><i class="fa-solid fa-graduation-cap"></i> Program</dt>
                            <dd>{{ $user->program->name }}</dd>
                        </div>
                    @endif
                    @if($user->section?->name)
                        <div>
                            <dt><i class="fa-solid fa-users-rectangle"></i> Section</dt>
                            <dd>{{ $user->section->name }}@if($user->section->code) ({{ $user->section->code }})@endif</dd>
                        </div>
                    @endif
                </dl>
            </div>
        </aside>

        {{-- ═══ RIGHT COLUMN: EDIT PROFILE, PREFERENCES, SECURITY ═══ --}}
        <div class="prof-main-col">
            {{-- 1. Personal Details & Photo --}}
            <section class="prof-card">
                <div class="prof-card-head">
                    <div>
                        <span class="prof-kicker">Personal details</span>
                        <h2>Edit profile</h2>
                    </div>
                    <span class="prof-head-icon"><i class="fa-solid fa-user-pen"></i></span>
                </div>

                <form method="POST" action="{{ route('profile.update') }}" enctype="multipart/form-data" class="prof-form">
                    @csrf
                    @method('PUT')

                    <div class="prof-photo-picker" data-photo-picker data-max-bytes="{{ $photoMaxKb * 1024 }}" data-max-mb="{{ $photoMaxMb }}">
                        <div class="prof-photo-preview-wrap" data-photo-original="{{ $user->profile_photo_path ? asset('storage/'.$user->profile_photo_path) : '' }}" data-photo-initials="{{ $initials }}">
                            @if($user->profile_photo_path)
                                <img class="prof-photo-preview" data-photo-preview src="{{ asset('storage/'.$user->profile_photo_path) }}" alt="Current profile photo">
                            @else
                                <div class="prof-photo-preview prof-photo-placeholder" data-photo-preview>{{ $initials }}</div>
                            @endif
                        </div>

                        <div class="prof-photo-body">
                            <strong>Profile photo</strong>
                            <span class="prof-photo-status" data-photo-status>JPG, PNG, or WEBP &middot; max {{ $photoMaxMb }} MB</span>
                            <div class="prof-photo-actions">
                                <label class="prof-photo-btn prof-photo-btn--upload">
                                    <i class="fa-solid fa-camera"></i> Choose photo
                                    <input type="file" name="profile_photo" accept="image/png,image/jpeg,image/webp" data-photo-input>
                                </label>
                                <button type="button" class="prof-photo-btn prof-photo-btn--clear" data-photo-clear hidden>
                                    <i class="fa-solid fa-xmark"></i> Clear selection
                                </button>
                                @if($user->profile_photo_path)
                                    <label class="prof-photo-remove">
                                        <input type="checkbox" name="remove_photo" value="1" data-photo-remove>
                                        <span>Remove current photo</span>
                                    </label>
                                @endif
                            </div>
                            @error('profile_photo')
                                <div class="prof-field-error">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>

                    <div class="prof-fields-grid">
                        <div class="prof-field">
                            <label for="profFirstName">First name</label>
                            <input id="profFirstName" name="first_name" type="text" value="{{ old('first_name', $user->first_name) }}" required autocomplete="given-name">
                            @error('first_name')<span class="prof-field-error">{{ $message }}</span>@enderror
                        </div>

                        <div class="prof-field">
                            <label for="profLastName">Last name</label>
                            <input id="profLastName" name="last_name" type="text" value="{{ old('last_name', $user->last_name) }}" required autocomplete="family-name">
                            @error('last_name')<span class="prof-field-error">{{ $message }}</span>@enderror
                        </div>

                        <div class="prof-field">
                            <label for="profEmail">Email address <span class="prof-lock-tag"><i class="fa-solid fa-lock"></i> Managed by school</span></label>
                            <input id="profEmail" type="email" value="{{ $user->email }}" disabled>
                        </div>

                        <div class="prof-field">
                            <label for="profPhone">Phone</label>
                            <input id="profPhone" name="phone" type="text" value="{{ old('phone', $user->phone) }}" placeholder="Optional (e.g. 0917 123 4567)" autocomplete="tel">
                            @error('phone')<span class="prof-field-error">{{ $message }}</span>@enderror
                        </div>

                        <div class="prof-field prof-field--full">
                            <label for="profAddress">Address</label>
                            <textarea id="profAddress" name="address" rows="3" placeholder="Optional mailing or home address">{{ old('address', $user->address) }}</textarea>
                            @error('address')<span class="prof-field-error">{{ $message }}</span>@enderror
                        </div>
                    </div>

                    <div class="prof-form-foot">
                        <button class="btn btn-primary" type="submit">
                            <i class="fa-solid fa-check"></i> Save profile
                        </button>
                    </div>
                </form>
            </section>

            {{-- 2. Notification Preferences --}}
            <section class="prof-card">
                <div class="prof-card-head">
                    <div>
                        <span class="prof-kicker">Notifications</span>
                        <h2>Notification preferences</h2>
                    </div>
                    <span class="prof-head-icon prof-head-icon--amber"><i class="fa-solid fa-bell"></i></span>
                </div>

                <form method="POST" action="{{ route('profile.preferences.update') }}" class="prof-form">
                    @csrf
                    @method('PUT')

                    <div class="prof-switches">
                        <label class="prof-switch-row">
                            <span class="prof-switch-copy">
                                <strong>Email notifications</strong>
                                <small>Receive important account, deadline, and course updates by email.</small>
                            </span>
                            <span class="prof-switch">
                                <input type="checkbox" name="email_notifications" value="1" @checked(($preferences['email_notifications'] ?? '1') === '1')>
                                <span class="prof-switch-track"></span>
                            </span>
                        </label>

                        <label class="prof-switch-row">
                            <span class="prof-switch-copy">
                                <strong>In-app notifications</strong>
                                <small>Show announcements, activity alerts, and updates inside the LMS bell.</small>
                            </span>
                            <span class="prof-switch">
                                <input type="checkbox" name="in_app_notifications" value="1" @checked(($preferences['in_app_notifications'] ?? '1') === '1')>
                                <span class="prof-switch-track"></span>
                            </span>
                        </label>

                        <label class="prof-switch-row">
                            <span class="prof-switch-copy">
                                <strong>Weekly summary</strong>
                                <small>Receive a weekly digest of your progress, classes, and upcoming work.</small>
                            </span>
                            <span class="prof-switch">
                                <input type="checkbox" name="weekly_summary" value="1" @checked(($preferences['weekly_summary'] ?? '0') === '1')>
                                <span class="prof-switch-track"></span>
                            </span>
                        </label>
                    </div>

                    <div class="prof-form-foot">
                        <button class="btn btn-primary" type="submit">
                            <i class="fa-solid fa-bell"></i> Save preferences
                        </button>
                    </div>
                </form>
            </section>

            {{-- 3. Security & Password --}}
            <section class="prof-card">
                <div class="prof-card-head">
                    <div>
                        <span class="prof-kicker">Security</span>
                        <h2>Change password</h2>
                    </div>
                    <span class="prof-head-icon prof-head-icon--emerald"><i class="fa-solid fa-shield-halved"></i></span>
                </div>

                <form method="POST" action="{{ route('profile.password.update') }}" class="prof-form">
                    @csrf
                    @method('PUT')

                    <div class="prof-fields-grid">
                        <div class="prof-field prof-field--full">
                            <label for="profCurrentPassword">Current password</label>
                            <div class="prof-pw-wrap">
                                <input id="profCurrentPassword" type="password" name="current_password" autocomplete="current-password" required>
                                <button type="button" class="prof-pw-toggle" data-pw-toggle="profCurrentPassword" aria-label="Show password">
                                    <i class="fa-regular fa-eye"></i>
                                </button>
                            </div>
                            @error('current_password')<span class="prof-field-error">{{ $message }}</span>@enderror
                        </div>

                        <div class="prof-field">
                            <label for="profNewPassword">New password</label>
                            <div class="prof-pw-wrap">
                                <input id="profNewPassword" type="password" name="password" autocomplete="new-password" minlength="{{ $minPasswordLen }}" required>
                                <button type="button" class="prof-pw-toggle" data-pw-toggle="profNewPassword" aria-label="Show password">
                                    <i class="fa-regular fa-eye"></i>
                                </button>
                            </div>
                            @error('password')<span class="prof-field-error">{{ $message }}</span>@enderror
                        </div>

                        <div class="prof-field">
                            <label for="profConfirmPassword">Confirm new password</label>
                            <div class="prof-pw-wrap">
                                <input id="profConfirmPassword" type="password" name="password_confirmation" autocomplete="new-password" minlength="{{ $minPasswordLen }}" required>
                                <button type="button" class="prof-pw-toggle" data-pw-toggle="profConfirmPassword" aria-label="Show password">
                                    <i class="fa-regular fa-eye"></i>
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="prof-pw-meter" id="profPwMeter" hidden data-min-len="{{ $minPasswordLen }}">
                        <div class="prof-pw-bars">
                            <span data-bar="1"></span>
                            <span data-bar="2"></span>
                            <span data-bar="3"></span>
                            <span data-bar="4"></span>
                        </div>
                        <div class="prof-pw-meter-meta">
                            <span id="profPwStrengthLabel">Strength: —</span>
                            <span id="profPwMatchLabel"></span>
                        </div>
                    </div>

                    <p class="prof-hint">
                        <i class="fa-solid fa-circle-info"></i>
                        Use at least {{ $minPasswordLen }} characters with a mix of letters, numbers, and symbols. Your current password is required to confirm this change.
                    </p>

                    <div class="prof-form-foot">
                        <button class="btn btn-primary" type="submit">
                            <i class="fa-solid fa-key"></i> Update password
                        </button>
                    </div>
                </form>
            </section>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    // 1. Live profile photo preview + clean restore on Clear selection
    document.querySelectorAll('[data-photo-picker]').forEach(function (picker) {
        const input = picker.querySelector('[data-photo-input]');
        const previewWrap = picker.querySelector('.prof-photo-preview-wrap');
        const status = picker.querySelector('[data-photo-status]');
        const clear = picker.querySelector('[data-photo-clear]');
        const removeBox = picker.querySelector('[data-photo-remove]');
        if (!input || !previewWrap || !status) return;

        const maxBytes = parseInt(picker.dataset.maxBytes || String(2 * 1024 * 1024), 10);
        const maxMb = picker.dataset.maxMb || '2';
        const originalSrc = previewWrap.dataset.photoOriginal || '';
        const initials = previewWrap.dataset.photoInitials || '?';
        const defaultStatus = 'JPG, PNG, or WEBP · max ' + maxMb + ' MB';

        function renderPreview(src) {
            if (src) {
                previewWrap.innerHTML = '<img class="prof-photo-preview" data-photo-preview src="' + src + '" alt="Selected profile photo">';
            } else {
                const div = document.createElement('div');
                div.className = 'prof-photo-preview prof-photo-placeholder';
                div.setAttribute('data-photo-preview', '');
                div.textContent = initials;
                previewWrap.replaceChildren(div);
            }
        }

        input.addEventListener('change', function () {
            const file = input.files && input.files[0];
            if (!file) return;
            if (!file.type.startsWith('image/') || file.size > maxBytes) {
                status.textContent = 'Please choose a JPG, PNG, or WEBP image under ' + maxMb + ' MB.';
                status.classList.add('is-error');
                input.value = '';
                return;
            }
            status.classList.remove('is-error');
            if (removeBox) removeBox.checked = false;
            const reader = new FileReader();
            reader.onload = function (event) {
                renderPreview(event.target.result);
                status.textContent = file.name + ' · ' + Math.ceil(file.size / 1024) + ' KB';
                if (clear) clear.hidden = false;
            };
            reader.readAsDataURL(file);
        });

        if (clear) {
            clear.addEventListener('click', function () {
                input.value = '';
                renderPreview(originalSrc);
                status.textContent = defaultStatus;
                status.classList.remove('is-error');
                clear.hidden = true;
            });
        }
    });

    // 2. Show/Hide password toggles
    document.querySelectorAll('[data-pw-toggle]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const field = document.getElementById(btn.dataset.pwToggle);
            if (!field) return;
            const showing = field.type === 'text';
            field.type = showing ? 'password' : 'text';
            btn.setAttribute('aria-label', showing ? 'Show password' : 'Hide password');
            btn.innerHTML = showing ? '<i class="fa-regular fa-eye"></i>' : '<i class="fa-regular fa-eye-slash"></i>';
        });
    });

    // 3. Live password strength & confirmation match indicator
    const pwInput = document.getElementById('profNewPassword');
    const pwConfirm = document.getElementById('profConfirmPassword');
    const meter = document.getElementById('profPwMeter');
    const strengthLabel = document.getElementById('profPwStrengthLabel');
    const matchLabel = document.getElementById('profPwMatchLabel');
    if (pwInput && meter) {
        const minLen = parseInt(meter.dataset.minLen || '8', 10);
        const bars = Array.from(meter.querySelectorAll('[data-bar]'));

        function evaluatePassword() {
            const val = pwInput.value || '';
            const confirmVal = pwConfirm ? (pwConfirm.value || '') : '';
            if (!val && !confirmVal) {
                meter.hidden = true;
                return;
            }
            meter.hidden = false;

            let score = 0;
            if (val.length >= minLen) score++;
            if (/[a-z]/.test(val) && /[A-Z]/.test(val)) score++;
            if (/\d/.test(val)) score++;
            if (/[^A-Za-z0-9]/.test(val) || val.length >= minLen + 4) score++;

            const levels = [
                { cls: 'weak', text: 'Weak' },
                { cls: 'weak', text: 'Weak' },
                { cls: 'fair', text: 'Fair' },
                { cls: 'good', text: 'Good' },
                { cls: 'strong', text: 'Strong' },
            ];
            const lvl = levels[score] || levels[0];
            meter.dataset.level = lvl.cls;
            bars.forEach(function (b, idx) {
                b.classList.toggle('is-filled', idx < score);
            });
            if (strengthLabel) strengthLabel.textContent = 'Strength: ' + lvl.text;

            if (matchLabel) {
                if (!confirmVal) {
                    matchLabel.textContent = '';
                    matchLabel.className = '';
                } else if (val === confirmVal) {
                    matchLabel.textContent = 'Passwords match';
                    matchLabel.className = 'is-match';
                } else {
                    matchLabel.textContent = 'Passwords do not match';
                    matchLabel.className = 'is-mismatch';
                }
            }
        }

        pwInput.addEventListener('input', evaluatePassword);
        if (pwConfirm) pwConfirm.addEventListener('input', evaluatePassword);
    }
});
</script>
@endpush
