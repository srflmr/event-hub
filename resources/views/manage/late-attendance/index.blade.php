@extends('layout.default')

@section('title', $event->title.' - Kehadiran susulan - Kelola kegiatan - Event Hub')

@section('content')
    @include('manage.events.partials.header')
    @include('manage.events.partials.tabs', ['active' => 'kehadiran-susulan'])

    @if ($submissions->isEmpty())
        <div class="card">
            <div class="card-body text-center py-5 px-4">
                <i class="bi bi-image fs-2 text-body-secondary" aria-hidden="true"></i>
                <h2 class="h5 mt-3 mb-2">Belum ada pengajuan kehadiran susulan</h2>
                @if ($event->cancelled_at === null)
                    <p class="text-body-secondary mb-0">Batas pengajuan <time datetime="{{ $event->late_attendance_closes_at->toAtomString() }}">{{ \App\Support\IndonesianDate::longWithTime($event->late_attendance_closes_at) }}</time></p>
                @endif
            </div>
        </div>
    @else
        <div class="eh-table-card">
            <table class="table eh-table eh-table-wide-labels">
                <caption class="visually-hidden">Pengajuan kehadiran susulan</caption>
                <thead>
                    <tr>
                        <th scope="col">Nama</th>
                        <th scope="col" class="eh-col-fit">Dikirim</th>
                        <th scope="col" class="eh-col-fit">Bukti</th>
                        <th scope="col" class="eh-col-fit">Status</th>
                        <th scope="col">Aksi atau catatan</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($submissions as $submission)
                        @php($status = \App\Models\LateAttendanceSubmission::statusLabel($submission->status))
                        <tr>
                            <td class="eh-table-title">{{ $submission->registration->user->name }}</td>
                            <td data-label="Dikirim" class="eh-col-fit">
                                <time datetime="{{ $submission->created_at->toAtomString() }}"><span class="eh-date">{{ \App\Support\IndonesianDate::short($submission->created_at) }}</span> <span class="eh-time">{{ \App\Support\IndonesianDate::time($submission->created_at) }}</span></time>
                            </td>
                            <td data-label="Bukti" class="eh-col-fit">
                                <a href="{{ route('manage.events.late-attendance.proof', [$event, $submission]) }}" target="_blank" rel="noopener">Lihat bukti<span class="visually-hidden"> {{ $submission->registration->user->name }} di tab baru</span></a>
                            </td>
                            <td data-label="Status" class="eh-col-fit"><x-status-label :tone="$status['tone']">{{ $status['text'] }}</x-status-label></td>
                            <td data-label="Aksi atau catatan">
                                @if ($submission->status === 'pending' && $event->attendanceEditable())
                                    <div class="eh-table-actions">
                                        <form method="POST" action="{{ route('manage.events.late-attendance.approve', [$event, $submission]) }}">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-primary">Setujui</button>
                                        </form>
                                        <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal"
                                            data-bs-target="#reject-late-{{ $submission->id }}">Tolak</button>
                                    </div>
                                @else
                                    <span class="small text-body-secondary text-break"><x-optional-value :value="$submission->decision_note" /></span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="mt-4">{{ $submissions->onEachSide(1)->links() }}</div>

        @if ($event->attendanceEditable() && $submissions->contains('status', 'pending'))
            @foreach ($submissions->where('status', 'pending') as $submission)
                @include('manage.late-attendance.partials.reject-modal')
            @endforeach
            <p class="small text-body-secondary mt-3 mb-0">Pengajuan bisa diputuskan sampai <time datetime="{{ $event->attendance_closes_at->toAtomString() }}">{{ \App\Support\IndonesianDate::longWithTime($event->attendance_closes_at) }}</time>.</p>
        @endif
    @endif

    @include('manage.events.partials.modals')
@endsection

@section('scripts')
    <script src="{{ asset('js/tabs.js') }}" defer></script>
@endsection
