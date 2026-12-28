@php
    // Section key => [tab name, label, URL], shared by the tab row and the phone select
    $sections = [
        'summary' => ['ringkasan', 'Ringkasan', route('manage.events.show', $event)],
        'registrations' => ['pendaftar', 'Pendaftar ('.$event->registered_count.')', route('manage.events.registrations', $event)],
        'attendance' => ['kehadiran', 'Kehadiran ('.($event->attended_count + $event->walk_in_count).')', route('manage.events.attendance', $event)],
        'late-attendance' => ['kehadiran-susulan', 'Kehadiran susulan ('.$event->late_attendance_submissions_count.')', route('manage.events.late-attendance', $event)],
        'reviews' => ['ulasan', 'Ulasan ('.$event->reviews_count.')', route('manage.events.reviews', $event)],
        'submissions' => ['pengajuan', 'Pengajuan ('.$event->submissions_count.')', route('manage.events.submissions', $event)],
    ];
@endphp

<nav class="eh-tabs d-none d-md-flex mb-4" aria-label="Bagian kegiatan">
    @foreach ($sections as [$tab, $label, $url])
        <a @class(['active' => $active === $tab]) @if ($active === $tab) aria-current="page" @endif
            href="{{ $url }}">{{ $label }}</a>
    @endforeach
</nav>

{{-- Phones: a select in place of the tab row. tabs.js opens the picked section; without JavaScript the Buka button sends the form. --}}
<form method="GET" action="{{ route('manage.events.section', $event) }}" class="d-md-none mb-4">
    <label for="section-picker" class="form-label">Bagian</label>
    <div class="eh-search-row">
        <select id="section-picker" name="section" class="form-select" autocomplete="off" data-section-picker>
            @foreach ($sections as $key => [$tab, $label, $url])
                <option value="{{ $key }}" data-url="{{ $url }}" @selected($active === $tab)>{{ $label }}</option>
            @endforeach
        </select>
        <noscript><button type="submit" class="btn btn-primary">Buka</button></noscript>
    </div>
</form>
