@props(['title', 'subtitle' => null])

<div {{ $attributes->merge(['class' => 'mb-4']) }}>
    <h1 class="h2 mb-1">{{ $title }}</h1>
    @if ($subtitle)
        <p class="text-body-secondary mb-0">{{ $subtitle }}</p>
    @endif
</div>
