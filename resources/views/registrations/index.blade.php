@extends('layout.default')

@section('title', 'Kegiatan saya - Event Hub')

@section('content')
    <x-page-header title="Kegiatan saya" subtitle="Pendaftaran dan riwayat kegiatan Anda." />

    <nav class="eh-tabs mb-4" aria-label="Bagian Kegiatan saya">
        <a @class(['active' => $tab === 'terdaftar']) @if ($tab === 'terdaftar') aria-current="page" @endif
            href="{{ route('my-events.index') }}">Terdaftar ({{ $counts['terdaftar'] }})</a>
        <a @class(['active' => $tab === 'riwayat']) @if ($tab === 'riwayat') aria-current="page" @endif
            href="{{ route('my-events.index', ['tab' => 'riwayat']) }}">Riwayat ({{ $counts['riwayat'] }})</a>
    </nav>

    @if ($registrations->isEmpty())
        <div class="card">
            <div class="card-body text-center py-5 px-4">
                <i class="bi bi-calendar-event fs-2 text-body-secondary" aria-hidden="true"></i>
                @if ($tab === 'riwayat')
                    <h2 class="h5 mt-3 mb-2">Belum ada riwayat</h2>
                    <p class="text-body-secondary mb-0">Kegiatan yang sudah selesai atau dibatalkan akan tampil di sini.</p>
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
                <caption class="visually-hidden">{{ $tab === 'riwayat' ? 'Riwayat kegiatan' : 'Kegiatan yang Anda daftar' }}</caption>
                <thead>
                    <tr>
                        <th scope="col">Kegiatan</th>
                        <th scope="col" class="eh-col-fit">Waktu</th>
                        <th scope="col" class="eh-col-fit">Status</th>
                        <th scope="col" class="eh-col-fit">Kehadiran</th>
                        <th scope="col" class="eh-col-fit">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($registrations as $registration)
                        @php
                            $event = $registration->event;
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
                                    <x-status-label tone="peringatan">Kegiatan dibatalkan</x-status-label>
                                @else
                                    <x-status-label tone="sukses">Terdaftar</x-status-label>
                                @endif
                            </td>
                            <td data-label="Kehadiran" class="eh-col-fit">
                                @if ($cancelled)
                                    –
                                @elseif ($registration->attended_at !== null)
                                    <x-status-label tone="sukses">Hadir</x-status-label>
                                @elseif ($tab === 'terdaftar')
                                    –
                                @else
                                    <x-status-label tone="netral">Belum tercatat</x-status-label>
                                @endif
                            </td>
                            @if ($tab === 'terdaftar')
                                <td class="eh-col-fit">
                                    @if ($event->hasStarted())
                                        <span class="eh-table-empty">–</span>
                                    @else
                                        <div class="eh-table-actions">
                                            <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#cancel-registration-{{ $registration->id }}">Batalkan pendaftaran</button>
                                        </div>
                                    @endif
                                </td>
                            @else
                                {{-- Links to the review form on the event detail page; "–" covers cancelled events, missing attendance and the day before reviews open. --}}
                                <td data-label="Aksi" class="eh-col-fit">
                                    @if ($cancelled || $registration->attended_at === null)
                                        <span class="eh-table-empty">–</span>
                                    @elseif ($registration->review !== null)
                                        <span class="small text-body-secondary">Ulasan terkirim</span>
                                    @elseif ($event->reviewPeriodNotStarted())
                                        <span class="eh-table-empty">–</span>
                                    @elseif ($event->reviewPeriodEnded())
                                        <span class="small text-body-secondary">Masa ulasan berakhir</span>
                                    @else
                                        <div class="eh-table-actions">
                                            <a class="btn btn-sm btn-outline-primary" href="{{ route('events.show', $event) }}#ulasan">Beri ulasan</a>
                                        </div>
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="mt-4">{{ $registrations->onEachSide(1)->links() }}</div>

        @if ($tab === 'terdaftar')
            @foreach ($registrations as $registration)
                @unless ($registration->event->hasStarted())
                    @include('registrations.partials.cancel-modal', ['id' => 'cancel-registration-'.$registration->id, 'event' => $registration->event])
                @endunless
            @endforeach
        @endif
    @endif
@endsection
