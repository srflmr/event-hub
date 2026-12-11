{{-- RegistrationService::actionFor() decides the state. --}}
<div class="eh-event-action">
    @switch($action['state'])
        @case('cancelled')
            <div class="alert alert-warning d-flex gap-2" role="status">
                <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                <div>Kegiatan ini dibatalkan oleh penyelenggara. Pendaftar sudah diberi tahu.</div>
            </div>
            @break

        @case('registered')
            <div class="eh-ticket">
                <i class="bi bi-ticket-perforated" aria-hidden="true"></i>
                <div class="eh-ticket-title">Anda terdaftar</div>
                <div class="eh-ticket-text">Kegiatan ini tercatat di <a href="{{ route('my-events.index') }}">Kegiatan saya</a>.</div>
                <span class="eh-stamp">Terdaftar</span>
            </div>
            <button type="button" class="btn btn-outline-danger mt-3" data-bs-toggle="modal" data-bs-target="#cancel-registration-modal">Batalkan pendaftaran</button>
            <p class="text-body-secondary small mt-2 mb-0">Bisa dibatalkan sampai kegiatan dimulai ({{ \App\Support\IndonesianDate::longWithTime($event->starts_at) }}).</p>
            @break

        @case('registered_started')
            <div class="eh-ticket">
                <i class="bi bi-ticket-perforated" aria-hidden="true"></i>
                <div class="eh-ticket-title">Anda terdaftar</div>
                <div class="eh-ticket-text">Kegiatan sudah dimulai, jadi pendaftaran tidak bisa dibatalkan.</div>
                <span class="eh-stamp">Terdaftar</span>
            </div>
            @break

        @case('closed')
            <button type="button" class="btn btn-primary" disabled>Pendaftaran ditutup</button>
            <p class="text-body-secondary small mt-2 mb-0">Batas pendaftaran sudah lewat ({{ \App\Support\IndonesianDate::longWithTime($event->registration_closes_at) }}).</p>
            @break

        @case('guest')
            <a class="btn btn-primary" href="{{ route('login') }}">Masuk untuk mendaftar</a>
            <p class="text-body-secondary small mt-2 mb-0">Pendaftaran membutuhkan akun yang emailnya sudah diverifikasi.</p>
            @break

        @case('not_participant')
            <div class="alert alert-info d-flex gap-2" role="status">
                <i class="bi bi-info-circle-fill" aria-hidden="true"></i>
                <div>Akun penyelenggara dan admin tidak bisa mendaftar kegiatan.</div>
            </div>
            @break

        @case('unverified')
            <div class="alert alert-info d-flex gap-2" role="status">
                <i class="bi bi-envelope-exclamation-fill" aria-hidden="true"></i>
                <div>Verifikasi email Anda dulu untuk mendaftar kegiatan.</div>
            </div>
            <a class="btn btn-outline-primary mt-3" href="{{ route('verification.notice') }}">Verifikasi email</a>
            @break

        @case('not_eligible')
            <div class="alert alert-info d-flex gap-2" role="status">
                <i class="bi bi-info-circle-fill" aria-hidden="true"></i>
                <div>{{ match ($event->audience) {
                    'students' => 'Kegiatan ini khusus mahasiswa.',
                    'campus' => 'Kegiatan ini khusus warga kampus.',
                    default => 'Akun Anda tidak bisa mendaftar kegiatan ini.',
                } }}</div>
            </div>
            <button type="button" class="btn btn-primary mt-3" disabled>Daftar kegiatan</button>
            @break

        @case('full')
            <button type="button" class="btn btn-primary" disabled>Kuota penuh</button>
            <p class="text-body-secondary small mt-2 mb-0">Semua kursi sudah terisi.</p>
            @break

        @case('conflict')
            <div class="alert alert-warning d-flex gap-2" role="status">
                <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                <div>Jadwal kegiatan ini bentrok dengan <a href="{{ route('events.show', $action['conflict']) }}">{{ $action['conflict']->title }}</a> yang sudah Anda daftar.</div>
            </div>
            <button type="button" class="btn btn-primary mt-3" disabled>Daftar kegiatan</button>
            @break

        @case('open')
            <form method="POST" action="{{ route('events.registration.store', $event) }}">
                @csrf
                <button type="submit" class="btn btn-primary">Daftar kegiatan</button>
            </form>
            <p class="text-body-secondary small mt-2 mb-0">Sisa {{ $action['seatsLeft'] }} kursi.</p>
            @break
    @endswitch
</div>
