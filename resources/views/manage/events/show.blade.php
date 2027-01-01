@extends('layout.default')

@section('title', $event->title.' - Kelola kegiatan - Event Hub')

@section('content')
    @php
        $started = $event->hasStarted();
        $attendanceOpened = $event->attendanceOpened();
        $rating = $started ? \App\Models\Event::formatRating($event->reviews_avg_rating) : null;
    @endphp

    @include('manage.events.partials.header')
    @include('manage.events.partials.tabs', ['active' => 'ringkasan'])

    <section class="eh-summary mb-4" aria-label="Rekap kegiatan">
        <div class="eh-summary-item">
            <div class="eh-summary-label">Pendaftar</div>
            <div class="eh-summary-value">{{ $event->registered_count }} / {{ $event->quota }}</div>
        </div>
        <div class="eh-summary-item">
            <div class="eh-summary-label">Antrean</div>
            <div class="eh-summary-value">{{ $event->waitlisted_count }}</div>
        </div>
        <div class="eh-summary-item">
            <div class="eh-summary-label">Hadir (terdaftar)</div>
            <div class="eh-summary-value"><x-optional-value :value="$attendanceOpened ? $event->attended_count : null" /></div>
        </div>
        <div class="eh-summary-item">
            <div class="eh-summary-label">Hadir (tanpa pendaftaran)</div>
            <div class="eh-summary-value"><x-optional-value :value="$attendanceOpened ? $event->walk_in_count : null" /></div>
        </div>
        <div class="eh-summary-item">
            <div class="eh-summary-label">Rata-rata rating</div>
            <div class="eh-summary-value"><x-optional-value :value="$rating ? $rating.' / 5' : null" /></div>
        </div>
    </section>

    @include('manage.events.partials.details')

    @include('manage.events.partials.modals')
@endsection

@section('scripts')
    <script src="{{ asset('js/tabs.js') }}" defer></script>
    <script src="{{ asset('js/long-text.js') }}" defer></script>
@endsection
