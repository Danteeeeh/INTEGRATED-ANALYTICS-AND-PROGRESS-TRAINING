@auth
@php
    $sbUser = auth()->user();
    $sbInitials = strtoupper(
        substr(trim((string) ($sbUser->first_name ?? $sbUser->name ?? 'U')), 0, 1)
        . substr(trim((string) ($sbUser->last_name ?? '')), 0, 1)
    ) ?: 'U';
    $sbIsProfile = ($activeNav ?? '') === 'profile';
@endphp
<div class="sidebar-footer">
    <a href="{{ route('profile.edit') }}"
       class="sidebar-user-card {{ $sbIsProfile ? 'is-active' : '' }}"
       title="Open Profile & Security Settings"
       @if($sbIsProfile) aria-current="page" @endif>
        <span class="sidebar-user-avatar">
            @if($sbUser->profile_photo_path)
                <img src="{{ asset('storage/'.$sbUser->profile_photo_path) }}" alt="{{ $sbUser->name }}">
            @else
                {{ $sbInitials }}
            @endif
        </span>
        <span class="sidebar-user-info">
            <strong class="sidebar-user-name">{{ $sbUser->name }}</strong>
            <span class="sidebar-user-role">{{ $sbUser->role?->name ?? 'Account' }}</span>
        </span>
        <i class="fa-solid fa-sliders sidebar-user-icon" aria-hidden="true"></i>
    </a>
</div>
@endauth
