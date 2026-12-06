@extends('layout.default')

@section('title', $event->title.' - Kelola kegiatan - Event Hub')

@section('content')
    @php
        $started = $event->hasStarted();
        $rating = $started ? \App\Models\Event::formatRating($event->reviews_avg_rating) : null;
    @endphp

    @can('viewAny', \App\Models\Event::class)
        <nav aria-label="Jejak halaman" class="mb-3">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ route('manage.events.index') }}">Kegiatan yang dikelola</a></li>
                <li class="breadcrumb-item active" aria-current="page">{{ $event->title }}</li>
            </ol>
        </nav>
    @endcan

    <div class="eh-event-head mb-4">
        <div class="eh-event-identity">
            <div class="d-flex flex-wrap gap-2 mb-2">
                <span class="eh-label-category">{{ $event->category_label }}</span>
                <x-status-label :tone="$event->status_tone">{{ $event->status_label }}</x-status-label>
            </div>
            <h1 class="h2 mb-2">{{ $event->title }}</h1>
            <ul class="eh-meta">
                <li>
                    <i class="bi bi-calendar3" aria-hidden="true"></i><time datetime="{{ $event->starts_at->toAtomString() }}">{{ $event->schedule_label }}</time>
                </li>
                <li><i class="bi bi-geo-alt" aria-hidden="true"></i>{{ $event->format === 'online' ? 'Online' : $event->location }}</li>
                <li><i class="bi bi-people" aria-hidden="true"></i>{{ $event->organizer->name }}</li>
            </ul>
        </div>
    </div>

    <nav class="eh-tabs mb-4" aria-label="Bagian kegiatan">
        <a class="active" aria-current="page" href="{{ route('manage.events.show', $event) }}">Ringkasan</a>
    </nav>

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
            <div class="eh-summary-value">{{ $started ? $event->attended_count : '–' }}</div>
        </div>
        <div class="eh-summary-item">
            <div class="eh-summary-label">Hadir (tanpa pendaftaran)</div>
            <div class="eh-summary-value">{{ $started ? $event->walk_in_count : '–' }}</div>
        </div>
        <div class="eh-summary-item">
            <div class="eh-summary-label">Rata-rata rating</div>
            <div class="eh-summary-value">{{ $rating ? $rating.' / 5' : '–' }}</div>
        </div>
    </section>

    <section class="card eh-detail-card" aria-labelledby="event-detail-title">
        <div class="card-body p-4">
            <h2 id="event-detail-title" class="h5 mb-3">Detail kegiatan</h2>
            <dl class="eh-info mb-0">
                <div class="eh-info-row">
                    <dt>Kategori</dt>
                    <dd>{{ $event->category_label }}</dd>
                </div>
                <div class="eh-info-row">
                    <dt>Bentuk kegiatan</dt>
                    <dd>{{ $event->format_label }}</dd>
                </div>
                @if (in_array($event->format, ['online', 'hybrid'], true))
                    <div class="eh-info-row">
                        <dt>Tautan online</dt>
                        <dd>
                            <a href="{{ $event->online_url }}" rel="noopener noreferrer" target="_blank" class="text-break">{{ $event->online_url }}</a>
                        </dd>
                    </div>
                @endif
                <div class="eh-info-row">
                    <dt>Terbuka untuk</dt>
                    <dd>{{ $event->audience_label }}</dd>
                </div>
                <div class="eh-info-row">
                    <dt>Batas pendaftaran</dt>
                    <dd>
                        <time datetime="{{ $event->registration_closes_at->toAtomString() }}">{{ \App\Support\IndonesianDate::longWithTime($event->registration_closes_at) }}</time>
                    </dd>
                </div>
                <div class="eh-info-row">
                    <dt>Kontak panitia</dt>
                    <dd>
                        {{ $event->contact_name }}<br>
                        <a href="{{ $event->contact_phone_uri }}">{{ $event->contact_phone_display }}</a>
                    </dd>
                </div>
                <div class="eh-info-row">
                    <dt>Masa ulasan</dt>
                    <dd>{{ $event->review_period_days }} hari</dd>
                </div>
                <div class="eh-info-row">
                    <dt>Ulasan dibuka</dt>
                    <dd>
                        <time datetime="{{ $event->review_opens_at->toAtomString() }}">{{ \App\Support\IndonesianDate::longWithTime($event->review_opens_at) }}</time>
                    </dd>
                </div>
                <div class="eh-info-row">
                    <dt>Ulasan ditutup</dt>
                    <dd>
                        <time datetime="{{ $event->review_closes_at->toAtomString() }}">{{ \App\Support\IndonesianDate::longWithTime($event->review_closes_at) }}</time>
                    </dd>
                </div>
            </dl>
        </div>
    </section>
@endsection
