@extends('layout.default')

@section('title', 'Daftar - Event Hub')

@section('content')
    <div class="row justify-content-center">
        <div class="col-md-10 col-lg-7">
            <div class="card shadow-sm">
                <div class="card-body p-4">
                    <h1 class="h4 mb-4">Daftar sebagai peserta</h1>

                    <form method="POST" action="{{ route('register') }}">
                        @csrf

                        <x-form.group>
                            <x-form.label for="name">Nama</x-form.label>
                            <x-form.input name="name" autocomplete="name" required autofocus />
                            <x-form.error name="name" />
                        </x-form.group>

                        <x-form.group>
                            <x-form.label for="email">Email</x-form.label>
                            <x-form.input name="email" type="email" autocomplete="email" required
                                aria-describedby="emailHelp" />
                            <x-form.error name="email" />
                            <div id="emailHelp" class="form-text">
                                Jenis peserta ditentukan dari domain email:
                                <strong>@student.dummyuniversity.ac.id</strong> untuk mahasiswa,
                                <strong>@dummyuniversity.ac.id</strong> untuk dosen dan staf,
                                dan domain lain untuk umum.
                            </div>
                        </x-form.group>

                        <div class="row">
                            <x-form.group class="col-md-6">
                                <x-form.label for="password">Kata sandi</x-form.label>
                                <x-form.input name="password" type="password" autocomplete="new-password" required
                                    aria-describedby="passwordHelp" />
                                <x-form.error name="password" />
                                <div id="passwordHelp" class="form-text">15 sampai 64 karakter.</div>
                            </x-form.group>

                            <x-form.group class="col-md-6">
                                <x-form.label for="password_confirmation">Konfirmasi kata sandi</x-form.label>
                                <x-form.input name="password_confirmation" type="password" autocomplete="new-password"
                                    required />
                            </x-form.group>
                        </div>

                        <fieldset class="border rounded p-3 mb-3" data-participant-type="student">
                            <legend class="float-none w-auto fs-6 fw-semibold px-2 mb-0">Data mahasiswa</legend>

                            <x-form.group>
                                <x-form.label for="nim">NIM</x-form.label>
                                <x-form.input name="nim" inputmode="numeric" maxlength="20" />
                                <x-form.error name="nim" />
                            </x-form.group>

                            <x-form.group>
                                <x-form.label for="study_program_id">Program studi</x-form.label>
                                <select name="study_program_id" id="study_program_id"
                                    @class(['form-select', 'is-invalid' => $errors->has('study_program_id')])>
                                    <option value="">Pilih program studi</option>
                                    @foreach ($faculties as $faculty)
                                        <optgroup label="{{ $faculty->name }}">
                                            @foreach ($faculty->studyPrograms as $studyProgram)
                                                <option value="{{ $studyProgram->id }}"
                                                    @selected((string) old('study_program_id') === (string) $studyProgram->id)>
                                                    {{ $studyProgram->name }}
                                                </option>
                                            @endforeach
                                        </optgroup>
                                    @endforeach
                                </select>
                                <x-form.error name="study_program_id" />
                            </x-form.group>

                            <x-form.group class="mb-0">
                                <x-form.label for="batch_year">Angkatan</x-form.label>
                                <x-form.input name="batch_year" type="number" min="2000" :max="now()->year" />
                                <x-form.error name="batch_year" />
                            </x-form.group>
                        </fieldset>

                        <fieldset class="border rounded p-3 mb-3" data-participant-type="staff">
                            <legend class="float-none w-auto fs-6 fw-semibold px-2 mb-0">Data dosen dan staf</legend>

                            <x-form.group class="mb-0">
                                <x-form.label for="unit">Unit</x-form.label>
                                <x-form.input name="unit" maxlength="255" />
                                <x-form.error name="unit" />
                            </x-form.group>
                        </fieldset>

                        <fieldset class="border rounded p-3 mb-3" data-participant-type="public">
                            <legend class="float-none w-auto fs-6 fw-semibold px-2 mb-0">Data peserta umum</legend>

                            <x-form.group class="mb-0">
                                <x-form.label for="institution">Instansi (opsional)</x-form.label>
                                <x-form.input name="institution" maxlength="255" />
                                <x-form.error name="institution" />
                            </x-form.group>
                        </fieldset>

                        <x-form.group>
                            <x-form.label for="captcha">CAPTCHA</x-form.label>
                            <img src="{{ $captchaImage }}" alt="Gambar CAPTCHA" width="150" height="40"
                                class="d-block mb-2 border rounded">
                            <input type="text" name="captcha" id="captcha" autocomplete="off" required
                                aria-describedby="captchaHelp"
                                @class(['form-control', 'is-invalid' => $errors->has('captcha')])>
                            <x-form.error name="captcha" />
                            <div id="captchaHelp" class="form-text">Ketik teks pada gambar di atas.</div>
                        </x-form.group>

                        <button type="submit" class="btn btn-primary w-100">Daftar</button>
                    </form>

                    <p class="text-center text-body-secondary mt-4 mb-0">
                        Sudah punya akun? <a href="{{ route('login') }}">Masuk</a>
                    </p>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('scripts')
    <script src="{{ asset('js/register.js') }}" defer></script>
@endsection
