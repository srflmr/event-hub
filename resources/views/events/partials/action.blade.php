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

        @case('attendance_open')
            <div class="eh-ticket">
                <i class="bi bi-ticket-perforated" aria-hidden="true"></i>
                <div class="eh-ticket-title">Anda terdaftar</div>
                <div class="eh-ticket-text">Kode hadir dibacakan panitia saat kegiatan.</div>
                <span class="eh-stamp">Terdaftar</span>
            </div>
            <form method="POST" action="{{ route('events.attendance.store', $event) }}" class="eh-attendance-form mt-3">
                @csrf
                <h3 class="h6 fw-semibold mb-2">Kode hadir</h3>
                <x-form.label for="attendance-code-{{ $placement }}">Kode dari panitia</x-form.label>
                <div class="eh-attendance-form-row">
                    <x-form.input name="code" id="attendance-code-{{ $placement }}" maxlength="20" autocomplete="off"
                        autocapitalize="characters" spellcheck="false" placeholder="Contoh: K7Q-2PX"
                        aria-describedby="attendance-code-help-{{ $placement }}" />
                    <button type="submit" class="btn btn-primary">Kirim kode</button>
                </div>
                <x-form.error name="code" class="d-block" />
                <p id="attendance-code-help-{{ $placement }}" class="text-body-secondary small mt-2 mb-0">Hanya aktif selama jam kegiatan, untuk peserta terdaftar. Dibatasi 5 kali per menit.</p>
            </form>
            @break

        @case('attended')
            <div class="eh-ticket eh-ticket-attended">
                <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
                <div class="eh-ticket-title">Kehadiran tercatat</div>
                <div class="eh-ticket-text">Kehadiran Anda tercatat.</div>
                <span class="eh-stamp">Hadir</span>
            </div>
            @break

        @case('review_pending')
            <div class="eh-ticket eh-ticket-attended">
                <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
                <div class="eh-ticket-title">Kehadiran tercatat</div>
                <div class="eh-ticket-text">Ulasan bisa dikirim mulai <time datetime="{{ $event->review_opens_at->toAtomString() }}">{{ \App\Support\IndonesianDate::longWithTime($event->review_opens_at) }}</time>.</div>
                <span class="eh-stamp">Hadir</span>
            </div>
            @break

        @case('review_open')
            <div class="eh-ticket eh-ticket-attended">
                <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
                <div class="eh-ticket-title">Kehadiran tercatat</div>
                <div class="eh-ticket-text">Ulasan bisa dikirim sampai <time datetime="{{ $event->review_closes_at->toAtomString() }}">{{ \App\Support\IndonesianDate::longWithTime($event->review_closes_at) }}</time>.</div>
                <span class="eh-stamp">Hadir</span>
            </div>
            <form method="POST" action="{{ route('events.review.store', $event) }}" class="eh-review-form mt-3" @if ($placement === 'inline') id="ulasan" @endif>
                @csrf
                <h3 class="h6 fw-semibold mb-2">Beri ulasan</h3>
                <fieldset class="mb-3">
                    <legend class="visually-hidden">Rating</legend>
                    <div class="eh-rating-input">
                        @for ($i = 1; $i <= 5; $i++)
                            <input type="radio" class="visually-hidden" name="rating" value="{{ $i }}"
                                id="review-rating-{{ $placement }}-{{ $i }}" @checked((int) old('rating') === $i) required>
                            <label for="review-rating-{{ $placement }}-{{ $i }}">
                                <i class="bi bi-star" aria-hidden="true"></i><i class="bi bi-star-fill" aria-hidden="true"></i>
                                <span class="visually-hidden">{{ $i }} bintang</span>
                            </label>
                        @endfor
                    </div>
                    <x-form.error name="rating" class="d-block" />
                </fieldset>
                <x-form.label for="review-comment-{{ $placement }}">Komentar (opsional)</x-form.label>
                <textarea id="review-comment-{{ $placement }}" name="comment" rows="3" maxlength="1000"
                    placeholder="Tulis tanggapan Anda tentang kegiatan ini" aria-describedby="review-help-{{ $placement }}"
                    @class(['form-control', 'is-invalid' => $errors->has('comment')])>{{ old('comment') }}</textarea>
                <x-form.error name="comment" />
                <button type="submit" class="btn btn-primary mt-3">Kirim ulasan</button>
                <p id="review-help-{{ $placement }}" class="text-body-secondary small mt-2 mb-0">Ulasan anonim, sekali per pendaftaran, dan tidak bisa diubah. Pengiriman ulasan dibatasi 10 kali per menit.</p>
            </form>
            @break

        @case('reviewed')
            <div class="eh-ticket eh-ticket-attended">
                <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
                <div class="eh-ticket-title">Kehadiran tercatat</div>
                <div class="eh-ticket-text">Anda tercatat hadir di kegiatan ini.</div>
                <span class="eh-stamp">Hadir</span>
            </div>
            <div class="alert alert-success d-flex gap-2 mt-3 mb-0" role="status">
                <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
                <div>Terima kasih, ulasan Anda sudah tersimpan.</div>
            </div>
            @break

        @case('review_closed')
            <div class="eh-ticket eh-ticket-attended">
                <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
                <div class="eh-ticket-title">Kehadiran tercatat</div>
                <div class="eh-ticket-text">Masa ulasan sudah berakhir.</div>
                <span class="eh-stamp">Hadir</span>
            </div>
            @break

        @case('not_attended')
            <div class="eh-ticket">
                <i class="bi bi-ticket-perforated" aria-hidden="true"></i>
                <div class="eh-ticket-title">Anda terdaftar</div>
                <div class="eh-ticket-text">Kehadiran Anda tidak tercatat.</div>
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
