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
                <li class="breadcrumb-item"><a href="{{ route('manage.events.index') }}">{{ auth()->user()->eventListTitle() }}</a></li>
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
        <div class="d-flex flex-wrap gap-2">
            @can('update', $event)
                <a class="btn btn-outline-primary" href="{{ route('manage.events.edit', $event) }}"><i class="bi bi-pencil" aria-hidden="true"></i> Ubah</a>
            @else
                <button type="button" class="btn btn-outline-primary" disabled><i class="bi bi-pencil" aria-hidden="true"></i> Ubah</button>
            @endcan
            @can('cancel', $event)
                <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#cancel-event-modal">Batalkan kegiatan</button>
            @else
                <button type="button" class="btn btn-outline-danger" disabled>Batalkan kegiatan</button>
            @endcan
            @can('delete', $event)
                <button type="button" class="btn btn-danger" data-bs-toggle="modal" data-bs-target="#delete-event-modal"><i class="bi bi-trash" aria-hidden="true"></i> Hapus</button>
            @else
                <button type="button" class="btn btn-danger" disabled><i class="bi bi-trash" aria-hidden="true"></i> Hapus</button>
            @endcan
        </div>
    </div>

    @if ($notice)
        <div class="alert alert-warning d-flex gap-2 mb-4" role="status">
            <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
            <div>{{ $notice }}</div>
        </div>
    @endif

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

    <div class="row g-4 align-items-start">
        <div class="col-lg-8">
            <div class="d-flex flex-column gap-4">
                <section class="card" aria-labelledby="event-detail-title">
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

                <section class="card" aria-labelledby="event-description-title">
                    <div class="card-body p-4">
                        <h2 id="event-description-title" class="h5 mb-3">Deskripsi</h2>
                        <p @class(['eh-text-lines', 'mb-0' => ! $event->requirements])>{!! nl2br(e($event->description)) !!}</p>
                        @if ($event->requirements)
                            <h3 class="h6 fw-semibold mb-2">Syarat peserta</h3>
                            <p class="eh-text-lines mb-0">{!! nl2br(e($event->requirements)) !!}</p>
                        @endif
                    </div>
                </section>
            </div>
        </div>

        <div class="col-lg-4">
            <section class="card" aria-labelledby="event-poster-title">
                <div class="card-body p-4">
                    <h2 id="event-poster-title" class="h5 mb-3">Poster</h2>
                    @if ($event->poster)
                        <img src="{{ Storage::url($event->poster) }}" alt="Poster {{ $event->title }}" width="400" height="500"
                            class="eh-poster-full">
                    @else
                        <p class="text-body-secondary mb-0">Kegiatan ini belum punya poster.</p>
                    @endif
                </div>
            </section>
        </div>
    </div>

    @can('cancel', $event)
        <div class="modal fade eh-modal" id="cancel-event-modal" tabindex="-1" aria-labelledby="cancel-event-modal-title" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h2 id="cancel-event-modal-title" class="modal-title h5">Batalkan kegiatan?</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                    </div>
                    <div class="modal-body">
                        {{ $event->title }} akan ditandai dibatalkan dan pendaftarannya ditutup. Pendaftar dan antrean akan
                        diberi tahu lewat email. Pembatalan tidak bisa ditarik.
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-primary" data-bs-dismiss="modal">Kembali</button>
                        <form method="POST" action="{{ route('manage.events.cancel', $event) }}">
                            @csrf
                            <button type="submit" class="btn btn-danger">Batalkan kegiatan</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    @endcan

    @can('delete', $event)
        <div class="modal fade eh-modal" id="delete-event-modal" tabindex="-1" aria-labelledby="delete-event-modal-title" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h2 id="delete-event-modal-title" class="modal-title h5">Hapus kegiatan?</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                    </div>
                    <div class="modal-body">
                        {{ $event->title }} dan posternya akan dihapus permanen.
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-primary" data-bs-dismiss="modal">Kembali</button>
                        <form method="POST" action="{{ route('manage.events.destroy', $event) }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-danger">Hapus kegiatan</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    @endcan
@endsection
