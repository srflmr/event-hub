@extends('layout.default')

@section('title', 'Buat akun - Event Hub')
@section('main_class', 'eh-main-center eh-main-wide')

@section('content')
    <div class="card">
        <div class="card-body">
            <h1 class="h4 mb-1">Buat akun peserta</h1>
            <p class="text-body-secondary mb-4">Daftar untuk mengikuti kegiatan kampus.</p>

            <form method="POST" action="{{ route('register') }}">
                @csrf

                <x-form.group>
                    <x-form.label for="name">Nama lengkap</x-form.label>
                    <x-form.input name="name" maxlength="100" autocomplete="name" required autofocus
                        placeholder="Nama sesuai identitas" />
                    <x-form.error name="name" />
                </x-form.group>

                <x-form.group>
                    <x-form.label for="email">Email</x-form.label>
                    <x-form.input name="email" type="email" autocomplete="email" required
                        placeholder="nama@student.dummyuniversity.ac.id" aria-describedby="emailHelp" />
                    <x-form.error name="email" />
                    <div id="emailHelp" class="form-text">
                        Jenis peserta ditentukan dari domain email:
                        <strong>@student.dummyuniversity.ac.id</strong> untuk mahasiswa,
                        <strong>@dummyuniversity.ac.id</strong> untuk dosen/staf,
                        dan domain lain untuk umum.
                    </div>
                </x-form.group>

                <fieldset class="border rounded p-3 mb-3" data-participant-type="student">
                    <legend class="fs-6 fw-semibold mb-3">Data mahasiswa</legend>

                    <x-form.group>
                        <x-form.label for="nim">NIM</x-form.label>
                        <x-form.input name="nim" inputmode="numeric" maxlength="20"
                            placeholder="Contoh: 0706012510001" />
                        <x-form.error name="nim" />
                    </x-form.group>

                    <x-form.group>
                        <x-form.label for="study_program_id">Program studi</x-form.label>
                        <select name="study_program_id" id="study_program_id"
                            @class(['form-select', 'is-invalid' => $errors->has('study_program_id')])>
                            <option value="">Pilih program studi</option>
                            @foreach ($faculties as $faculty)
                                <optgroup label="{{ $faculty['name'] }}">
                                    @foreach ($faculty['study_programs'] as $studyProgram)
                                        <option value="{{ $studyProgram['id'] }}"
                                            @selected((string) old('study_program_id') === (string) $studyProgram['id'])>
                                            {{ $studyProgram['name'] }}
                                        </option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </select>
                        <x-form.error name="study_program_id" />
                    </x-form.group>

                    <x-form.group margin="mb-0">
                        <x-form.label for="batch_year">Angkatan</x-form.label>
                        <select name="batch_year" id="batch_year"
                            @class(['form-select', 'is-invalid' => $errors->has('batch_year')])>
                            <option value="">Pilih angkatan</option>
                            @foreach (App\Models\User::batchYearOptions(now()->year) as $year)
                                <option value="{{ $year }}" @selected((string) old('batch_year') === (string) $year)>{{ $year }}</option>
                            @endforeach
                        </select>
                        <x-form.error name="batch_year" />
                    </x-form.group>
                </fieldset>

                <fieldset class="border rounded p-3 mb-3" data-participant-type="staff">
                    <legend class="fs-6 fw-semibold mb-3">Data dosen/staf</legend>

                    <x-form.group margin="mb-0">
                        <x-form.label for="unit">Unit kerja</x-form.label>
                        <x-form.input name="unit" maxlength="255" placeholder="Contoh: Biro Kemahasiswaan" />
                        <x-form.error name="unit" />
                    </x-form.group>
                </fieldset>

                <fieldset class="border rounded p-3 mb-3" data-participant-type="public">
                    <legend class="fs-6 fw-semibold mb-3">Data peserta umum</legend>

                    <x-form.group margin="mb-0">
                        <x-form.label for="institution">Asal instansi (opsional)</x-form.label>
                        <x-form.input name="institution" maxlength="150" placeholder="Contoh: SMA Negeri 5" />
                        <x-form.error name="institution" />
                    </x-form.group>
                </fieldset>

                <x-form.group>
                    <x-form.label for="password">Kata sandi</x-form.label>
                    <x-form.input name="password" type="password" autocomplete="new-password" required
                        placeholder="15–64 karakter" aria-describedby="passwordHelp" />
                    <x-form.error name="password" />
                    <div id="passwordHelp" class="form-text">15 sampai 64 karakter.</div>
                </x-form.group>

                <x-form.group>
                    <x-form.label for="password_confirmation">Konfirmasi kata sandi</x-form.label>
                    <x-form.input name="password_confirmation" type="password" autocomplete="new-password"
                        required placeholder="Ulangi kata sandi" />
                </x-form.group>

                <section class="mb-3">
                    <h2 class="fs-6 fw-semibold mb-2">Verifikasi</h2>
                    <img src="{{ $captchaImage }}" alt="Gambar CAPTCHA" width="160" height="50"
                        class="d-block border rounded mb-3">
                    <x-form.label for="captcha">Kode CAPTCHA</x-form.label>
                    <input type="text" name="captcha" id="captcha" required maxlength="10"
                        autocomplete="off" autocapitalize="off" spellcheck="false"
                        placeholder="Ketik kode pada gambar"
                        @class(['form-control', 'is-invalid' => $errors->has('captcha')])>
                    <x-form.error name="captcha" />
                </section>

                <button type="submit" class="btn btn-primary w-100">Buat akun</button>
            </form>

            <p class="text-center text-body-secondary mt-4 mb-0">
                Sudah punya akun? <a href="{{ route('login') }}">Masuk</a>
            </p>
        </div>
    </div>
@endsection

@section('scripts')
    <script src="{{ asset('js/register.js') }}" defer></script>
@endsection
