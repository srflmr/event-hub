@props(['title', 'subtitle' => null])

<div {{ $attributes->merge(['class' => 'd-flex flex-wrap align-items-start justify-content-between gap-3 mb-4']) }}>
    <div>
        <h1 class="h2 mb-1">{{ $title }}</h1>
        @if ($subtitle)
            <p class="text-body-secondary mb-0">{{ $subtitle }}</p>
        @endif
    </div>
    @isset($actions)
        <div class="d-flex flex-wrap gap-2">{{ $actions }}</div>
    @endisset
</div>
