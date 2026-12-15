<nav class="eh-tabs mb-4" aria-label="Bagian kegiatan">
    <a @class(['active' => $active === 'ringkasan']) @if ($active === 'ringkasan') aria-current="page" @endif
        href="{{ route('manage.events.show', $event) }}">Ringkasan</a>
    <a @class(['active' => $active === 'pendaftar']) @if ($active === 'pendaftar') aria-current="page" @endif
        href="{{ route('manage.events.registrations', $event) }}">Pendaftar ({{ $event->registered_count }})</a>
    <a @class(['active' => $active === 'kehadiran']) @if ($active === 'kehadiran') aria-current="page" @endif
        href="{{ route('manage.events.attendance', $event) }}">Kehadiran ({{ $event->attended_count }})</a>
    <a @class(['active' => $active === 'ulasan']) @if ($active === 'ulasan') aria-current="page" @endif
        href="{{ route('manage.events.reviews', $event) }}">Ulasan ({{ $event->reviews_count }})</a>
</nav>
