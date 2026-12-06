{{-- The first matching state wins. The Daftar kegiatan button comes with the registration feature. --}}
<div class="eh-event-action">
    @if ($event->status === 'cancelled')
        <div class="alert alert-warning d-flex gap-2" role="status">
            <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
            <div>Kegiatan ini dibatalkan oleh penyelenggara. Pendaftar sudah diberi tahu.</div>
        </div>
    @elseif (! $event->registrationOpen())
        <button type="button" class="btn btn-primary" disabled>Pendaftaran ditutup</button>
        <p class="text-body-secondary small mt-2 mb-0">Batas pendaftaran sudah lewat ({{ \App\Support\IndonesianDate::longWithTime($event->registration_closes_at) }}).</p>
    @elseif (auth()->guest())
        <a class="btn btn-primary" href="{{ route('login') }}">Masuk untuk mendaftar</a>
        <p class="text-body-secondary small mt-2 mb-0">Pendaftaran membutuhkan akun yang emailnya sudah diverifikasi.</p>
    @elseif (auth()->user()->role !== 'participant')
        <div class="alert alert-info d-flex gap-2" role="status">
            <i class="bi bi-info-circle-fill" aria-hidden="true"></i>
            <div>Akun penyelenggara dan admin tidak bisa mendaftar kegiatan.</div>
        </div>
    @else
        @php
            $seatsLeft = max(0, $event->quota - $event->registered_count);
        @endphp
        <p class="text-body-secondary small mb-0">{{ $seatsLeft > 0 ? 'Sisa '.$seatsLeft.' kursi.' : 'Kuota penuh.' }}</p>
    @endif
</div>
