@extends('layout.default')

@section('title', 'Profil saya - Event Hub')

@section('content')
    <x-page-header title="Profil saya" subtitle="Kelola data diri dan kata sandi akun Anda." />

    <div class="row g-4">
        <div class="col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-body p-4">
                    <h2 class="h5 mb-3">Data diri</h2>

                    @if ($user->role === 'organizer')
                        {{-- Read-only inputs have no name, so they are never submitted. --}}
                        <div class="mb-3">
                            <label for="name" class="form-label">Nama unit (diubah oleh admin)</label>
                            <input type="text" id="name" class="form-control" value="{{ $user->name }}" disabled>
                        </div>

                        <div class="mb-3">
                            <label for="email" class="form-label">Email (tidak bisa diubah)</label>
                            <input type="email" id="email" class="form-control" value="{{ $user->email }}" disabled>
                        </div>

                        <p class="text-body-secondary small mb-0">Nama unit hanya bisa diubah oleh admin.</p>
                    @else
                        <form method="POST" action="{{ route('profile.update') }}">
                            @csrf
                            @method('PUT')

                            <x-form.group>
                                <x-form.label for="name">Nama lengkap</x-form.label>
                                <x-form.input name="name" :value="$user->name" maxlength="100" autocomplete="name" required />
                                <x-form.error name="name" />
                            </x-form.group>

                            {{-- Read-only inputs have no name, so they are never submitted. --}}
                            <div class="mb-3">
                                <label for="email" class="form-label">Email (tidak bisa diubah)</label>
                                <input type="email" id="email" class="form-control" value="{{ $user->email }}"
                                    disabled>
                            </div>

                            @if ($user->role === 'participant' && $user->participant_type === 'student')
                                <div class="mb-3">
                                    <label for="nim" class="form-label">NIM (tidak bisa diubah)</label>
                                    <input type="text" id="nim" class="form-control" value="{{ $user->nim }}" disabled>
                                </div>

                                <div class="row">
                                    <x-form.group class="col-md-8">
                                        <x-form.label for="study_program_id">Program studi</x-form.label>
                                        <select name="study_program_id" id="study_program_id" required
                                            @class(['form-select', 'is-invalid' => $errors->has('study_program_id')])>
                                            <option value="">Pilih program studi</option>
                                            @foreach ($faculties as $faculty)
                                                <optgroup label="{{ $faculty['name'] }}">
                                                    @foreach ($faculty['study_programs'] as $studyProgram)
                                                        <option value="{{ $studyProgram['id'] }}"
                                                            @selected((string) old('study_program_id', $user->study_program_id) === (string) $studyProgram['id'])>
                                                            {{ $studyProgram['name'] }}
                                                        </option>
                                                    @endforeach
                                                </optgroup>
                                            @endforeach
                                        </select>
                                        <x-form.error name="study_program_id" />
                                    </x-form.group>

                                    <x-form.group class="col-md-4">
                                        <x-form.label for="batch_year">Angkatan</x-form.label>
                                        <select name="batch_year" id="batch_year" required
                                            @class(['form-select', 'is-invalid' => $errors->has('batch_year')])>
                                            <option value="">Pilih angkatan</option>
                                            @foreach ($user->profileBatchYearOptions(now()->year) as $year)
                                                <option value="{{ $year }}" @selected((string) old('batch_year', $user->batch_year) === (string) $year)>{{ $year }}</option>
                                            @endforeach
                                        </select>
                                        <x-form.error name="batch_year" />
                                    </x-form.group>
                                </div>
                            @elseif ($user->role === 'participant' && $user->participant_type === 'staff')
                                <x-form.group>
                                    <x-form.label for="unit">Unit kerja</x-form.label>
                                    <x-form.input name="unit" :value="$user->unit" maxlength="255" required />
                                    <x-form.error name="unit" />
                                </x-form.group>
                            @elseif ($user->role === 'participant')
                                <x-form.group>
                                    <x-form.label for="institution">Asal instansi (opsional)</x-form.label>
                                    <x-form.input name="institution" :value="$user->institution" maxlength="150" />
                                    <x-form.error name="institution" />
                                </x-form.group>
                            @endif

                            <button type="submit" class="btn btn-primary">Simpan perubahan</button>
                        </form>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-body p-4">
                    <h2 class="h5 mb-3">Ganti kata sandi</h2>

                    <form method="POST" action="{{ route('profile.password.update') }}">
                        @csrf
                        @method('PUT')

                        <x-form.group>
                            <x-form.label for="current_password">Kata sandi saat ini</x-form.label>
                            <x-form.input name="current_password" type="password" bag="updatePassword"
                                autocomplete="current-password" required placeholder="Masukkan kata sandi saat ini" />
                            <x-form.error name="current_password" bag="updatePassword" />
                        </x-form.group>

                        <x-form.group>
                            <x-form.label for="password">Kata sandi baru</x-form.label>
                            <x-form.input name="password" type="password" bag="updatePassword"
                                autocomplete="new-password" required placeholder="15–64 karakter"
                                aria-describedby="passwordHelp" />
                            <x-form.error name="password" bag="updatePassword" />
                            <div id="passwordHelp" class="form-text">15 sampai 64 karakter.</div>
                        </x-form.group>

                        <x-form.group>
                            <x-form.label for="password_confirmation">Konfirmasi kata sandi baru</x-form.label>
                            <x-form.input name="password_confirmation" type="password" bag="updatePassword"
                                autocomplete="new-password" required placeholder="Ulangi kata sandi baru" />
                        </x-form.group>

                        <button type="submit" class="btn btn-primary">Simpan kata sandi</button>
                    </form>

                    <p class="text-body-secondary small mt-3 mb-0">
                        Kata sandi yang pernah bocor di internet akan ditolak.
                    </p>
                </div>
            </div>
        </div>
    </div>
@endsection
