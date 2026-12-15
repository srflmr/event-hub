@extends('layout.default')

@section('title', $event->title.' - Kehadiran - Kelola kegiatan - Event Hub')

@section('content')
    @include('manage.events.partials.header')
    @include('manage.events.partials.tabs', ['active' => 'kehadiran'])

    <section class="card" aria-labelledby="attendance-code-title">
        <div class="card-body p-4">
            <h2 id="attendance-code-title" class="h5 mb-3">Kode hadir</h2>

            <div class="eh-attendance-code-row">
                @if ($event->attendance_code_display !== null)
                    <p class="eh-attendance-code mb-0">{{ $event->attendance_code_display }}</p>
                @else
                    <p class="text-body-secondary mb-0">Belum ada kode hadir.</p>
                @endif

                @can('regenerateAttendanceCode', $event)
                    <form method="POST" action="{{ route('manage.events.attendance-code', $event) }}">
                        @csrf
                        <button type="submit" class="btn btn-outline-primary btn-sm">
                            {{ $event->attendance_code_display !== null ? 'Buat kode baru' : 'Buat kode' }}
                        </button>
                    </form>
                @endcan
            </div>

            @can('regenerateAttendanceCode', $event)
                <p class="small text-body-secondary mt-3 mb-0">
                    @if ($event->attendance_code_display !== null)
                        Kode lama tidak berlaku lagi setelah Buat kode baru.
                    @endif
                    Peserta memasukkan kode di Detail kegiatan selama kegiatan berlangsung (<time datetime="{{ $event->starts_at->toAtomString() }}">{{ $event->schedule_label }}</time>). Pengisian kode dibatasi 5 kali per menit.
                </p>
            @else
                <p class="small text-body-secondary mt-3 mb-0">
                    {{ $event->status === 'cancelled'
                        ? 'Kegiatan dibatalkan, jadi kode hadir tidak bisa dibuat atau diganti.'
                        : 'Kegiatan sudah selesai, jadi kode hadir tidak bisa dibuat atau diganti.' }}
                </p>
            @endcan
        </div>
    </section>

    <h2 class="h5 mt-4 mb-3">Daftar hadir ({{ $attendees->total() }})</h2>

    @if ($attendees->isEmpty())
        <div class="card">
            <div class="card-body text-center py-5 px-4">
                <i class="bi bi-person-check fs-2 text-body-secondary" aria-hidden="true"></i>
                <h3 class="h5 mt-3 mb-2">Belum ada peserta yang tercatat hadir</h3>
                <p class="text-body-secondary mb-0">Peserta yang memasukkan kode hadir akan tampil di sini.</p>
            </div>
        </div>
    @else
        <div class="eh-table-card">
            <table class="table eh-table eh-table-wide-labels">
                <caption class="visually-hidden">Daftar hadir</caption>
                <thead>
                    <tr>
                        <th scope="col">Nama</th>
                        <th scope="col" class="eh-col-fit">Jenis</th>
                        <th scope="col" class="eh-col-fit">Cara tercatat</th>
                        <th scope="col" class="eh-col-fit">Waktu</th>
                        <th scope="col" class="eh-col-fit">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($attendees as $registration)
                        @php
                            $user = $registration->user;
                        @endphp
                        <tr>
                            <td class="eh-table-title">{{ $user->name }}</td>
                            <td data-label="Jenis" class="eh-col-fit">{{ $user->participant_type_label }}</td>
                            <td data-label="Cara tercatat" class="eh-col-fit">Kode hadir</td>
                            <td data-label="Waktu" class="eh-col-fit">
                                <time datetime="{{ $registration->attended_at->toAtomString() }}"><span class="eh-date">{{ \App\Support\IndonesianDate::short($registration->attended_at) }}</span> <span class="eh-time">{{ \App\Support\IndonesianDate::time($registration->attended_at) }}</span></time>
                            </td>
                            <td data-label="Aksi" class="eh-col-fit">
                                @can('cancelAttendance', $event)
                                    <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal"
                                        data-bs-target="#cancel-attendance-{{ $registration->id }}">Batalkan</button>
                                @else
                                    <span class="eh-table-empty">–</span>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="mt-4">{{ $attendees->onEachSide(1)->links() }}</div>

        @can('cancelAttendance', $event)
            @foreach ($attendees as $registration)
                @include('manage.attendance.partials.cancel-modal', ['event' => $event, 'registration' => $registration])
            @endforeach
        @endcan
    @endif

    @if ($event->hasStarted() && $event->cancelled_at === null)
        @php
            $cancelDeadline = $event->ends_at->copy()->addDay();
        @endphp
        <p class="small text-body-secondary mt-3 mb-0">
            Tanda hadir bisa dibatalkan sampai 24 jam setelah kegiatan selesai (<time datetime="{{ $cancelDeadline->toAtomString() }}">{{ \App\Support\IndonesianDate::longWithTime($cancelDeadline) }}</time>).
        </p>
    @endif

    @include('manage.events.partials.modals')
@endsection

@section('scripts')
    <script src="{{ asset('js/tabs.js') }}" defer></script>
@endsection
