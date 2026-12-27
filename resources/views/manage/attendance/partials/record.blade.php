<section class="card" aria-labelledby="record-attendance-title">
    <div class="card-body p-4">
        <h2 id="record-attendance-title" class="h5 mb-3">Catat kehadiran</h2>

        <div class="row g-4 gx-lg-5">
            <div class="col-lg-6">
                <h3 class="h6 fw-semibold mb-3">Peserta terdaftar</h3>
                <form method="GET" action="{{ route('manage.events.attendance', $event) }}#record-attendance">
                    <x-form.label for="search">Nama atau email</x-form.label>
                    <div class="eh-search-row">
                        <x-form.input name="search" type="search" :value="$search" maxlength="100" autocomplete="off" />
                        <button type="submit" class="btn btn-primary">Cari</button>
                    </div>
                    <x-form.error name="search" class="d-block" />
                </form>

                @if ($search !== null && $results->isEmpty())
                    <p class="text-body-secondary mt-3 mb-0">Tidak ada peserta terdaftar yang cocok.</p>
                @elseif ($results->isNotEmpty())
                    <ul class="list-group mt-3">
                        @foreach ($results->take(10) as $registration)
                            <li class="list-group-item d-flex flex-wrap flex-sm-nowrap align-items-center justify-content-between column-gap-3 row-gap-2 px-3 py-2">
                                <div>
                                    <div class="fw-semibold">{{ $registration->user->name }}</div>
                                    <div class="small text-body-secondary"><x-email-address :address="$registration->user->email" /></div>
                                </div>
                                @if ($registration->attended_at !== null)
                                    <x-status-label tone="success">Sudah hadir</x-status-label>
                                @else
                                    <form method="POST" action="{{ route('manage.events.attendance.store', [$event, $registration, 'search' => $search]) }}" class="flex-shrink-0">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-primary">Catat kehadiran</button>
                                    </form>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                    @if ($results->count() > 10)
                        <p class="small text-body-secondary mt-2 mb-0">Hanya 10 peserta yang tampil. Tulis nama atau email yang lebih lengkap.</p>
                    @endif
                @endif
            </div>

            <div class="col-lg-6">
                <h3 class="h6 fw-semibold mb-3">Tambah peserta tanpa pendaftaran</h3>
                <form method="POST" action="{{ route('manage.events.attendance.walk-in', $event) }}">
                    @csrf
                    <x-form.group>
                        <x-form.label for="email">Email (opsional)</x-form.label>
                        <x-form.input name="email" type="email" maxlength="255" autocomplete="off" placeholder="nama@contoh.com" aria-describedby="email-help" />
                        <div id="email-help" class="form-text">Isi jika orang ini punya akun. Nama dan jenis peserta diambil dari akun.</div>
                        <x-form.error name="email" />
                    </x-form.group>
                    <x-form.group>
                        <x-form.label for="name">Nama lengkap</x-form.label>
                        <x-form.input name="name" maxlength="255" autocomplete="off" />
                        <x-form.error name="name" />
                    </x-form.group>
                    <x-form.group>
                        <fieldset>
                            <legend class="form-label">Jenis peserta</legend>
                            <div class="d-flex flex-wrap column-gap-4 row-gap-2">
                                @foreach (\App\Models\User::PARTICIPANT_TYPES as $value => $label)
                                    <div class="form-check mb-0">
                                        <input type="radio" id="participant_type_{{ $value }}" name="participant_type" value="{{ $value }}"
                                            @class(['form-check-input', 'is-invalid' => $errors->has('participant_type')])
                                            @checked(old('participant_type') === $value)>
                                        <label class="form-check-label" for="participant_type_{{ $value }}">{{ $label }}</label>
                                    </div>
                                @endforeach
                            </div>
                            <x-form.error name="participant_type" class="d-block" />
                        </fieldset>
                    </x-form.group>
                    <x-form.group>
                        <x-form.label for="institution">Instansi atau unit kerja (opsional)</x-form.label>
                        <x-form.input name="institution" maxlength="150" autocomplete="off" />
                        <x-form.error name="institution" />
                    </x-form.group>
                    <button type="submit" class="btn btn-primary">Tambah peserta</button>
                    <p class="small text-body-secondary mt-3 mb-0">Pastikan orang tanpa akun belum ada di daftar hadir.</p>
                </form>
            </div>
        </div>
    </div>
</section>
