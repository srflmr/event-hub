@extends('layout.default')

@php
    $isEdit = $event->exists;
    // A team member creates events for one organizer, so the form and its links keep it
    $forTeam = ! $isEdit && ! $owner->is(auth()->user());
    // Admins publish at once. Others submit, except while the event itself still waits for an admin.
    $isAdmin = auth()->user()->role === 'admin';
    [$submitLabel, $submitNote] = match (true) {
        $isAdmin && $isEdit => ['Simpan perubahan', 'Perubahan langsung berlaku.'],
        $isAdmin => ['Simpan kegiatan', 'Kegiatan langsung tampil untuk peserta.'],
        ! $isEdit => ['Ajukan kegiatan', 'Kegiatan tampil untuk peserta setelah disetujui admin.'],
        $event->approval_status === 'approved' => ['Ajukan perubahan', 'Perubahan tampil ke peserta setelah disetujui admin.'],
        $event->approval_status === 'pending' => ['Simpan perubahan', 'Kegiatan tampil untuk peserta setelah disetujui admin.'],
        default => ['Ajukan kembali', 'Kegiatan tampil untuk peserta setelah disetujui admin.'],
    };
    $listParameters = $isEdit ? auth()->user()->eventListParameters($event) : ($forTeam ? ['organizer' => $owner->id] : []);
@endphp

@section('title', ($isEdit ? 'Ubah kegiatan' : 'Buat kegiatan').' - Event Hub')

@section('content')
    @can('viewAny', \App\Models\Event::class)
        <nav aria-label="Jejak halaman" class="mb-3">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ route('manage.events.index', $listParameters) }}">{{ auth()->user()->eventListTitle() }}</a></li>
                @if ($isEdit)
                    <li class="breadcrumb-item"><a href="{{ route('manage.events.show', $event) }}">{{ $event->title }}</a></li>
                @endif
                <li class="breadcrumb-item active" aria-current="page">{{ $isEdit ? 'Ubah kegiatan' : 'Buat kegiatan' }}</li>
            </ol>
        </nav>
    @endcan

    <x-page-header :title="$isEdit ? 'Ubah kegiatan' : 'Buat kegiatan'" :subtitle="($forTeam ? 'Akun penyelenggara: '.$owner->name.'. ' : '').'Kolom bertanda * wajib diisi.'" />

    <form method="POST" action="{{ $isEdit ? route('manage.events.update', $event) : route('manage.events.store') }}"
        enctype="multipart/form-data">
        @csrf
        @if ($isEdit)
            @method('PUT')
        @elseif ($forTeam)
            <input type="hidden" name="organizer" value="{{ $owner->id }}">
        @endif

        @if ($isEdit && $event->approval_status === 'rejected')
            <div class="alert alert-danger d-flex gap-2" role="status">
                <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                <div>Catatan admin: {{ $event->publicationSubmission->admin_note }}</div>
            </div>
        @endif

        @if ($waitingChanges > 0)
            <div class="alert alert-info d-flex gap-2" role="status">
                <i class="bi bi-info-circle-fill" aria-hidden="true"></i>
                <div>{{ $waitingChanges }} pengajuan perubahan sedang menunggu persetujuan. Isian yang Anda ubah akan dihapus dari pengajuan itu.</div>
            </div>
        @endif

        @if ($errors->any())
            <div class="alert alert-danger d-flex gap-2" role="alert">
                <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                <div>{{ str_starts_with($submitLabel, 'Ajukan') ? 'Belum diajukan' : 'Belum disimpan' }}. Periksa kembali isian yang ditandai.</div>
            </div>
        @endif

        <div class="row g-4">
            <div class="col-lg-8">
                <div class="d-flex flex-column gap-4">
                    <section class="card" aria-labelledby="section-main">
                        <div class="card-body p-4">
                            <h2 id="section-main" class="h5 mb-3">Informasi utama</h2>

                            <x-form.group>
                                <x-form.label for="title">Judul <span aria-hidden="true">*</span></x-form.label>
                                <x-form.input name="title" :value="$event->title" maxlength="255" required
                                    placeholder="Contoh: Workshop Laravel untuk Pemula" aria-describedby="title-help" />
                                <div id="title-help" class="form-text">Maksimal 255 karakter.</div>
                                <x-form.error name="title" />
                            </x-form.group>

                            <fieldset class="mb-3">
                                <legend class="form-label">Kategori <span aria-hidden="true">*</span></legend>
                                <div class="d-flex flex-wrap column-gap-4 row-gap-2">
                                    @foreach (['seminar' => 'Seminar', 'workshop' => 'Workshop', 'competition' => 'Kompetisi', 'other' => 'Kegiatan lainnya'] as $value => $label)
                                        <div class="form-check mb-0">
                                            <input type="radio" id="category_{{ $value }}" name="category" value="{{ $value }}" required
                                                @class(['form-check-input', 'is-invalid' => $errors->has('category')])
                                                @checked(old('category', $event->category) === $value)>
                                            <label class="form-check-label" for="category_{{ $value }}">{{ $label }}</label>
                                        </div>
                                    @endforeach
                                </div>
                                <x-form.error name="category" class="d-block" />
                            </fieldset>

                            <x-form.group>
                                <x-form.label for="description">Deskripsi <span aria-hidden="true">*</span></x-form.label>
                                <textarea id="description" name="description" rows="4" maxlength="5000" required aria-describedby="description-help"
                                    placeholder="Jelaskan isi dan tujuan kegiatan"
                                    @class(['form-control', 'is-invalid' => $errors->has('description')])>{{ old('description', $event->description) }}</textarea>
                                <div id="description-help" class="form-text">Maksimal 5.000 karakter.</div>
                                <x-form.error name="description" />
                            </x-form.group>

                            <x-form.group margin="mb-0">
                                <x-form.label for="requirements">Syarat peserta (opsional)</x-form.label>
                                <textarea id="requirements" name="requirements" rows="3" maxlength="2000" aria-describedby="requirements-help"
                                    placeholder="Contoh: membawa laptop"
                                    @class(['form-control', 'is-invalid' => $errors->has('requirements')])>{{ old('requirements', $event->requirements) }}</textarea>
                                <div id="requirements-help" class="form-text">Maksimal 2.000 karakter.</div>
                                <x-form.error name="requirements" />
                            </x-form.group>
                        </div>
                    </section>

                    <section class="card" aria-labelledby="section-time">
                        <div class="card-body p-4">
                            <h2 id="section-time" class="h5 mb-3">Waktu dan tempat</h2>

                            <div class="row g-3 mb-3">
                                <div class="col-sm-6">
                                    <x-form.label for="starts_at">Mulai <span aria-hidden="true">*</span></x-form.label>
                                    <x-form.input name="starts_at" type="datetime-local" :value="$event->starts_at?->format('Y-m-d\TH:i')" required />
                                    <x-form.error name="starts_at" />
                                </div>
                                <div class="col-sm-6">
                                    <x-form.label for="ends_at">Selesai <span aria-hidden="true">*</span></x-form.label>
                                    <x-form.input name="ends_at" type="datetime-local" :value="$event->ends_at?->format('Y-m-d\TH:i')" required />
                                    <x-form.error name="ends_at" />
                                </div>
                            </div>

                            <x-form.group>
                                <x-form.label for="registration_closes_at">Batas pendaftaran <span aria-hidden="true">*</span></x-form.label>
                                <x-form.input name="registration_closes_at" type="datetime-local"
                                    :value="$event->registration_closes_at?->format('Y-m-d\TH:i')" required
                                    aria-describedby="registration_closes_at-help" />
                                <div id="registration_closes_at-help" class="form-text">Tidak boleh melewati waktu mulai.</div>
                                <x-form.error name="registration_closes_at" />
                            </x-form.group>

                            <fieldset class="mb-3">
                                <legend class="form-label">Bentuk kegiatan <span aria-hidden="true">*</span></legend>
                                <div class="d-flex flex-wrap column-gap-4 row-gap-2">
                                    @foreach (['offline' => 'Onsite', 'online' => 'Online', 'hybrid' => 'Hybrid'] as $value => $label)
                                        <div class="form-check mb-0">
                                            <input type="radio" id="format_{{ $value }}" name="format" value="{{ $value }}" required
                                                @class(['form-check-input', 'is-invalid' => $errors->has('format')])
                                                @checked(old('format', $event->format) === $value)>
                                            <label class="form-check-label" for="format_{{ $value }}">{{ $label }}</label>
                                        </div>
                                    @endforeach
                                </div>
                                <x-form.error name="format" class="d-block" />
                            </fieldset>

                            <div class="row g-3">
                                <div class="col-sm-6">
                                    <x-form.label for="location">Lokasi</x-form.label>
                                    <x-form.input name="location" :value="$event->location" maxlength="200"
                                        placeholder="Contoh: Lab Komputer 3, Gedung B" aria-describedby="location-help" />
                                    <div id="location-help" class="form-text">Wajib untuk Onsite dan Hybrid.</div>
                                    <x-form.error name="location" />
                                </div>
                                <div class="col-sm-6">
                                    <x-form.label for="online_url">Tautan online</x-form.label>
                                    <x-form.input name="online_url" type="url" :value="$event->online_url" maxlength="500"
                                        placeholder="https://" aria-describedby="online_url-help" />
                                    <div id="online_url-help" class="form-text">Wajib untuk Online dan Hybrid. Hanya tautan https.</div>
                                    <x-form.error name="online_url" />
                                </div>
                            </div>

                            <p class="form-text mt-3 mb-0">Tautan online hanya terlihat oleh pendaftar.</p>
                        </div>
                    </section>

                    <section class="card" aria-labelledby="section-audience">
                        <div class="card-body p-4">
                            <h2 id="section-audience" class="h5 mb-3">Peserta</h2>

                            <x-form.group class="d-flex flex-wrap flex-sm-nowrap column-gap-4 row-gap-2">
                                <div class="eh-field-narrow w-100">
                                    <x-form.label for="quota">Kuota <span aria-hidden="true">*</span></x-form.label>
                                    <x-form.input name="quota" type="number" :value="$event->quota" :min="max(1, $registeredCount)" max="1000" required
                                        :aria-describedby="$registeredCount > 0 ? 'quota-help' : null" />
                                    @if ($registeredCount > 0)
                                        <div id="quota-help" class="form-text">Tidak boleh kurang dari jumlah pendaftar ({{ $registeredCount }}).</div>
                                    @endif
                                    <x-form.error name="quota" />
                                </div>
                                {{-- An approved event sets its waitlist in Ringkasan --}}
                                @if ($event->approved_at === null)
                                    <div class="form-check mb-0 mt-sm-4 pt-sm-3">
                                        <input type="checkbox" id="waitlist" name="waitlist" value="1" class="form-check-input"
                                            @checked(session()->hasOldInput() ? old('waitlist') : $event->waitlist_status === 'open')>
                                        <label class="form-check-label" for="waitlist">Aktifkan antrean saat kuota penuh</label>
                                    </div>
                                @endif
                            </x-form.group>

                            <fieldset class="mb-0" @if (count($audiences) < count(\App\Models\Event::AUDIENCES)) aria-describedby="audience-help" @endif>
                                <legend class="form-label">Terbuka untuk <span aria-hidden="true">*</span></legend>
                                <div class="d-flex flex-wrap column-gap-4 row-gap-2">
                                    @foreach (\App\Models\Event::AUDIENCES as $value => $label)
                                        <div class="form-check mb-0">
                                            <input type="radio" id="audience_{{ $value }}" name="audience" value="{{ $value }}" required
                                                @class(['form-check-input', 'is-invalid' => $errors->has('audience')])
                                                @checked((in_array(old('audience'), $audiences, true) ? old('audience') : $event->audience) === $value)
                                                @disabled(! in_array($value, $audiences, true))>
                                            <label class="form-check-label" for="audience_{{ $value }}">{{ $label }}</label>
                                        </div>
                                    @endforeach
                                </div>
                                @if (count($audiences) < count(\App\Models\Event::AUDIENCES))
                                    <div id="audience-help" class="form-text">Sudah ada pendaftar atau antrean, jadi pilihan ini hanya bisa diperluas.</div>
                                @endif
                                <x-form.error name="audience" class="d-block" />
                            </fieldset>

                            @php($target = old('target', match (true) {
                                $event->target_study_program_id !== null => 'program-'.$event->target_study_program_id,
                                $event->target_faculty_id !== null => 'faculty-'.$event->target_faculty_id,
                                default => '',
                            }))
                            {{-- audience.js shows this only for Mahasiswa --}}
                            <div id="audience-limits" class="mt-3">
                                <div class="row g-3">
                                    <div class="col-sm-7">
                                        <x-form.label for="target">Fakultas atau program studi</x-form.label>
                                        <select id="target" name="target"
                                            @class(['form-select', 'is-invalid' => $errors->hasAny(['target_faculty_id', 'target_study_program_id'])])>
                                            <option value="">Semua fakultas</option>
                                            @foreach ($faculties as $faculty)
                                                <optgroup label="{{ $faculty['name'] }}">
                                                    <option value="faculty-{{ $faculty['id'] }}" @selected($target === 'faculty-'.$faculty['id'])
                                                        @disabled($limits !== null && ! in_array($faculty['id'], $limits['faculties'], true))>{{ $faculty['name'] }} (semua prodi)</option>
                                                    @foreach ($faculty['study_programs'] as $studyProgram)
                                                        <option value="program-{{ $studyProgram['id'] }}" @selected($target === 'program-'.$studyProgram['id'])
                                                            @disabled($limits !== null && ! in_array($studyProgram['id'], $limits['study_programs'], true))>{{ $studyProgram['name'] }}</option>
                                                    @endforeach
                                                </optgroup>
                                            @endforeach
                                        </select>
                                        <x-form.error name="target_faculty_id" />
                                        <x-form.error name="target_study_program_id" />
                                    </div>
                                    <div class="col-sm-5">
                                        <x-form.label for="target_batch_year">Angkatan</x-form.label>
                                        <select id="target_batch_year" name="target_batch_year"
                                            @class(['form-select', 'is-invalid' => $errors->has('target_batch_year')])>
                                            <option value="">Semua angkatan</option>
                                            @foreach ($event->batchYearOptions() as $year)
                                                <option value="{{ $year }}" @selected((string) old('target_batch_year', $event->target_batch_year) === (string) $year)
                                                    @disabled($limits !== null && ! in_array($year, $limits['batch_years'], true))>{{ $year }}</option>
                                            @endforeach
                                        </select>
                                        <x-form.error name="target_batch_year" />
                                    </div>
                                </div>
                                <noscript><p class="form-text mb-0">Hanya berlaku untuk pilihan Mahasiswa.</p></noscript>
                            </div>
                        </div>
                    </section>

                    <section class="card" aria-labelledby="section-contact">
                        <div class="card-body p-4">
                            <h2 id="section-contact" class="h5 mb-3">Kontak dan ulasan</h2>

                            <div class="row g-3 mb-3">
                                <div class="col-sm-6">
                                    <x-form.label for="contact_name">Nama kontak <span aria-hidden="true">*</span></x-form.label>
                                    <x-form.input name="contact_name" :value="$event->contact_name" maxlength="100" required
                                        placeholder="Contoh: Budi" />
                                    <x-form.error name="contact_name" />
                                </div>
                                <div class="col-sm-6">
                                    <x-form.label for="contact_phone">Nomor kontak <span aria-hidden="true">*</span></x-form.label>
                                    <x-form.input name="contact_phone" type="tel" inputmode="tel" autocomplete="off" maxlength="20" required
                                        :value="$event->contact_phone ? $event->contact_phone_display : null"
                                        placeholder="Contoh: 0812-3456-7890" aria-describedby="contact_phone-help" />
                                    <div id="contact_phone-help" class="form-text">Nomor ponsel, misalnya 0812-3456-7890.</div>
                                    <x-form.error name="contact_phone" />
                                </div>
                            </div>

                            <x-form.group margin="mb-0" class="eh-field-narrow">
                                <x-form.label for="review_period_days">Masa ulasan <span aria-hidden="true">*</span></x-form.label>
                                <select id="review_period_days" name="review_period_days" required aria-describedby="review_period_days-help"
                                    @class(['form-select', 'is-invalid' => $errors->has('review_period_days')])>
                                    @foreach (range(2, 31) as $days)
                                        <option value="{{ $days }}" @selected((int) old('review_period_days', $event->review_period_days) === $days)>{{ $days }} hari</option>
                                    @endforeach
                                </select>
                                <div id="review_period_days-help" class="form-text">2–31 hari setelah kegiatan selesai, ditutup pukul 23.59 WIB.</div>
                                <x-form.error name="review_period_days" />
                            </x-form.group>
                        </div>
                    </section>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="eh-form-aside d-flex flex-column gap-4">
                    <section class="card" aria-labelledby="section-poster">
                        <div class="card-body p-4">
                            <h2 id="section-poster" class="h5 mb-3">Poster</h2>

                            <x-form.group margin="mb-0">
                                <x-form.label for="poster">{{ $isEdit && $event->poster ? 'Ganti poster (opsional)' : 'Poster (opsional)' }}</x-form.label>
                                @if ($isEdit && $event->poster)
                                    <div class="eh-poster-current mb-2">
                                        <img src="{{ Storage::url($event->poster) }}" alt="Poster saat ini" width="96" height="120">
                                        <div class="form-check mb-0">
                                            <input type="checkbox" id="remove_poster" name="remove_poster" value="1" class="form-check-input" @checked(old('remove_poster'))>
                                            <label class="form-check-label" for="remove_poster">Hapus poster</label>
                                        </div>
                                    </div>
                                @endif
                                <div @class(['eh-upload', 'is-invalid' => $errors->has('poster')])>
                                    <input type="file" id="poster" name="poster" accept="image/jpeg,image/png,image/webp" class="eh-upload-input"
                                        aria-describedby="poster-help">
                                    <i class="bi bi-upload" aria-hidden="true"></i>
                                    <span class="eh-upload-text" data-default="Pilih berkas atau seret ke sini">Pilih berkas atau seret ke sini</span>
                                </div>
                                <div id="poster-help" class="form-text">JPG, PNG, atau WEBP, maksimal 2 MB.</div>
                                <x-form.error name="poster" class="d-block" />
                            </x-form.group>
                        </div>
                    </section>

                    <div class="card">
                        <div class="card-body p-4">
                            <p class="small text-body-secondary mb-3">
                                {{ $submitNote }}
                                @if ($event->approved_at !== null)
                                    Antrean diatur di tab Ringkasan.
                                @endif
                            </p>
                            <div class="d-grid gap-2">
                                <button type="submit" class="btn btn-primary">{{ $submitLabel }}</button>
                                <a class="btn btn-outline-primary"
                                    href="{{ $isEdit ? route('manage.events.show', $event) : (auth()->user()->can('viewAny', \App\Models\Event::class) ? route('manage.events.index', $listParameters) : route('home')) }}">Kembali</a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </form>
@endsection

@section('scripts')
    <script src="{{ asset('js/upload.js') }}" defer></script>
    <script src="{{ asset('js/audience.js') }}" defer></script>
@endsection
