@php
    $flash = session('status') ?? session('success') ?? session('warning') ?? session('error');
    $flashKey = null;
    if (session('status') !== null) {
        $flashKey = 'success';
    } elseif (session('success') !== null) {
        $flashKey = 'success';
    } elseif (session('warning') !== null) {
        $flashKey = 'warning';
    } elseif (session('error') !== null) {
        $flashKey = 'error';
    }
    $flashLabel = match ($flashKey) {
        'warning' => 'Warning',
        'error' => 'Error',
        default => 'Success',
    };
    $flashIcon = match ($flashKey) {
        'warning' => 'fa-triangle-exclamation',
        'error' => 'fa-circle-xmark',
        default => 'fa-circle-check',
    };
    $flashDuration = in_array($flashKey, ['warning', 'error'], true) ? 7000 : 5000;
@endphp

@if ($flash !== null || $errors->any())
<div class="toast-stack" aria-live="polite" aria-atomic="true">
    @if ($flash !== null)
        <div class="toast {{ $flashKey ?? 'success' }} show" role="alert" data-toast-duration="{{ $flashDuration }}">
            <div class="toast-icon" aria-hidden="true">
                <i class="fa-solid {{ $flashIcon }}"></i>
            </div>
            <div class="toast-content">
                <div class="toast-label">
                    <span class="toast-dot"></span>
                    <span>{{ $flashLabel }}</span>
                </div>
                <div class="toast-msg">{{ $flash }}</div>
            </div>
            <button type="button" class="toast-close" aria-label="Dismiss notification" title="Dismiss">
                <i class="fa-solid fa-xmark"></i>
            </button>
            <div class="toast-progress" style="--toast-duration: {{ $flashDuration }}ms;"></div>
        </div>
    @endif

    @if ($errors->any())
        <div class="toast error show" role="alert" data-toast-duration="7500">
            <div class="toast-icon" aria-hidden="true">
                <i class="fa-solid fa-circle-xmark"></i>
            </div>
            <div class="toast-content">
                <div class="toast-label">
                    <span class="toast-dot"></span>
                    <span>Error</span>
                </div>
                <div class="toast-msg">{{ implode(', ', $errors->all()) }}</div>
            </div>
            <button type="button" class="toast-close" aria-label="Dismiss notification" title="Dismiss">
                <i class="fa-solid fa-xmark"></i>
            </button>
            <div class="toast-progress" style="--toast-duration: 7500ms;"></div>
        </div>
    @endif
</div>
@endif
