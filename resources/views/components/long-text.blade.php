@props(['type' => 'description'])

{{-- long-text.js adds the clamp and shows the button. Without it the full text shows. --}}
<div {{ $attributes->class(['eh-long-text', 'eh-long-text-'.$type]) }} data-long-text>
    <p class="eh-text-lines eh-long-text-body mb-0">{{ $slot }}</p>
    <button type="button" class="btn btn-link eh-long-text-toggle" aria-expanded="false" hidden>
        <span>Tampilkan semua</span><i class="bi bi-chevron-down" aria-hidden="true"></i>
    </button>
</div>
