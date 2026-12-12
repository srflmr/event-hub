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
                    Kode lama tidak berlaku lagi setelah Buat kode baru. Peserta memasukkan kode di Detail kegiatan selama kegiatan berlangsung (<time datetime="{{ $event->starts_at->toAtomString() }}">{{ $event->schedule_label }}</time>). Pengisian kode dibatasi 5 kali per menit.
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

    @include('manage.events.partials.modals')
@endsection
