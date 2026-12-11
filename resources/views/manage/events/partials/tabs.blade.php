<nav class="eh-tabs mb-4" aria-label="Bagian kegiatan">
    <a @class(['active' => $active === 'ringkasan']) @if ($active === 'ringkasan') aria-current="page" @endif
        href="{{ route('manage.events.show', $event) }}">Ringkasan</a>
    <a @class(['active' => $active === 'pendaftar']) @if ($active === 'pendaftar') aria-current="page" @endif
        href="{{ route('manage.events.registrations', $event) }}">Pendaftar ({{ $event->registered_count }})</a>
</nav>
