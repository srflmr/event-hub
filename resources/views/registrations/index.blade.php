@extends('layout.default')

@section('title', 'Kegiatan saya - Event Hub')

@section('content')
    <x-page-header title="Kegiatan saya" subtitle="Pendaftaran dan riwayat kegiatan Anda." />

    <nav class="eh-tabs mb-4" aria-label="Bagian Kegiatan saya">
        <a @class(['active' => $tab === 'terdaftar']) @if ($tab === 'terdaftar') aria-current="page" @endif
            href="{{ route('my-events.index') }}">Terdaftar ({{ $counts['terdaftar'] }})</a>
        <a @class(['active' => $tab === 'antrean']) @if ($tab === 'antrean') aria-current="page" @endif
            href="{{ route('my-events.index', ['tab' => 'antrean']) }}">Antrean ({{ $counts['antrean'] }})</a>
        <a @class(['active' => $tab === 'riwayat']) @if ($tab === 'riwayat') aria-current="page" @endif
            href="{{ route('my-events.index', ['tab' => 'riwayat']) }}">Riwayat ({{ $counts['riwayat'] }})</a>
    </nav>

    @if ($events->isEmpty())
        <div class="card">
            <div class="card-body text-center py-5 px-4">
                <i class="bi bi-calendar-event fs-2 text-body-secondary" aria-hidden="true"></i>
                @if ($tab === 'riwayat')
                    <h2 class="h5 mt-3 mb-2">Belum ada riwayat</h2>
                    <p class="text-body-secondary mb-0">Kegiatan yang sudah selesai atau dibatalkan akan tampil di sini.</p>
                @elseif ($tab === 'antrean')
                    <h2 class="h5 mt-3 mb-2">Belum ada antrean</h2>
                    <p class="text-body-secondary mb-0">Kegiatan yang antreannya Anda ikuti akan tampil di sini.</p>
                @else
                    <h2 class="h5 mt-3 mb-2">Belum ada pendaftaran</h2>
                    <p class="text-body-secondary mb-3">Kegiatan yang Anda daftar akan tampil di sini.</p>
                    <a class="btn btn-primary" href="{{ route('home') }}">Lihat kegiatan</a>
                @endif
            </div>
        </div>
    @else
        <div class="eh-table-card">
            <table class="table eh-table">
                <caption class="visually-hidden">{{ ['terdaftar' => 'Kegiatan yang Anda daftar', 'antrean' => 'Antrean Anda', 'riwayat' => 'Riwayat kegiatan'][$tab] }}</caption>
                <thead>
                    <tr>
                        <th scope="col">Kegiatan</th>
                        <th scope="col" class="eh-col-fit">Waktu</th>
                        <th scope="col" class="eh-col-fit">Status</th>
                        <th scope="col" class="eh-col-fit">Kehadiran</th>
                        @if ($tab === 'riwayat')
                            <th scope="col" class="eh-col-fit">Aksi</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($events as $event)
                        @php
                            $cancelled = $event->cancelled_at !== null;
                        @endphp
                        <tr>
                            <td class="eh-table-title">
                                <a href="{{ route('events.show', $event) }}">{{ $event->title }}</a>
                                <div class="small fw-normal text-body-secondary">{{ $event->organizer->name }}</div>
                            </td>
                            <td data-label="Waktu" class="eh-col-fit">
                                <time datetime="{{ $event->starts_at->toAtomString() }}"><span class="eh-date">{{ \App\Support\IndonesianDate::short($event->starts_at) }}</span> <span class="eh-time">{{ \App\Support\IndonesianDate::time($event->starts_at) }}</span></time>
                            </td>
                            <td data-label="Status" class="eh-col-fit">
                                @if ($cancelled)
                                    <x-status-label tone="warning">Kegiatan dibatalkan</x-status-label>
                                @elseif ($tab === 'antrean')
                                    <x-status-label tone="warning">Antrean nomor {{ $event->waitlist_number }}</x-status-label>
                                @elseif ($event->registration_status !== 'registered')
                                    <x-status-label tone="neutral">Hadir tanpa pendaftaran</x-status-label>
                                @else
                                    <x-status-label tone="success">Terdaftar</x-status-label>
                                @endif
                            </td>
                            <td data-label="Kehadiran" class="eh-col-fit">
                                @if ($cancelled)
                                    –
                                @elseif ($event->attended_at !== null)
                                    <x-status-label tone="success">Hadir</x-status-label>
                                @elseif ($tab !== 'riwayat')
                                    –
                                @elseif ($event->late_status !== null && $event->late_status !== 'approved')
                                    @php($late = \App\Models\LateAttendanceSubmission::statusLabel($event->late_status))
                                    <x-status-label :tone="$late['tone']">{{ $late['text'] }}</x-status-label>
                                @else
                                    <x-status-label tone="neutral">Belum tercatat</x-status-label>
                                @endif
                            </td>
                            @if ($tab === 'riwayat')
                                {{-- Links to the review form on the event detail page or to late attendance; "–" covers cancelled events, attendance that can no longer be submitted and the day before reviews open. --}}
                                <td data-label="Aksi" class="eh-col-fit">
                                    @if (! $cancelled && $event->attended_at === null && $event->late_status !== null)
                                        <a class="btn btn-sm btn-outline-primary" href="{{ route('events.late-attendance.show', $event) }}">Lihat pengajuan</a>
                                    @elseif (! $cancelled && $event->attended_at === null && $event->lateAttendanceOpen())
                                        <a class="btn btn-sm btn-outline-primary" href="{{ route('events.late-attendance.show', $event) }}">Ajukan kehadiran susulan</a>
                                    @elseif ($cancelled || $event->attended_at === null)
                                        <span class="eh-table-empty">–</span>
                                    @elseif ($event->review_id !== null)
                                        <span class="small text-body-secondary">Ulasan terkirim</span>
                                    @elseif ($event->reviewPeriodNotStarted())
                                        <span class="eh-table-empty">–</span>
                                    @elseif ($event->reviewPeriodEnded())
                                        <span class="small text-body-secondary">Masa ulasan berakhir</span>
                                    @else
                                        <div class="eh-table-actions">
                                            {{-- The review form sits higher on the page below 768px, so each width links to its own form --}}
                                            <a class="btn btn-sm btn-outline-primary d-md-none" href="{{ route('events.show', $event) }}#ulasan-atas">Beri ulasan</a>
                                            <a class="btn btn-sm btn-outline-primary d-none d-md-inline-block" href="{{ route('events.show', $event) }}#ulasan">Beri ulasan</a>
                                        </div>
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="mt-4">{{ $events->onEachSide(1)->links() }}</div>
    @endif
@endsection
