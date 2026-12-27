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
                    Peserta memasukkan kode di Detail kegiatan selama kegiatan berlangsung (<time datetime="{{ $event->starts_at->toAtomString() }}">{{ $event->schedule_label }}</time>).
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

    <div id="record-attendance" class="mt-4">
        @if (session('recorded'))
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                {{ session('recorded') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
            </div>
        @endif

        @can('changeAttendance', $event)
            @include('manage.attendance.partials.record')
        @endcan
    </div>

    <h2 class="h5 mt-4 mb-3">Daftar hadir ({{ $attendees->total() }})</h2>

    @if ($attendees->isEmpty())
        <div class="card">
            <div class="card-body text-center py-5 px-4">
                <i class="bi bi-person-check fs-2 text-body-secondary" aria-hidden="true"></i>
                <h3 class="h5 mt-3 mb-2">Belum ada peserta yang tercatat hadir</h3>
                <p class="text-body-secondary mb-0">Peserta yang tercatat hadir akan tampil di sini.</p>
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
                        <th scope="col" class="eh-col-fit">Dicatat oleh</th>
                        <th scope="col" class="eh-col-fit">Waktu</th>
                        <th scope="col" class="eh-col-fit">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($attendees as $attendance)
                        <tr>
                            <td>
                                <div class="eh-table-title">{{ $attendance->attendee_name }}</div>
                                @if (! $attendance->is_registered)
                                    <x-status-label tone="neutral">Tanpa pendaftaran</x-status-label>
                                @endif
                                <div class="small text-body-secondary">
                                    @if ($attendance->user !== null)
                                        <x-email-address :address="$attendance->user->email" />
                                    @else
                                        Tanpa akun{{ $attendance->institution !== null ? ', '.$attendance->institution : '' }}
                                    @endif
                                </div>
                            </td>
                            <td data-label="Jenis" class="eh-col-fit">{{ $attendance->attendee_type_label ?? '–' }}</td>
                            <td data-label="Cara tercatat" class="eh-col-fit">{{ $attendance->source_label }}</td>
                            <td data-label="Dicatat oleh" class="eh-col-fit">{{ $attendance->recorder?->name ?? '–' }}</td>
                            <td data-label="Waktu" class="eh-col-fit">
                                <time datetime="{{ $attendance->attended_at->toAtomString() }}"><span class="eh-date">{{ \App\Support\IndonesianDate::short($attendance->attended_at) }}</span> <span class="eh-time">{{ \App\Support\IndonesianDate::time($attendance->attended_at) }}</span></time>
                            </td>
                            <td data-label="Aksi" class="eh-col-fit">
                                @cannot('changeAttendance', $event)
                                    <span class="eh-table-empty">–</span>
                                @elseif ($attendance->review_exists && auth()->user()->role !== 'admin')
                                    <span class="small text-body-secondary">Sudah mengulas. Hubungi admin.</span>
                                @else
                                    <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal"
                                        data-bs-target="#cancel-attendance-{{ $attendance->id }}">{{ $attendance->is_registered ? 'Batalkan kehadiran' : 'Hapus' }}</button>
                                @endcannot
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="mt-4">{{ $attendees->onEachSide(1)->links() }}</div>

        @can('changeAttendance', $event)
            @foreach ($attendees as $attendance)
                @include('manage.attendance.partials.cancel-modal')
            @endforeach
        @endcan
    @endif

    @if ($event->approved_at !== null && $event->cancelled_at === null)
        <p class="small text-body-secondary mt-3 mb-0">
            @if (! $event->attendanceOpened())
                Kehadiran bisa dicatat mulai <time datetime="{{ $event->attendance_opens_at->toAtomString() }}">{{ \App\Support\IndonesianDate::longWithTime($event->attendance_opens_at) }}</time>.
            @else
                {{ $event->attendanceEditable() ? 'Data kehadiran bisa diubah sampai' : 'Data kehadiran tidak bisa diubah lagi sejak' }} <time datetime="{{ $event->attendance_closes_at->toAtomString() }}">{{ \App\Support\IndonesianDate::longWithTime($event->attendance_closes_at) }}</time>.
            @endif
        </p>
    @endif

    @include('manage.events.partials.modals')
@endsection

@section('scripts')
    <script src="{{ asset('js/tabs.js') }}" defer></script>
@endsection
