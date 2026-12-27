@props(['tone' => 'neutral', 'heading'])

@php
    $icon = match ($tone) {
        'info' => 'bi-info-circle-fill',
        'warning' => 'bi-exclamation-triangle-fill',
        default => 'bi-slash-circle',
    };
@endphp

<div {{ $attributes->class(['eh-status-box', 'eh-status-box-'.$tone]) }}>
    <i class="bi {{ $icon }}" aria-hidden="true"></i>
    <div>
        <p class="eh-status-box-title">{{ $heading }}</p>
        @if ($slot->isNotEmpty())
            <p class="eh-status-box-text">{{ $slot }}</p>
        @endif
    </div>
</div>
