{{-- RegistrationService::actionFor() decides the state. --}}
<div class="eh-event-action">
    @switch($action['state'])
        @case('not_approved')
            <x-status-box tone="info" :heading="$event->approval_status === 'pending' ? 'Menunggu persetujuan admin' : 'Belum disetujui'">Peserta belum bisa melihat kegiatan ini.</x-status-box>
            @break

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
            @if ($event->registrationCancellable())
                <button type="button" class="btn btn-outline-danger mt-3" data-bs-toggle="modal" data-bs-target="#cancel-registration-modal">Batalkan pendaftaran</button>
                <p class="text-body-secondary small mt-2 mb-0">Batas pembatalan <time datetime="{{ $event->registration_cancel_until->toAtomString() }}">{{ \App\Support\IndonesianDate::longWithTime($event->registration_cancel_until) }}</time></p>
            @else
                <p class="text-body-secondary small mt-2 mb-0">Batas pembatalan sudah lewat.</p>
            @endif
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
                <p id="attendance-code-help-{{ $placement }}" class="text-body-secondary small mt-2 mb-0">Masukkan kode dari panitia.</p>
            </form>
            @break

        @case('attended')
            <div class="eh-ticket eh-ticket-attended">
                <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
                <div class="eh-ticket-title">Kehadiran tercatat</div>
                <div class="eh-ticket-text">Kehadiran Anda tercatat.</div>
                <span class="eh-stamp">Hadir</span>
            </div>
            @include('events.partials.walk-in-note')
            @break

        @case('review_pending')
            <div class="eh-ticket eh-ticket-attended">
                <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
                <div class="eh-ticket-title">Kehadiran tercatat</div>
                <div class="eh-ticket-text">Ulasan bisa dikirim mulai <time datetime="{{ $event->review_opens_at->toAtomString() }}">{{ \App\Support\IndonesianDate::longWithTime($event->review_opens_at) }}</time>.</div>
                <span class="eh-stamp">Hadir</span>
            </div>
            @include('events.partials.walk-in-note')
            @break

        @case('review_open')
            <div class="eh-ticket eh-ticket-attended">
                <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
                <div class="eh-ticket-title">Kehadiran tercatat</div>
                <div class="eh-ticket-text">Ulasan bisa dikirim sampai <time datetime="{{ $event->review_closes_at->toAtomString() }}">{{ \App\Support\IndonesianDate::longWithTime($event->review_closes_at) }}</time>.</div>
                <span class="eh-stamp">Hadir</span>
            </div>
            @include('events.partials.walk-in-note')
            <form method="POST" action="{{ route('events.review.store', $event) }}" class="eh-review-form mt-3" id="{{ $placement === 'inline' ? 'ulasan' : 'ulasan-atas' }}">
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
            @include('events.partials.walk-in-note')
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
            @include('events.partials.walk-in-note')
            @break

        @case('not_attended')
            <div class="eh-ticket">
                <i class="bi bi-ticket-perforated" aria-hidden="true"></i>
                <div class="eh-ticket-title">Anda terdaftar</div>
                <div class="eh-ticket-text">Kehadiran Anda tidak tercatat.</div>
                <span class="eh-stamp">Terdaftar</span>
            </div>
            @if ($action['lateSubmission'] !== null)
                @php($late = \App\Models\LateAttendanceSubmission::statusLabel($action['lateSubmission']->status))
                <p class="d-flex flex-wrap align-items-center gap-2 mt-3 mb-0">Kehadiran susulan <x-status-label :tone="$late['tone']">{{ $late['text'] }}</x-status-label></p>
                <a class="btn btn-outline-primary mt-3" href="{{ route('events.late-attendance.show', $event) }}">Lihat pengajuan</a>
            @elseif ($event->lateAttendanceOpen())
                <a class="btn btn-primary mt-3" href="{{ route('events.late-attendance.show', $event) }}">Ajukan kehadiran susulan</a>
                <p class="text-body-secondary small mt-2 mb-0">Batas pengajuan <time datetime="{{ $event->late_attendance_closes_at->toAtomString() }}">{{ \App\Support\IndonesianDate::longWithTime($event->late_attendance_closes_at) }}</time></p>
            @endif
            @break

        @case('closed')
            <x-status-box tone="neutral" heading="Pendaftaran ditutup">
                Batas pendaftaran <time datetime="{{ $event->registration_closes_at->toAtomString() }}">{{ \App\Support\IndonesianDate::longWithTime($event->registration_closes_at) }}</time>
            </x-status-box>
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
            <x-status-box tone="info" :heading="$event->audience_refusal" />
            @break

        @case('full')
            <x-status-box tone="neutral" heading="Kuota penuh">{{ $event->waitlist_status === 'closed' ? 'Antrean ditutup.' : '' }}</x-status-box>
            @break

        @case('waitlisted')
            <div class="eh-ticket eh-ticket-waitlisted">
                <i class="bi bi-hourglass-split" aria-hidden="true"></i>
                <div class="eh-ticket-title">Antrean nomor {{ $action['waitlistNumber'] }}</div>
                <div class="eh-ticket-text">Anda otomatis terdaftar jika ada kursi kosong.</div>
                <span class="eh-stamp">Antrean</span>
            </div>
            <button type="button" class="btn btn-outline-danger mt-3" data-bs-toggle="modal" data-bs-target="#leave-waitlist-modal">Tinggalkan antrean</button>
            @break

        @case('waitlist')
            @if ($action['conflicts']->isEmpty())
                <form method="POST" action="{{ route('events.waitlist.store', $event) }}">
                    @csrf
                    <button type="submit" class="btn btn-primary">Ikut antrean</button>
                </form>
            @else
                @include('events.partials.conflict-alert', ['conflicts' => $action['conflicts']])
                <button type="button" class="btn btn-primary mt-3" data-bs-toggle="modal" data-bs-target="#conflict-modal">Ikut antrean</button>
            @endif
            <p class="text-body-secondary small mt-2 mb-0">Anda akan berada di antrean nomor {{ $action['waitlistNumber'] }}.</p>
            @break

        @case('conflict')
            @include('events.partials.conflict-alert', ['conflicts' => $action['conflicts']])
            <button type="button" class="btn btn-primary mt-3" data-bs-toggle="modal" data-bs-target="#conflict-modal">Daftar kegiatan</button>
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
